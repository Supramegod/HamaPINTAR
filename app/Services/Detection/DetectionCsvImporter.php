<?php

namespace App\Services\Detection;

use App\Data\ImportResult;
use App\Models\DetectionLog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\DB;
use SplFileObject;
use Throwable;

/**
 * Import CSV dari alat. Format per baris (baris pertama = header):
 *   waktu (Y/m/d H:i:s atau Y-m-d H:i:s), node, latitude, longitude
 *
 * Duplikat (node + waktu sama) ditolak oleh unique index lewat insertOrIgnore,
 * baik terhadap data di database maupun di dalam file itu sendiri.
 *
 * Jika `$importId` diberikan, baris yang ter-insert ditautkan ke entri riwayat unggahan itu;
 * baris duplikat tetap milik unggahan yang pertama kali menyimpannya.
 *
 * Baris yang cocok dengan deteksi di sampah dipulihkan (ditautkan ke unggahan ini) dan dihitung
 * sebagai baris baru, bukan duplikat.
 */
final class DetectionCsvImporter
{
    public function __construct(
        #[Config('hamapintar.import.chunk_size')] private readonly int $chunkSize = 500,
    ) {}

    public function import(string $path, ?int $importId = null): ImportResult
    {
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl(',', '"', '\\');

        $rows = [];
        $invalidLines = [];
        $now = now();

        foreach ($file as $index => $columns) {
            if ($index === 0) {
                continue; // header
            }

            $row = $this->parseRow($columns);
            if ($row === null) {
                $invalidLines[] = $index + 1;

                continue;
            }

            $rows[] = $row + ['detection_import_id' => $importId, 'created_at' => $now, 'updated_at' => $now];
        }

        $created = DB::transaction(function () use ($rows, $importId, $now): int {
            $created = 0;
            foreach (array_chunk($rows, $this->chunkSize) as $chunk) {
                [$restored, $chunk] = $this->restoreTrashed($chunk, $importId, $now);
                $created += $restored + DetectionLog::query()->insertOrIgnore($chunk);
            }

            return $created;
        });

        return new ImportResult(
            created: $created,
            duplicates: count($rows) - $created,
            invalidLines: $invalidLines,
        );
    }

    /**
     * Pulihkan deteksi di sampah yang sama (node + waktu) dengan baris di chunk.
     *
     * @param  array<int, array<string, mixed>>  $chunk
     * @return array{0: int, 1: array<int, array<string, mixed>>} [jumlah dipulihkan, sisa baris untuk insertOrIgnore]
     */
    private function restoreTrashed(array $chunk, ?int $importId, CarbonInterface $now): array
    {
        // Kunci tanpa membedakan huruf besar/kecil, mengikuti collation MySQL (utf8mb4_unicode_ci) yang dipakai
        // whereIn dan unique index (node_name, detected_at): "pir 1" di CSV cocok dengan "PIR 1" di sampah.
        $key = fn (string $node, string $time) => mb_strtolower($node)."\0".$time;
        $wanted = array_flip(array_map(fn (array $row) => $key($row['node_name'], $row['detected_at']), $chunk));

        $trashed = DetectionLog::onlyTrashed()
            ->whereIn('detected_at', array_unique(array_column($chunk, 'detected_at')))
            ->whereIn('node_name', array_unique(array_column($chunk, 'node_name')))
            // Kunci baris sampah sampai transaksi selesai agar tidak dihapus permanen/dipulihkan admin di antara
            // SELECT dan UPDATE (SQLite mengabaikan lock ini).
            ->lockForUpdate()
            ->get(['id', 'node_name', 'detected_at'])
            ->keyBy(fn (DetectionLog $log) => $key($log->node_name, $log->detected_at->format('Y-m-d H:i:s')))
            // whereIn per kolom bisa mencocokkan kombinasi silang → saring pasangan yang benar-benar ada di chunk
            ->filter(fn (DetectionLog $log, string $k) => isset($wanted[$k]));

        if ($trashed->isEmpty()) {
            return [0, $chunk];
        }

        $restored = DetectionLog::onlyTrashed()->whereKey($trashed->modelKeys())->update([
            'deleted_at' => null,
            'deleted_by' => null,
            'detection_import_id' => $importId,
            'updated_at' => $now,
        ]);

        // Baris yang dipulihkan (termasuk salinannya di berkas yang sama) tidak perlu di-insert lagi;
        // salinan tersebut tetap terhitung duplikat (baris valid − baris baru).
        $remaining = array_values(array_filter(
            $chunk,
            fn (array $row) => ! $trashed->has($key($row['node_name'], $row['detected_at'])),
        ));

        return [$restored, $remaining];
    }

    /**
     * @param  array<int, string|null>  $columns
     * @return array{node_name: string, detected_at: string, latitude: float, longitude: float}|null
     */
    private function parseRow(array $columns): ?array
    {
        if (count($columns) < 4) {
            return null;
        }

        [$rawTime, $node, $lat, $lng] = array_map(fn ($v) => trim((string) $v), array_slice($columns, 0, 4));

        if ($rawTime === '' || $node === '' || ! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        if (abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        try {
            $detectedAt = CarbonImmutable::parse(str_replace('/', '-', $rawTime));
        } catch (Throwable) {
            return null;
        }

        return [
            'node_name' => mb_substr($node, 0, 50),
            'detected_at' => $detectedAt->format('Y-m-d H:i:s'),
            'latitude' => (float) $lat,
            'longitude' => (float) $lng,
        ];
    }
}
