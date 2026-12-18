@php($filters = array_filter(request()->only(['start_date', 'end_date', 'node'])))
@php($periodLabel = $startDate->translatedFormat('d M Y').' – '.$endDate->translatedFormat('d M Y'))

<x-layouts.app title="Data Deteksi" description="Seluruh catatan deteksi dari sensor PIR. Unggah data alat atau ekspor untuk diolah lebih lanjut.">
    <x-slot:actions>
        @can('delete-detections')
            <x-button variant="ghost" icon="trash" :href="route('detections.trash')">
                Sampah
                @if ($trashCount)
                    <x-badge>{{ number_format($trashCount, 0, ',', '.') }}</x-badge>
                @endif
            </x-button>
        @endcan
        <x-button variant="secondary" icon="download" :href="route('detections.export', $filters)">Ekspor CSV</x-button>
        <x-button icon="upload" data-open-dialog="upload-dialog">Unggah Data</x-button>
    </x-slot:actions>

    <x-slot:toolbar>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <x-period-filter :start="$startDate" :end="$endDate" :node="$node" with-node class="self-start" />

            @can('trash-detections')
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('detections.destroy-filtered') }}"
                          data-confirm="Pindahkan {{ number_format($logs->total(), 0, ',', '.') }} data deteksi {{ $node ?? 'semua node' }} pada periode {{ $periodLabel }} ke sampah? Admin dapat memulihkannya dari halaman Sampah.">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="start_date" value="{{ $startDate->toDateString() }}">
                        <input type="hidden" name="end_date" value="{{ $endDate->toDateString() }}">
                        @if ($node)
                            <input type="hidden" name="node" value="{{ $node }}">
                        @endif
                        <x-button type="submit" variant="danger-outline" icon="funnel" :disabled="$logs->total() === 0">Pindahkan hasil filter ke sampah</x-button>
                    </form>
                    @can('delete-detections')
                        <x-button variant="danger-outline" icon="trash" data-open-dialog="delete-all-dialog">Kosongkan semua data</x-button>
                    @endcan
                </div>
            @endcan
        </div>
    </x-slot:toolbar>

    <x-card title="Catatan Deteksi" icon="list" :padded="false"
            :description="number_format($logs->total(), 0, ',', '.').' data'.($node ? ' untuk '.$node : '').' pada periode terpilih'">
        @can('trash-detections')
            <x-slot:actions>
                {{-- Checkbox baris memakai atribut form="bulk-delete-form" agar tidak ada form bersarang --}}
                <form id="bulk-delete-form" method="POST" action="{{ route('detections.destroy-selected') }}"
                      class="flex items-center gap-3" data-bulk-form data-confirm="Pindahkan data deteksi terpilih ke sampah?">
                    @csrf
                    @method('DELETE')
                    <span class="text-xs text-slate-500"><span data-bulk-count>0</span> dipilih</span>
                    <x-button type="submit" variant="danger" icon="trash" disabled data-bulk-submit
                              data-confirm-template="Pindahkan :count data deteksi terpilih ke sampah?">Pindahkan ke sampah</x-button>
                </form>
            </x-slot:actions>
        @endcan

        @include('detections.partials.table', ['logs' => $logs, 'withActions' => true])
        {{ $logs->links() }}
    </x-card>

    @can('delete-detections')
        <x-slot:modals>
            @include('detections.partials.delete-all-dialog', ['totalAll' => $totalAll, 'trashCount' => $trashCount])
        </x-slot:modals>
    @endcan
</x-layouts.app>
