<?php

namespace Tests\Feature;

use App\Models\DetectionImport;
use App\Models\DetectionLog;
use App\Models\User;
use App\Services\Detection\DetectionReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DetectionTrashTest extends TestCase
{
    use RefreshDatabase;

    private const CSV = "waktu,node,latitude,longitude\n"
        ."2026/11/20 18:15:00,PIR 1,-7.252,112.7944\n"
        ."2026/11/21 20:05:00,PIR 2,-7.2521,112.7946\n"
        ."2026/11/22 02:30:00,PIR 4,-7.2523,112.7941\n";

    private function petugas(): User
    {
        return User::factory()->create();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function upload(string $content, string $name): TestResponse
    {
        return $this->post(route('detections.import'), [
            'csv_file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    // --- Pindah ke sampah (semua pengguna aktif) ---

    public function test_petugas_memindahkan_ke_sampah_per_baris_terpilih_dan_filter(): void
    {
        $petugas = $this->petugas();
        $day = now()->subDays(2)->setTime(19, 0);
        $single = DetectionLog::factory()->create(['node_name' => 'PIR 1', 'detected_at' => $day]);
        $selected = DetectionLog::factory()->count(2)->sequence(fn ($s) => ['detected_at' => $day->copy()->addMinutes($s->index + 1)])->create(['node_name' => 'PIR 1']);
        $filtered = DetectionLog::factory()->count(3)->sequence(fn ($s) => ['detected_at' => $day->copy()->addMinutes($s->index)])->create(['node_name' => 'PIR 3']);
        $kept = DetectionLog::factory()->create(['node_name' => 'PIR 5', 'detected_at' => $day]);

        $this->actingAs($petugas);

        $this->delete(route('detections.destroy', $single))->assertSessionHas('success');
        $this->from(route('detections.index'))
            ->delete(route('detections.destroy-selected'), ['ids' => $selected->pluck('id')->all()])
            ->assertSessionHas('success', '2 data deteksi terpilih dipindahkan ke sampah.');
        $this->delete(route('detections.destroy-filtered'), [
            'start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->toDateString(), 'node' => 'PIR 3',
        ])->assertSessionHas('success', fn ($msg) => str_starts_with($msg, '3 data deteksi PIR 3'));

        foreach ([$single, ...$selected, ...$filtered] as $log) {
            $this->assertSoftDeleted($log);
        }
        $this->assertSame(6, DetectionLog::onlyTrashed()->where('deleted_by', $petugas->id)->count());
        $this->assertNotSoftDeleted($kept);
        $this->assertSame(1, DetectionLog::count());
    }

    public function test_baris_yang_sudah_di_sampah_tidak_ditimpa_pemindah_lain(): void
    {
        $first = $this->petugas();
        $log = DetectionLog::factory()->trashedBy($first)->create();

        $this->actingAs($this->petugas())
            ->from(route('detections.index'))
            ->delete(route('detections.destroy-selected'), ['ids' => [$log->id]])
            ->assertSessionHas('success', '0 data deteksi terpilih dipindahkan ke sampah.');

        $this->assertSame($first->id, DetectionLog::withTrashed()->find($log->id)->deleted_by);
    }

    // --- Data di sampah dikecualikan dari monitoring ---

    public function test_data_sampah_tidak_muncul_di_tabel_ekspor_dashboard_dan_prediksi(): void
    {
        $this->actingAs($this->petugas());
        $active = DetectionLog::factory()->create(['node_name' => 'PIR 1', 'detected_at' => now()->subDays(3)->setTime(19, 0)]);
        DetectionLog::factory()->trashedBy()->create(['node_name' => 'PIR 2', 'detected_at' => now()->subDays(2)->setTime(20, 0)]);
        DetectionLog::factory()->trashedBy()->create(['node_name' => 'PIR 2', 'detected_at' => now()->subDays(1)->setTime(21, 0)]);

        $this->get(route('detections.index'))
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 1 && $logs->first()->is($active));

        $csv = $this->get(route('detections.export'))->streamedContent();
        $this->assertStringNotContainsString('PIR 2', $csv);
        $this->assertStringContainsString('PIR 1', $csv);

        $this->get(route('dashboard'))->assertOk()->assertViewHas('stats', fn ($stats) => $stats->total === 1);

        $report = app(DetectionReportService::class);
        $this->assertSame(1, $report->totalCount());
        $this->assertCount(1, $report->logs(CarbonImmutable::today()->subDays(10), CarbonImmutable::today()));
        $this->assertSame([now()->subDays(3)->toDateString() => 1], DetectionLog::dailyTotals()->all());

        $this->get(route('map'))
            ->assertOk()
            ->assertViewHas('payload', fn ($payload) => array_column($payload['points'], 'node') === ['PIR 1'])
            ->assertViewHas('stats', fn ($stats) => $stats->total === 1);

        $this->get(route('analytics'))
            ->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats->total === 1);
    }

    public function test_riwayat_unggahan_hanya_menghitung_data_aktif(): void
    {
        $this->actingAs($this->admin());
        $this->upload(self::CSV, 'data.csv')->assertSessionHasNoErrors();
        DetectionLog::where('node_name', 'PIR 1')->sole()->delete();

        $this->get(route('detections.imports.index'))
            ->assertViewHas('imports', fn ($imports) => $imports->first()->detections_count === 2
                && $imports->first()->trashed_detections_count === 1)
            ->assertSee('Hapus permanen 3 data deteksi dari', false)
            ->assertSee('termasuk 1 di sampah');
    }

    // --- Hak akses sampah ---

    public function test_petugas_ditolak_untuk_sampah_dan_hapus_permanen(): void
    {
        $trashed = DetectionLog::factory()->trashedBy()->create();
        $active = DetectionLog::factory()->create();
        $import = DetectionImport::factory()->create();
        $this->actingAs($this->petugas());

        $this->get(route('detections.trash'))->assertForbidden();
        $this->patch(route('detections.trash.restore'), ['ids' => [$trashed->id]])->assertForbidden();
        $this->patch(route('detections.trash.restore'), ['all' => 1])->assertForbidden();
        $this->delete(route('detections.trash.destroy'), ['ids' => [$trashed->id]])->assertForbidden();
        $this->delete(route('detections.trash.destroy'), ['all' => 1])->assertForbidden();
        $this->delete(route('detections.destroy-all'), ['confirmation' => 'HAPUS SEMUA'])->assertForbidden();
        $this->delete(route('detections.imports.destroy-data', $import))->assertForbidden();

        $this->assertSoftDeleted($trashed);
        $this->assertNotSoftDeleted($active);
        $this->assertModelExists($import);
    }

    // --- Halaman sampah (admin) ---

    public function test_admin_melihat_halaman_sampah_dengan_filter_node(): void
    {
        $petugas = User::factory()->create(['name' => 'Petugas Sawah']);
        DetectionLog::factory()->count(2)->trashedBy($petugas)->create(['node_name' => 'PIR 1']);
        DetectionLog::factory()->trashedBy($petugas)->create(['node_name' => 'PIR 2']);
        DetectionLog::factory()->create(['node_name' => 'PIR 1']);

        $this->actingAs($this->admin());

        $this->get(route('detections.trash'))
            ->assertOk()
            ->assertSee('<title>Sampah', false)
            ->assertSee('Petugas Sawah')
            ->assertSee('form="trash-bulk-form"', false)
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 3)
            ->assertViewHas('trashCount', 3);

        $this->get(route('detections.trash', ['node' => 'PIR 2']))
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 1);

        $this->get(route('detections.trash', ['node' => 'PIR 99']))->assertSessionHasErrors('node');
    }

    public function test_admin_memulihkan_data_terpilih_dan_semua(): void
    {
        $by = $this->petugas();
        [$a, $b, $c] = DetectionLog::factory()->count(3)->trashedBy($by)->create();
        $this->actingAs($this->admin());

        $this->from(route('detections.trash', ['node' => 'PIR 1', 'page' => 2]))
            ->patch(route('detections.trash.restore'), ['ids' => [$a->id]])
            ->assertRedirect(route('detections.trash', ['node' => 'PIR 1']))
            ->assertSessionHas('success', '1 data deteksi dipulihkan dari sampah.');

        $this->assertNotSoftDeleted($a);
        $this->assertNull($a->fresh()->deleted_by);
        $this->assertSoftDeleted($b);

        $this->patch(route('detections.trash.restore'), ['all' => 1])
            ->assertSessionHas('success', 'Semua isi sampah dipulihkan (2 data deteksi).');

        $this->assertSame(3, DetectionLog::count());
        $this->assertSame(0, DetectionLog::onlyTrashed()->count());
        $this->assertSame(0, DetectionLog::whereNotNull('deleted_by')->count());
    }

    public function test_admin_menghapus_permanen_terpilih_dan_semua(): void
    {
        [$a, $b, $c] = DetectionLog::factory()->count(3)->trashedBy()->create();
        $active = DetectionLog::factory()->create();
        $this->actingAs($this->admin());

        $this->from(route('detections.trash'))
            ->delete(route('detections.trash.destroy'), ['ids' => [$a->id, $active->id]])
            ->assertSessionHas('success', '1 data deteksi dihapus permanen dari sampah.');

        $this->assertModelMissing($a);
        $this->assertNotSoftDeleted($active); // data aktif tidak tersentuh walau id-nya dikirim

        $this->delete(route('detections.trash.destroy'), ['all' => 1])
            ->assertSessionHas('success', 'Sampah dikosongkan (2 data deteksi dihapus permanen).');

        $this->assertModelMissing($b);
        $this->assertModelMissing($c);
        $this->assertModelExists($active);
    }

    public function test_aksi_semua_mengikuti_filter_node_halaman_sampah(): void
    {
        DetectionLog::factory()->count(2)->trashedBy()->create(['node_name' => 'PIR 1']);
        $pir2 = DetectionLog::factory()->trashedBy()->create(['node_name' => 'PIR 2']);
        $pir3 = DetectionLog::factory()->trashedBy()->create(['node_name' => 'PIR 3']);
        $this->actingAs($this->admin());

        $this->get(route('detections.trash', ['node' => 'PIR 2']))
            ->assertSee('<input type="hidden" name="node" value="PIR 2">', false)
            ->assertSee('Hapus permanen semua 1 data deteksi di sampah untuk PIR 2?', false)
            ->assertSee('Kosongkan sampah (PIR 2)');

        $this->from(route('detections.trash', ['node' => 'PIR 2']))
            ->delete(route('detections.trash.destroy'), ['all' => 1, 'node' => 'PIR 2'])
            ->assertRedirect(route('detections.trash', ['node' => 'PIR 2']))
            ->assertSessionHas('success', 'Sampah untuk PIR 2 dikosongkan (1 data deteksi dihapus permanen).');
        $this->assertModelMissing($pir2);
        $this->assertSame(3, DetectionLog::onlyTrashed()->count());

        $this->patch(route('detections.trash.restore'), ['all' => 1, 'node' => 'PIR 3'])
            ->assertSessionHas('success', 'Semua isi sampah untuk PIR 3 dipulihkan (1 data deteksi).');
        $this->assertNotSoftDeleted($pir3);
        $this->assertSame(2, DetectionLog::onlyTrashed()->where('node_name', 'PIR 1')->count());

        $this->delete(route('detections.trash.destroy'), ['all' => 1, 'node' => 'PIR 99'])->assertSessionHasErrors('node');
        $this->assertSame(2, DetectionLog::onlyTrashed()->count());
    }

    public function test_aksi_sampah_wajib_memilih_data(): void
    {
        $this->actingAs($this->admin());

        $this->patch(route('detections.trash.restore'), [])->assertSessionHasErrors('ids');
        $this->delete(route('detections.trash.destroy'), ['ids' => []])->assertSessionHasErrors('ids');
        $this->delete(route('detections.trash.destroy'), ['ids' => ['abc']])->assertSessionHasErrors('ids.0');
    }

    // --- Import ulang ---

    public function test_import_ulang_memulihkan_baris_di_sampah_dan_menghitungnya_baru(): void
    {
        $this->actingAs($this->admin());
        $this->upload(self::CSV, 'pertama.csv')->assertSessionHasNoErrors();
        DetectionLog::whereIn('node_name', ['PIR 1', 'PIR 2'])->get()->each->delete();

        // Berkas berbeda: 2 baris sama dengan yang di sampah, 1 sama dengan data aktif, 1 baru,
        // dan salinan baris sampah di dalam berkas yang sama (dihitung duplikat).
        $csv = self::CSV
            ."2026/11/20 18:15:00,PIR 1,-7.252,112.7944\n"
            ."2026/11/24 19:00:00,PIR 3,-7.2522,112.7943\n";
        $this->upload($csv, 'kedua.csv')
            ->assertSessionHas('success', 'Proses selesai. 3 data baru berhasil disimpan. (2 data duplikat otomatis dilewati).');

        $kedua = DetectionImport::where('original_name', 'kedua.csv')->sole();
        $this->assertSame(3, $kedua->created_count);
        $this->assertSame(2, $kedua->duplicate_count);
        $this->assertSame(4, DetectionLog::count());
        $this->assertSame(0, DetectionLog::onlyTrashed()->count());

        $restored = DetectionLog::where('node_name', 'PIR 1')->sole();
        $this->assertTrue($restored->import->is($kedua));
        $this->assertNull($restored->deleted_by);
        $this->assertEqualsCanonicalizing(['PIR 1', 'PIR 2', 'PIR 3'], $kedua->detections()->pluck('node_name')->all());
    }

    // --- Hapus permanen ikut menghapus isi sampah ---

    public function test_kosongkan_semua_dan_hapus_per_unggahan_ikut_menghapus_baris_di_sampah(): void
    {
        $this->actingAs($this->admin());
        $this->upload(self::CSV, 'data.csv')->assertSessionHasNoErrors();
        $import = DetectionImport::sole();
        DetectionLog::where('node_name', 'PIR 1')->sole()->delete();
        DetectionLog::factory()->create(['detected_at' => now()->subDay()]); // milik unggahan lain/manual

        $this->delete(route('detections.imports.destroy-data', $import))
            ->assertSessionHas('success', fn ($msg) => str_starts_with($msg, '3 data deteksi dari "data.csv" dihapus permanen'));
        $this->assertSame(1, DetectionLog::withTrashed()->count());
        $this->assertModelMissing($import);

        DetectionLog::factory()->trashedBy()->create(['detected_at' => now()->subDays(2)]);
        $this->delete(route('detections.destroy-all'), ['confirmation' => 'HAPUS SEMUA'])
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, '2 data dihapus permanen'));
        $this->assertSame(0, DetectionLog::withTrashed()->count());
    }
}
