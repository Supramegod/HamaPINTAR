<?php

namespace App\Services\Detection;

use App\Models\DetectionLog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sampah data deteksi (khusus admin): daftar, pulihkan, hapus permanen.
 * `$ids === null` berarti seluruh isi sampah, dibatasi ke satu node jika `$node` diisi.
 * Setiap aksi mengembalikan jumlah baris terdampak.
 */
final class DetectionTrashService
{
    /** @return Builder<DetectionLog> */
    public function query(?string $node = null): Builder
    {
        return DetectionLog::onlyTrashed()
            ->with('deletedBy:id,name')
            ->when($node, fn (Builder $q) => $q->where('node_name', $node))
            ->orderByDesc('deleted_at')
            ->orderByDesc('id');
    }

    public function count(): int
    {
        return DetectionLog::onlyTrashed()->count();
    }

    /** Pulihkan ke data aktif; `deleted_by` dikosongkan. */
    public function restore(?array $ids = null, ?string $node = null): int
    {
        return $this->scoped($ids, $node)?->update(['deleted_at' => null, 'deleted_by' => null]) ?? 0;
    }

    /** Hapus permanen dari sampah (data aktif tidak tersentuh). */
    public function forceDelete(?array $ids = null, ?string $node = null): int
    {
        return $this->scoped($ids, $node)?->forceDelete() ?? 0;
    }

    /**
     * @param  array<int, int|string>|null  $ids
     * @return Builder<DetectionLog>|null null jika daftar id kosong (tidak ada yang diproses)
     */
    private function scoped(?array $ids, ?string $node = null): ?Builder
    {
        $query = DetectionLog::onlyTrashed()->when($node, fn (Builder $q) => $q->where('node_name', $node));

        if ($ids === null) {
            return $query;
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));

        return $ids === [] ? null : $query->whereKey($ids);
    }
}
