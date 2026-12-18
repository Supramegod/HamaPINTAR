<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $node_name
 * @property Carbon $detected_at
 * @property float $latitude
 * @property float $longitude
 * @property int|null $detection_import_id
 * @property Carbon|null $deleted_at
 * @property int|null $deleted_by
 * @property-read DetectionImport|null $import
 * @property-read User|null $deletedBy
 *
 * Soft delete: baris di sampah otomatis dikecualikan dari semua query Eloquent
 * (bukan dari DB::table — tambahkan whereNull('deleted_at') bila memakai query builder mentah).
 */
class DetectionLog extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['node_name', 'detected_at', 'latitude', 'longitude'];

    /** Unggahan CSV yang pertama kali menyimpan deteksi ini (null untuk data lama/manual). */
    public function import(): BelongsTo
    {
        return $this->belongsTo(DetectionImport::class, 'detection_import_id');
    }

    /** Pengguna yang memindahkan deteksi ini ke sampah. */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    /** Filter berdasarkan rentang tanggal (inklusif, memakai index detected_at). */
    #[Scope]
    protected function detectedBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->whereBetween('detected_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);
    }

    /**
     * Total deteksi per tanggal untuk seluruh riwayat, urut menaik.
     *
     * @return Collection<string, int> ['Y-m-d' => total]
     */
    public static function dailyTotals(): Collection
    {
        return static::query()
            ->selectRaw('DATE(detected_at) as date, COUNT(*) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date')
            ->map(fn ($total) => (int) $total);
    }
}
