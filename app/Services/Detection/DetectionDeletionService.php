<?php

namespace App\Services\Detection;

use App\Models\DetectionImport;
use App\Models\DetectionLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Penghapusan data deteksi. Setiap metode mengembalikan jumlah baris deteksi yang terdampak.
 *
 * - `trash*`  → soft delete (pindah ke sampah, bisa dipulihkan admin), mengisi `deleted_by`.
 * - `delete*` → hapus PERMANEN, termasuk baris yang sudah berada di sampah.
 */
final class DetectionDeletionService
{
    public function __construct(private readonly DetectionReportService $report) {}

    /** Pindahkan ke sampah semua deteksi pada periode (dan node) — filter sama persis dengan tabel /deteksi. */
    public function trashFiltered(CarbonImmutable $start, CarbonImmutable $end, ?string $node, User $by): int
    {
        // reorder(): UPDATE tidak butuh ORDER BY bawaan query laporan
        return $this->trash($this->report->query($start, $end, $node)->reorder(), $by);
    }

    /** @param  array<int, int|string>  $ids */
    public function trashIds(array $ids, User $by): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return $ids === [] ? 0 : $this->trash(DetectionLog::query()->whereKey($ids), $by);
    }

    public function trashOne(DetectionLog $detection, User $by): int
    {
        return $this->trashIds([$detection->getKey()], $by);
    }

    /**
     * Hapus permanen deteksi yang disimpan oleh satu unggahan (termasuk yang di sampah), lalu entri
     * riwayatnya (berkas boleh diunggah ulang). Baris duplikat milik unggahan lain tidak ikut terhapus.
     */
    public function deleteByImport(DetectionImport $import): int
    {
        return DB::transaction(function () use ($import) {
            $deleted = $import->detections()->withTrashed()->forceDelete();
            $import->delete();

            return $deleted;
        });
    }

    /** Kosongkan permanen semua deteksi (termasuk sampah); opsional juga riwayat unggahan. */
    public function deleteAll(bool $alsoClearImports = false): int
    {
        return DB::transaction(function () use ($alsoClearImports) {
            $deleted = DetectionLog::withTrashed()->forceDelete();

            if ($alsoClearImports) {
                DetectionImport::query()->delete();
            }

            return $deleted;
        });
    }

    /**
     * Satu UPDATE untuk semua baris (SoftDeletes::delete() pada builder tidak mengisi `deleted_by`).
     * Baris yang sudah di sampah tidak tersentuh karena scope SoftDeletes masih aktif.
     *
     * @param  Builder<DetectionLog>  $query
     */
    private function trash(Builder $query, User $by): int
    {
        return $query->update([
            'deleted_at' => now(),
            'deleted_by' => $by->getKey(),
        ]);
    }
}
