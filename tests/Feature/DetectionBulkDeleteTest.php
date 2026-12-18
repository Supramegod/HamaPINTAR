<?php

namespace Tests\Feature;

use App\Models\DetectionImport;
use App\Models\DetectionLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DetectionBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_hapus_sesuai_filter_hanya_memindahkan_data_di_periode_dan_node_ke_sampah(): void
    {
        $inside = now()->subDays(3)->setTime(19, 0);
        DetectionLog::factory()->count(4)->sequence(fn ($s) => ['detected_at' => $inside->copy()->addMinutes($s->index)])->create(['node_name' => 'PIR 1']);
        $otherNode = DetectionLog::factory()->create(['node_name' => 'PIR 2', 'detected_at' => $inside]);
        $outside = DetectionLog::factory()->create(['node_name' => 'PIR 1', 'detected_at' => now()->subDays(20)]);

        $filter = ['start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->toDateString(), 'node' => 'PIR 1'];

        $this->actingAs($this->admin())
            ->delete(route('detections.destroy-filtered'), $filter)
            ->assertRedirect(route('detections.index', $filter))
            ->assertSessionHas('success', fn ($msg) => str_starts_with($msg, '4 data deteksi PIR 1') && str_ends_with($msg, 'dipindahkan ke sampah.'));

        $this->assertSame(2, DetectionLog::count());
        $this->assertSame(4, DetectionLog::onlyTrashed()->where('node_name', 'PIR 1')->count());
        $this->assertModelExists($otherNode);
        $this->assertModelExists($outside);
    }

    public function test_hapus_sesuai_filter_memvalidasi_filter(): void
    {
        $log = DetectionLog::factory()->create();

        $this->actingAs($this->admin())
            ->delete(route('detections.destroy-filtered'), ['node' => 'PIR 99'])
            ->assertRedirect(route('detections.index'))
            ->assertSessionHasErrors('node');

        $this->assertModelExists($log);
    }

    public function test_hapus_sesuai_filter_menolak_rentang_terbalik(): void
    {
        $log = DetectionLog::factory()->create(['detected_at' => now()->subDays(2)]);

        $this->actingAs($this->admin())
            ->delete(route('detections.destroy-filtered'), [
                'start_date' => now()->toDateString(),
                'end_date' => now()->subDays(5)->toDateString(),
            ])
            ->assertRedirect(route('detections.index'))
            ->assertSessionHasErrors('end_date');

        $this->assertModelExists($log);
    }

    public function test_hapus_terpilih(): void
    {
        $logs = DetectionLog::factory()->count(5)->create();
        $ids = $logs->take(3)->pluck('id')->all();

        $this->actingAs($this->admin())
            ->from(route('detections.index'))
            ->delete(route('detections.destroy-selected'), ['ids' => $ids])
            ->assertRedirect(route('detections.index'))
            ->assertSessionHas('success', '3 data deteksi terpilih dipindahkan ke sampah.');

        $this->assertSame(2, DetectionLog::count());
        $this->assertSame(0, DetectionLog::whereKey($ids)->count());
        $this->assertSame(3, DetectionLog::onlyTrashed()->whereKey($ids)->count());
    }

    public function test_hapus_terpilih_memvalidasi_ids(): void
    {
        $log = DetectionLog::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('detections.destroy-selected'), [])->assertSessionHasErrors('ids');
        $this->actingAs($admin)->delete(route('detections.destroy-selected'), ['ids' => []])->assertSessionHasErrors('ids');
        $this->actingAs($admin)->delete(route('detections.destroy-selected'), ['ids' => 'abc'])->assertSessionHasErrors('ids');
        $this->actingAs($admin)->delete(route('detections.destroy-selected'), ['ids' => ['abc']])->assertSessionHasErrors('ids.0');
        $this->actingAs($admin)->delete(route('detections.destroy-selected'), ['ids' => [$log->id, $log->id]])->assertSessionHasErrors('ids.0');
        $this->actingAs($admin)->delete(route('detections.destroy-selected'), ['ids' => range(1, 501)])->assertSessionHasErrors('ids');

        $this->assertModelExists($log);
    }

    public function test_hapus_terpilih_dengan_id_yang_sudah_tidak_ada(): void
    {
        [$target, $other] = DetectionLog::factory()->count(2)->create();

        $this->actingAs($this->admin())
            ->from(route('detections.index'))
            ->delete(route('detections.destroy-selected'), ['ids' => [$target->id, 999999]])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '1 data deteksi terpilih dipindahkan ke sampah.');

        $this->assertSoftDeleted($target);
        $this->assertModelExists($other);
    }

    public function test_hapus_terpilih_kembali_ke_tabel_dengan_filter_tanpa_halaman(): void
    {
        $log = DetectionLog::factory()->create();
        $filter = ['start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->toDateString(), 'node' => 'PIR 1'];

        $this->actingAs($this->admin())
            ->from(route('detections.index', [...$filter, 'page' => 3]))
            ->delete(route('detections.destroy-selected'), ['ids' => [$log->id]])
            ->assertRedirect(route('detections.index', $filter));
    }

    public function test_kosongkan_semua_data_tanpa_riwayat_unggahan(): void
    {
        DetectionLog::factory()->count(7)->create();
        DetectionImport::factory()->count(2)->create();

        $this->actingAs($this->admin())
            ->delete(route('detections.destroy-all'), ['confirmation' => 'HAPUS SEMUA'])
            ->assertRedirect(route('detections.index'))
            ->assertSessionHas('success', 'Semua data deteksi dikosongkan (7 data dihapus permanen, termasuk isi sampah).');

        $this->assertSame(0, DetectionLog::withTrashed()->count());
        $this->assertSame(2, DetectionImport::count());
    }

    public function test_kosongkan_semua_data_beserta_riwayat_unggahan(): void
    {
        DetectionLog::factory()->count(3)->create();
        DetectionImport::factory()->count(2)->create();

        $this->actingAs($this->admin())
            ->delete(route('detections.destroy-all'), ['confirmation' => 'HAPUS SEMUA', 'clear_imports' => '1'])
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, '3 data dihapus') && str_contains($msg, 'Riwayat unggahan juga dihapus'));

        $this->assertSame(0, DetectionLog::withTrashed()->count());
        $this->assertSame(0, DetectionImport::count());
    }

    public function test_kosongkan_semua_data_wajib_konfirmasi_persis(): void
    {
        DetectionLog::factory()->count(2)->create();
        DetectionImport::factory()->create();
        $admin = $this->admin();

        foreach ([[], ['confirmation' => 'hapus semua'], ['confirmation' => 'HAPUS']] as $payload) {
            $this->actingAs($admin)
                ->delete(route('detections.destroy-all'), [...$payload, 'clear_imports' => '1'])
                ->assertSessionHasErrorsIn('deleteAll', 'confirmation');
        }

        $this->assertSame(2, DetectionLog::count());
        $this->assertSame(1, DetectionImport::count());
    }

    public function test_petugas_tidak_bisa_kosongkan_semua_data(): void
    {
        DetectionLog::factory()->count(2)->create();
        DetectionImport::factory()->create();
        $petugas = User::factory()->create();

        $this->actingAs($petugas)->delete(route('detections.destroy-all'), ['confirmation' => 'HAPUS SEMUA', 'clear_imports' => '1'])->assertForbidden();

        $this->assertSame(2, DetectionLog::count());
        $this->assertSame(1, DetectionImport::count());
    }

    public function test_kontrol_pindah_ke_sampah_untuk_semua_dan_kosongkan_hanya_untuk_admin(): void
    {
        DetectionLog::factory()->count(2)->create();

        $this->actingAs(User::factory()->create())->get(route('detections.index'))
            ->assertOk()
            ->assertSee('Pindahkan hasil filter ke sampah')
            ->assertSee('form="bulk-delete-form"', false)
            ->assertDontSee('Kosongkan semua data')
            ->assertDontSee('delete-all-dialog')
            ->assertDontSee(route('detections.trash'));

        $this->actingAs($this->admin())->get(route('detections.index'))
            ->assertOk()
            ->assertSee('Pindahkan hasil filter ke sampah')
            ->assertSee('Kosongkan semua data')
            ->assertSee('Pindahkan ke sampah')
            ->assertSee('form="bulk-delete-form"', false)
            ->assertSee('delete-all-dialog')
            ->assertSee(route('detections.trash'));
    }
}
