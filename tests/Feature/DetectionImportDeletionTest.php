<?php

namespace Tests\Feature;

use App\Models\DetectionImport;
use App\Models\DetectionLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DetectionImportDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const CSV_PERTAMA = "waktu,node,latitude,longitude\n"
        ."2026/11/20 18:15:00,PIR 1,-7.252,112.7944\n"
        ."2026/11/21 20:05:00,PIR 2,-7.2521,112.7946\n";

    // Dua baris pertama sama dengan CSV_PERTAMA, dua baris baru.
    private const CSV_KEDUA = self::CSV_PERTAMA
        ."2026/11/22 02:30:00,PIR 4,-7.2523,112.7941\n"
        ."2026/11/23 04:10:00,PIR 5,-7.2524,112.7942\n";

    private function upload(string $content, string $name): TestResponse
    {
        return $this->post(route('detections.import'), [
            'csv_file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    /** @return array{0: DetectionImport, 1: DetectionImport} */
    private function uploadKeduanya(): array
    {
        $this->upload(self::CSV_PERTAMA, 'pertama.csv')->assertSessionHasNoErrors();
        $this->upload(self::CSV_KEDUA, 'kedua.csv')->assertSessionHasNoErrors();

        return [
            DetectionImport::where('original_name', 'pertama.csv')->sole(),
            DetectionImport::where('original_name', 'kedua.csv')->sole(),
        ];
    }

    public function test_baris_baru_tertaut_ke_unggahan_dan_duplikat_tetap_milik_unggahan_pertama(): void
    {
        $this->actingAs(User::factory()->create());
        [$pertama, $kedua] = $this->uploadKeduanya();

        $this->assertSame(2, $pertama->detections()->count());
        $this->assertSame(2, $kedua->detections()->count());
        $this->assertEqualsCanonicalizing(['PIR 4', 'PIR 5'], $kedua->detections()->pluck('node_name')->all());
        $this->assertTrue(DetectionLog::where('node_name', 'PIR 1')->sole()->import->is($pertama));
    }

    public function test_admin_menghapus_data_unggahan_kedua_saja(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$pertama, $kedua] = $this->uploadKeduanya();

        $this->delete(route('detections.imports.destroy-data', $kedua))
            ->assertRedirect()
            ->assertSessionHas('success', '2 data deteksi dari "kedua.csv" dihapus permanen beserta riwayatnya. Berkas tersebut kini dapat diunggah ulang.');

        $this->assertModelMissing($kedua);
        $this->assertModelExists($pertama);
        $this->assertEqualsCanonicalizing(['PIR 1', 'PIR 2'], DetectionLog::pluck('node_name')->all());

        // Berkas yang sama boleh diunggah ulang dan barisnya kembali.
        $this->upload(self::CSV_KEDUA, 'kedua.csv')->assertSessionHasNoErrors();
        $this->assertSame(4, DetectionLog::count());
    }

    public function test_hapus_data_unggahan_tanpa_baris_tertaut_hanya_menghapus_riwayat(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $log = DetectionLog::factory()->create();
        $import = DetectionImport::factory()->create(['original_name' => 'kosong.csv']);

        $this->delete(route('detections.imports.destroy-data', $import))
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_starts_with($msg, '0 data deteksi dari "kosong.csv"'));

        $this->assertModelMissing($import);
        $this->assertModelExists($log);
    }

    public function test_hapus_riwayat_saja_melepas_tautan_tanpa_menghapus_data(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [, $kedua] = $this->uploadKeduanya();

        $this->delete(route('detections.imports.destroy', $kedua))->assertSessionHas('success');

        $this->assertSame(4, DetectionLog::count());
        $this->assertSame(2, DetectionLog::whereNull('detection_import_id')->count());
    }

    public function test_petugas_tidak_boleh_menghapus_data_unggahan(): void
    {
        $this->actingAs(User::factory()->create());
        [, $kedua] = $this->uploadKeduanya();

        $this->delete(route('detections.imports.destroy-data', $kedua))->assertForbidden();

        $this->get(route('detections.imports.index'))
            ->assertOk()
            ->assertDontSee(route('detections.imports.destroy-data', $kedua))
            ->assertDontSee('Hapus beserta data');

        $this->assertModelExists($kedua);
        $this->assertSame(4, DetectionLog::count());
    }

    public function test_halaman_riwayat_admin_menampilkan_tombol_dan_keterangan_data_lama(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [, $kedua] = $this->uploadKeduanya();

        // Unggahan lama tanpa data tertaut (sebelum kolom detection_import_id ada).
        $lama = DetectionImport::create([
            'original_name' => 'lama.csv', 'file_size' => 10, 'file_hash' => str_repeat('a', 64), 'created_count' => 5,
        ]);

        $this->get(route('detections.imports.index'))
            ->assertOk()
            ->assertSee(route('detections.imports.destroy-data', $kedua))
            ->assertSee('Hapus permanen 2 data deteksi dari', false)
            ->assertDontSee(route('detections.imports.destroy-data', $lama))
            ->assertSee('Tidak ada data tertaut');
    }
}
