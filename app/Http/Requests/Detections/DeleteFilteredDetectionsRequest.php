<?php

namespace App\Http\Requests\Detections;

use App\Http\Requests\PeriodFilterRequest;

/** Pindahkan ke sampah semua deteksi sesuai filter periode/node yang sedang aktif di /deteksi. */
class DeleteFilteredDetectionsRequest extends PeriodFilterRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('trash-detections');
    }

    /** Route DELETE tidak bisa dibuka lewat GET → kembali ke tabel deteksi jika filter tidak valid. */
    protected function getRedirectUrl(): string
    {
        return route('detections.index');
    }
}
