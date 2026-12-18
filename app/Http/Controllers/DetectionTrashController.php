<?php

namespace App\Http\Controllers;

use App\Http\Requests\Detections\TrashActionRequest;
use App\Http\Requests\Detections\TrashFilterRequest;
use App\Services\Detection\DetectionTrashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/** Sampah data deteksi: daftar, pulihkan, hapus permanen (khusus admin, otorisasi di Form Request). */
class DetectionTrashController extends Controller
{
    public function __construct(private readonly DetectionTrashService $trash) {}

    public function index(TrashFilterRequest $request): View
    {
        return view('detections.trash', [
            'node' => $request->node(),
            'logs' => $this->trash->query($request->node())->paginate(25)->withQueryString(),
            'trashCount' => $this->trash->count(),
        ]);
    }

    public function restore(TrashActionRequest $request): RedirectResponse
    {
        $restored = $this->trash->restore($request->ids(), $request->node());

        return $this->backToTrash()->with('success', $request->wantsAll()
            ? "Semua isi sampah{$this->forNode($request->node())} dipulihkan ({$this->number($restored)} data deteksi)."
            : "{$this->number($restored)} data deteksi dipulihkan dari sampah.");
    }

    public function destroy(TrashActionRequest $request): RedirectResponse
    {
        $deleted = $this->trash->forceDelete($request->ids(), $request->node());

        return $this->backToTrash()->with('success', $request->wantsAll()
            ? "Sampah{$this->forNode($request->node())} dikosongkan ({$this->number($deleted)} data deteksi dihapus permanen)."
            : "{$this->number($deleted)} data deteksi dihapus permanen dari sampah.");
    }

    /** Filter node dipertahankan, ?page dibuang: halaman terakhir bisa kosong setelah diproses. */
    private function backToTrash(): RedirectResponse
    {
        parse_str((string) parse_url(url()->previous(), PHP_URL_QUERY), $query);

        return redirect()->route('detections.trash', Arr::only($query, ['node']));
    }

    private function forNode(?string $node): string
    {
        return $node ? " untuk {$node}" : '';
    }

    private function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }
}
