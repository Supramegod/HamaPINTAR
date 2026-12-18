<?php

namespace App\Http\Controllers;

use App\Http\Requests\Detections\DeleteAllDetectionsRequest;
use App\Http\Requests\Detections\DeleteFilteredDetectionsRequest;
use App\Http\Requests\Detections\DeleteSelectedDetectionsRequest;
use App\Services\Detection\DetectionDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;

/**
 * Hapus massal data deteksi (otorisasi di Form Request):
 * pindah ke sampah sesuai filter / terpilih (semua pengguna aktif), kosongkan semua permanen (admin).
 */
class DetectionBulkDeleteController extends Controller
{
    public function __construct(private readonly DetectionDeletionService $deletion) {}

    public function filtered(DeleteFilteredDetectionsRequest $request): RedirectResponse
    {
        $start = $request->startDate();
        $end = $request->endDate();
        $node = $request->node();

        $trashed = $this->deletion->trashFiltered($start, $end, $node, $request->user());

        return redirect()
            ->route('detections.index', array_filter([
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'node' => $node,
            ]))
            ->with('success', sprintf(
                '%s data deteksi%s pada %s – %s dipindahkan ke sampah.',
                $this->number($trashed),
                $node ? " {$node}" : '',
                $start->translatedFormat('d M Y'),
                $end->translatedFormat('d M Y'),
            ));
    }

    public function selected(DeleteSelectedDetectionsRequest $request): RedirectResponse
    {
        $trashed = $this->deletion->trashIds($request->ids(), $request->user());

        // Filter dipertahankan tetapi ?page dibuang: halaman terakhir bisa kosong setelah semua barisnya dipindahkan
        parse_str((string) parse_url(url()->previous(), PHP_URL_QUERY), $query);

        return redirect()
            ->route('detections.index', Arr::only($query, ['start_date', 'end_date', 'node']))
            ->with('success', "{$this->number($trashed)} data deteksi terpilih dipindahkan ke sampah.");
    }

    public function all(DeleteAllDetectionsRequest $request): RedirectResponse
    {
        $deleted = $this->deletion->deleteAll($request->clearImports());

        $message = "Semua data deteksi dikosongkan ({$this->number($deleted)} data dihapus permanen, termasuk isi sampah).";
        if ($request->clearImports()) {
            $message .= ' Riwayat unggahan juga dihapus sehingga berkas lama dapat diunggah ulang.';
        }

        return redirect()->route('detections.index')->with('success', $message);
    }

    private function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }
}
