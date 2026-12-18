@php
    $total = number_format($trashCount, 0, ',', '.');
    // Aksi "semua" mengikuti filter node aktif: hanya isi sampah node itu yang diproses.
    $scopeCount = $node ? $logs->total() : $trashCount;
    $scopeTotal = number_format($scopeCount, 0, ',', '.');
    $scopeLabel = $node ? ' untuk '.$node : '';
@endphp

<x-layouts.app title="Sampah" description="Data deteksi yang dipindahkan ke sampah. Data di sini tidak ikut dihitung di dashboard, peta, analisis, maupun ekspor sampai dipulihkan.">
    <x-slot:actions>
        <x-button variant="secondary" icon="list" :href="route('detections.index')">Data Deteksi</x-button>
        <form method="POST" action="{{ route('detections.trash.restore') }}"
              data-confirm="Pulihkan semua {{ $scopeTotal }} data deteksi di sampah{{ $scopeLabel }}?">
            @csrf
            @method('PATCH')
            <input type="hidden" name="all" value="1">
            @if ($node)
                <input type="hidden" name="node" value="{{ $node }}">
            @endif
            <x-button type="submit" variant="secondary" icon="restore" :disabled="$scopeCount === 0">Pulihkan semua{{ $node ? ' ('.$node.')' : '' }}</x-button>
        </form>
        <form method="POST" action="{{ route('detections.trash.destroy') }}"
              data-confirm="Hapus permanen semua {{ $scopeTotal }} data deteksi di sampah{{ $scopeLabel }}? Tindakan ini tidak dapat dibatalkan.">
            @csrf
            @method('DELETE')
            <input type="hidden" name="all" value="1">
            @if ($node)
                <input type="hidden" name="node" value="{{ $node }}">
            @endif
            <x-button type="submit" variant="danger-outline" icon="trash" :disabled="$scopeCount === 0">Kosongkan sampah{{ $node ? ' ('.$node.')' : '' }}</x-button>
        </form>
    </x-slot:actions>

    <x-slot:toolbar>
        <form method="GET" action="{{ route('detections.trash') }}"
              class="flex flex-wrap items-end gap-3 self-start rounded-xl bg-white p-3 shadow-xs ring-1 ring-slate-200">
            <label class="block">
                <span class="mb-1 block text-xs font-medium text-slate-500">Node</span>
                <select name="node" class="block rounded-lg border-0 bg-white py-1.5 pr-8 pl-3 text-sm text-slate-900 shadow-xs ring-1 ring-slate-300 ring-inset focus:ring-2 focus:ring-emerald-600 focus:outline-none">
                    <option value="">Semua node</option>
                    @foreach (array_keys(config('hamapintar.nodes')) as $option)
                        <option value="{{ $option }}" @selected($node === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </label>
            <x-button type="submit" variant="secondary" icon="funnel">Terapkan</x-button>
        </form>
    </x-slot:toolbar>

    <x-card title="Isi Sampah" icon="trash" :padded="false"
            :description="number_format($logs->total(), 0, ',', '.').' data'.($node ? ' untuk '.$node : '').' dari '.$total.' data di sampah'">
        <x-slot:actions>
            {{-- Satu form, dua aksi: tombol mengirim _method & formaction masing-masing. Checkbox memakai form="trash-bulk-form". --}}
            <form id="trash-bulk-form" method="POST" action="{{ route('detections.trash.restore') }}"
                  class="flex items-center gap-3" data-bulk-form>
                @csrf
                <span class="text-xs text-slate-500"><span data-bulk-count>0</span> dipilih</span>
                <x-button type="submit" variant="secondary" icon="restore" disabled data-bulk-submit
                          name="_method" value="PATCH" formaction="{{ route('detections.trash.restore') }}"
                          data-confirm-template="Pulihkan :count data deteksi terpilih?">Pulihkan</x-button>
                <x-button type="submit" variant="danger" icon="trash" disabled data-bulk-submit
                          name="_method" value="DELETE" formaction="{{ route('detections.trash.destroy') }}"
                          data-confirm-template="Hapus permanen :count data deteksi terpilih? Tindakan ini tidak dapat dibatalkan.">Hapus permanen</x-button>
            </form>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <th scope="col" class="w-px py-3 pr-1 pl-5">
                            <input type="checkbox" class="size-4 cursor-pointer accent-emerald-600" data-bulk-all
                                   aria-label="Pilih semua di halaman ini" title="Pilih semua di halaman ini" @disabled($logs->isEmpty())>
                        </th>
                        <th scope="col" class="px-5 py-3">Waktu Deteksi</th>
                        <th scope="col" class="px-5 py-3">Node</th>
                        <th scope="col" class="px-5 py-3">Dipindahkan pada</th>
                        <th scope="col" class="px-5 py-3">Dipindahkan oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($logs as $log)
                        <tr class="transition hover:bg-slate-50 has-checked:bg-emerald-50/50">
                            <td class="w-px py-3 pr-1 pl-5">
                                <input type="checkbox" name="ids[]" value="{{ $log->id }}" form="trash-bulk-form"
                                       class="size-4 cursor-pointer accent-emerald-600" data-bulk-item
                                       aria-label="Pilih data {{ $log->node_name }} {{ $log->detected_at->format('d/m/Y H:i:s') }}">
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <span class="font-medium text-slate-900">{{ $log->detected_at->translatedFormat('d M Y') }}</span>
                                <span class="ml-1 text-slate-500">{{ $log->detected_at->format('H:i:s') }}</span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3"><x-detection.node-badge :node="$log->node_name" /></td>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-500" title="{{ $log->deleted_at->translatedFormat('d M Y H:i:s') }}">
                                {{ $log->deleted_at->translatedFormat('d M Y, H:i') }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-700">{{ $log->deletedBy?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-empty-state icon="trash" title="Sampah kosong" description="Data deteksi yang dipindahkan ke sampah akan muncul di sini dan dapat dipulihkan." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links() }}
    </x-card>
</x-layouts.app>
