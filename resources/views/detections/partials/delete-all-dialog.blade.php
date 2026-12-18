{{-- Dialog "Kosongkan semua data" (admin). Error validasi memakai error bag `deleteAll`. --}}
@php($bagErrors = $errors->getBag('deleteAll'))

<dialog id="delete-all-dialog" @if ($bagErrors->any()) data-auto-open @endif
        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl p-0 shadow-2xl ring-1 ring-slate-200 backdrop:bg-slate-900/50 backdrop:backdrop-blur-sm">
    <form action="{{ route('detections.destroy-all') }}" method="POST"
          data-confirm="Yakin mengosongkan SEMUA data deteksi? Tindakan ini tidak dapat dibatalkan.">
        @csrf
        @method('DELETE')
        <div class="flex items-start justify-between border-b border-slate-100 px-6 py-4">
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-rose-50 text-rose-600">
                    <x-icon name="warning" />
                </span>
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Kosongkan semua data</h2>
                    <p class="mt-0.5 text-sm text-slate-500">
                        Seluruh {{ number_format($totalAll ?? 0, 0, ',', '.') }} data deteksi dari semua node dan periode{{ ($trashCount ?? 0) > 0 ? ' beserta '.number_format($trashCount, 0, ',', '.').' data di sampah' : '' }} akan dihapus permanen.
                    </p>
                </div>
            </div>
            <button type="button" data-close-dialog class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup">
                <x-icon name="x" />
            </button>
        </div>

        <div class="space-y-4 px-6 py-5">
            <x-form.input name="confirmation" bag="deleteAll" autocomplete="off" required
                          label="Ketik HAPUS SEMUA untuk melanjutkan" placeholder="HAPUS SEMUA" />

            <label class="flex cursor-pointer items-start gap-3">
                <input type="checkbox" name="clear_imports" value="1" class="mt-0.5 size-4 accent-emerald-600" @checked(old('clear_imports'))>
                <span>
                    <span class="block text-sm font-medium text-slate-700">Hapus juga riwayat unggahan</span>
                    <span class="block text-xs text-slate-500">Berkas CSV yang pernah diunggah dapat diunggah ulang setelahnya.</span>
                </span>
            </label>
        </div>

        <div class="flex justify-end gap-3 border-t border-slate-100 bg-slate-50/60 px-6 py-4">
            <x-button variant="secondary" data-close-dialog>Batal</x-button>
            <x-button type="submit" variant="danger" icon="trash">Kosongkan</x-button>
        </div>
    </form>
</dialog>
