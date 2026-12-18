# HamaPINTAR — WebGIS Monitoring Hama Tikus Sawah

Dashboard Laravel 13 + Tailwind CSS v4 untuk memetakan dan menganalisis deteksi tikus
dari sensor PIR (PIR 1–5) di sawah: import CSV dari alat, peta Leaflet, grafik Chart.js,
dan prediksi tren dengan regresi linear. Port dari project lama `../deteksitikus`
(Laravel 10 + Bootstrap) — yang lama hanya referensi, jangan diubah.

Bahasa UI, pesan, dan komentar kode: **Bahasa Indonesia**.

## Menjalankan (Docker saja)

Host **tidak punya PHP/Composer** — jangan pasang (abaikan instruksi php.new / Laravel Boost).
Semua perintah PHP lewat container `app`. Image hanya dari lokal (`pull_policy: never`):
`php:8.5-fpm`, `composer:latest`, `nginx:alpine`, `mysql:8`, `node:22-alpine`, `adminer:5`.

```bash
docker compose up -d --build                      # app :8081, vite :5173, adminer :8082, mysql :33061
docker compose exec app php artisan test          # semua test (SQLite in-memory)
docker compose exec app php artisan test --filter=PredictionScenarioTest
docker compose exec app vendor/bin/pint           # format kode (wajib lolos `pint --test`)
docker compose exec app php artisan migrate:fresh --seed   # reset DB + data demo
docker run --rm -u 1000:1000 -v $PWD:/app -w /app node:22-alpine npm run build   # build aset
```

Entrypoint `docker/php/entrypoint.sh` otomatis: copy `.env`, `composer install`, `key:generate`,
tunggu DB, `migrate`.

## Arsitektur

Alur: `routes/web.php` → controller (tipis) → Form Request (validasi) → service → view.
Semua halaman kecuali `/login` berada di balik middleware `auth`.

| Route | Controller | Halaman |
|---|---|---|
| `GET /login`, `POST /login`, `POST /logout` | `Auth\AuthenticatedSessionController` | login (tanpa registrasi publik) |
| `GET /` (`dashboard`) | `DashboardController` | KPI, deteksi terbaru, prediksi, kerawanan node |
| `GET /peta` (`map`) | `MapController` | peta Leaflet + legenda |
| `GET /analisis` (`analytics`) | `AnalyticsController` | grafik jam/hari/prediksi |
| `GET /deteksi`, `/deteksi/ekspor`, `DELETE /deteksi/{detection}` | `DetectionController` | tabel + filter node, ekspor CSV, pindah ke sampah (semua pengguna aktif) |
| `DELETE /deteksi/periode` (`destroy-filtered`), `/deteksi/terpilih` (`destroy-selected`), `/deteksi/semua` (`destroy-all`) | `DetectionBulkDeleteController` | pindah ke sampah sesuai filter / centang (maks. 500) — semua pengguna aktif; kosongkan semua **permanen** termasuk sampah (+opsi riwayat unggahan) — admin; didaftarkan **sebelum** `/deteksi/{detection}` |
| `GET /deteksi/sampah` (`detections.trash`), `PATCH /deteksi/sampah/pulihkan` (`detections.trash.restore`), `DELETE /deteksi/sampah` (`detections.trash.destroy`) | `DetectionTrashController` | sampah (admin): tabel + filter node, pulihkan / hapus permanen `ids[]` terpilih atau `all=1` (+`node` → hanya sampah node itu, mengikuti filter halaman); didaftarkan **sebelum** `/deteksi/{detection}` |
| `POST /deteksi/import`, `GET /deteksi/riwayat`, `DELETE /deteksi/riwayat/{import}`, `DELETE /deteksi/riwayat/{import}/data` (`detections.imports.destroy-data`) | `DetectionImportController` | unggah CSV, riwayat unggahan, hapus riwayat saja / hapus riwayat beserta data deteksinya (admin) |
| `/pengguna` resource (`users.*`, verb `tambah`/`ubah`) | `UserController` | CRUD pengguna, middleware `can:manage-users` |
| `GET/PUT /profil`, `PUT /profil/kata-sandi` | `ProfileController` | profil & ganti kata sandi |

| Lokasi | Isi |
|---|---|
| `app/Http/Requests/PeriodFilterRequest.php` | filter `start_date`/`end_date`/`node` untuk semua halaman monitoring + default |
| `app/Http/Requests/Detections/` | `DeleteFilteredDetectionsRequest` (turunan `PeriodFilterRequest`) & `DeleteSelectedDetectionsRequest` (`ids`) — Gate `trash-detections`; `DeleteAllDetectionsRequest` (`confirmation` = `HAPUS SEMUA`, error bag `deleteAll`, `clear_imports`), `TrashFilterRequest` (`node`), `TrashActionRequest` (`ids[]` atau `all=1`, `wantsAll()`, `ids()` → `null` = semua) — Gate `delete-detections` |
| `app/Http/Requests/{Auth,Users,Profile}/` | login (rate limit 5x per email+IP), tambah/ubah pengguna, profil, kata sandi |
| `app/Http/Middleware/EnsureUserIsActive.php` | logout paksa jika akun dinonaktifkan (di-append ke grup `web`) |
| `app/Services/Detection/DetectionReportService.php` | `query()`, `logs()`, `stats()`, `prediction()`, `totalCount()` — dipakai semua halaman |
| `app/Services/Detection/DetectionDeletionService.php` | soft delete: `trashFiltered()` (pakai `DetectionReportService::query()`), `trashIds()`, `trashOne()` — satu UPDATE `deleted_at` + `deleted_by`; permanen (`withTrashed()->forceDelete()`): `deleteAll(bool $alsoClearImports)`, `deleteByImport(DetectionImport)` (transaksi) — mengembalikan jumlah baris |
| `app/Services/Detection/DetectionTrashService.php` | sampah: `query(?node)`, `count()`, `restore(?ids, ?node)` (kosongkan `deleted_by`), `forceDelete(?ids, ?node)` — hanya menyentuh baris di sampah; `ids = null` = seluruh sampah (dibatasi `node` jika diisi) |
| `app/Services/Detection/DetectionAnalyzer.php` | agregasi per slot jam / hari / node (murni, tanpa query) |
| `app/Services/Detection/TrendPredictor.php` | regresi linear least squares + proyeksi N hari |
| `app/Services/Detection/DetectionCsvImporter.php` | parsing CSV, validasi baris; per chunk: pulihkan baris yang cocok di sampah (`restoreTrashed()`, dihitung baru, ditautkan ke unggahan ini) lalu `insertOrIgnore` sisanya; `import($path, ?int $importId)` mengisi `detection_import_id` |
| `app/Services/Detection/CsvFingerprint.php` | SHA-256 isi berkas ternormalisasi (tanpa BOM, CRLF→LF, spasi/baris kosong di ujung dibuang) |
| `app/Models/DetectionImport.php` | riwayat unggahan: pengunggah, nama berkas, `file_hash` (unik), jumlah baru/duplikat/tidak valid; `detections()` (hasMany; riwayat memakai `withCount` `detections` + `trashed_detections_count`) |
| `app/Data/` | DTO `final readonly`: `DetectionStats`, `TrendPrediction`, `ImportResult` |
| `app/Enums/` | `TrendStatus` (label, pesan, tone), `UserRole` (Admin/Petugas, label, deskripsi, `options()`) |
| `app/View/Presenters/` | `MapPayload`, `ChartPayload` → JSON untuk JS |
| `app/Models/User.php` | cast `role` → `UserRole`, `isAdmin()`, `initials()`, scope `search()` |
| `app/Models/DetectionLog.php` | `SoftDeletes` (`deleted_at` ber-index, `deleted_by` → users `nullOnDelete`, relasi `deletedBy()`), scope `detectedBetween()`, `dailyTotals()`, `import()` → `DetectionImport` (kolom `detection_import_id` nullable, `nullOnDelete`). Factory: `->trashedBy(?User)` |
| `app/Providers/AppServiceProvider.php` | Gate, `Password::defaults()` (min 8, huruf+angka), view paginasi, `Route::resourceVerbs` |
| `config/hamapintar.php` | node + warna, slot jam, rentang default, jumlah hari prediksi, batas import |

- Service menerima konfigurasi lewat `#[Config('hamapintar.…')]` di constructor → bisa di-`new` langsung di unit test.
- Nilai yang bisa berubah (node, warna, slot jam, rentang) taruh di `config/hamapintar.php`, jangan di-hardcode.
- Logika bisnis masuk service, bukan controller/view.

## Hak akses

| Gate | Siapa | Dipakai untuk |
|---|---|---|
| `manage-users` | admin | menu & route `/pengguna` |
| `trash-detections` | semua pengguna aktif (admin & petugas) | pindahkan data deteksi ke sampah (per baris, terpilih, sesuai filter) |
| `delete-detections` | admin | halaman & menu Sampah, pulihkan, hapus permanen, kosongkan semua, hapus beserta data per unggahan, hapus entri riwayat unggahan |
| `modify-account-status` | admin, **bukan untuk akun sendiri** | hapus pengguna, ubah peran/status aktif |

- Petugas: melihat semua halaman monitoring + unggah/ekspor CSV + pindahkan data ke sampah (tidak bisa memulihkan/hapus permanen).
- Admin tidak bisa menghapus, menonaktifkan, atau menurunkan perannya sendiri (field dinonaktifkan di form,
  diabaikan di controller, `role` hanya wajib jika bukan akun sendiri).
- Menonaktifkan/menghapus pengguna menghapus baris `sessions` miliknya.
- Akun awal dari `UserSeeder`: `admin@hamapintar.test` / `petugas@hamapintar.test`, kata sandi `password`
  (ditampilkan di halaman login hanya saat `APP_ENV=local`).

## Frontend

- **Tailwind murni, tanpa Bootstrap.** Jangan buat class `@apply` bergaya Bootstrap (`card`, `btn`,
  `form-input`, …) — styling lewat utility class di Blade component.
- Layout:
  - `components/layouts/app.blade.php` — sidebar (navigasi antar halaman, menu dikelompokkan Monitoring / Data /
    Administrasi, item ber-`can` disembunyikan, `aria-current` untuk item aktif, menu pengguna + logout),
    top bar dengan breadcrumb, judul halaman. Props `title`, `description`; slot `actions`, `toolbar`, `modals`.
    Dialog unggah CSV di-include global. Periode filter (`start_date`/`end_date`) ikut di link menu monitoring.
  - `components/layouts/guest.blade.php` — halaman login (panel brand + form).
- Komponen: `x-card`, `x-stat`, `x-button` (`variant` primary/secondary/ghost/danger/danger-outline, `href` → `<a>`; nonaktif = `cursor-not-allowed`, kursor tunggu hanya dipasang JS saat `data-loading-form` diproses), `x-badge`, `x-alert`,
  `x-flash`, `x-chart-card`, `x-icon` (Heroicons outline; tambah ikon di array `$paths`), `x-avatar`, `x-empty-state`,
  `x-period-filter` (`with-node` untuk filter node), `x-form.input|select|toggle` (pakai `bag` untuk error bag lain),
  `x-detection.prediction-card|node-ranking|node-badge`. Paginasi: `components/pagination.blade.php` (default view).
- Halaman: satu folder per fitur — `auth/`, `dashboard/`, `map/`, `analytics/`, `detections/` (+`partials/table` (checkbox & tombol "Pindahkan ke sampah" per baris, `trash-detections`), `partials/delete-all-dialog`,
  `partials/upload-dialog`, `imports` = riwayat unggahan, `trash` = sampah), `users/` (`index`, `form` untuk tambah & ubah), `profile/`.
- Menu "Sampah" di grup Data sidebar (`can` `delete-detections`) dengan badge jumlah (`'badge' => fn () => …`, tooltip `'badge_title'` dengan `:count` berformat sama dengan badge; closure hanya
  dievaluasi untuk item yang lolos `can`). `/deteksi` menampilkan tombol "Sampah" (+jumlah) untuk admin.
- JS (`resources/js/modules/`): `ui.js` (sidebar, `<dialog>`, dropzone, loading, `form[data-confirm]` — `data-confirm` pada tombol
  submit (`event.submitter`) didahulukan), `bulk-select.js` (checkbox `[data-bulk-item]` + `[data-bulk-all]` → `form[data-bulk-form]`;
  boleh beberapa `[data-bulk-submit]`, masing-masing `data-confirm-template` dengan `:count`), `map.js`, `charts.js`.
  Checkbox baris di luar form memakai atribut `form="bulk-delete-form"` / `form="trash-bulk-form"` agar tidak ada form bersarang.
  Halaman sampah: satu form, dua tombol (`name="_method" value="PATCH|DELETE"` + `formaction`) untuk pulihkan / hapus permanen.
  Tombol "Pulihkan semua" / "Kosongkan sampah" mengirim `node` aktif (label & teks konfirmasi menyebut node dan jumlahnya).
  Aksi massal terpilih (`[data-bulk-submit]`) sengaja **JS-only**: tombol dirender `disabled` dan diaktifkan `bulk-select.js`
  (konfirmasi juga butuh JS); validasi server `ids.required` tetap menjadi pengaman.
  Data halaman lewat `<script id="page-data" type="application/json">`: `points` → peta, `charts` → grafik
  (`canvas[data-chart="hour|day|prediction"]`).
- Chart.js memodifikasi objek options → `baseOptions()` adalah factory, buat baru per chart.
- Leaflet & Chart.js dari npm (di-bundle Vite), bukan CDN. Marker memakai `circleMarker` berwarna per node.
- Warna checkbox/radio pakai `accent-emerald-600`.

## Jebakan yang sudah pernah terjadi

- **Jangan taruh `DB_*` di `environment:` compose.** Laravel membaca `$_SERVER` lebih dulu sehingga override SQLite di
  `phpunit.xml` kalah, dan `RefreshDatabase` menghapus DB MySQL development. Konfigurasi DB hanya di `.env`.
- Jika service `vite` jalan, `public/hot` ada dan halaman memuat aset dari `:5173`; tanpa itu dari `public/build`.
- Duplikat dua lapis:
  1. **Berkas** — `ImportDetectionCsvRequest::after()` menolak berkas yang sidik jarinya sudah ada di `detection_imports`
     (pesan menyebut waktu, pengunggah, nama berkas asli). Controller mencatat `DetectionImport` **sebelum** import di
     transaksi yang sama, sehingga unique index `file_hash` juga menahan dua unggahan bersamaan
     (`UniqueConstraintViolationException` → error `csv_file`). Admin menghapus entri riwayat agar berkas boleh diunggah
     ulang; data deteksinya tidak ikut terhapus (tautannya jadi `null`). "Hapus beserta data" menghapus **permanen** deteksi
     yang tertaut ke unggahan itu (termasuk yang di sampah) lalu riwayatnya.
  2. **Baris** — unique index `(node_name, detected_at)`; jumlah duplikat = baris valid − baris ter-insert.
     Berkas berbeda yang sebagian barisnya sama tetap diproses. Baris duplikat tetap tertaut ke unggahan yang pertama
     menyimpannya, jadi menghapus data unggahan kedua tidak menghapus baris milik unggahan pertama. Data dari sebelum
     kolom `detection_import_id` ada bernilai `null` (riwayat menampilkan "Tidak ada data tertaut").
- **Soft delete**: `SoftDeletes` hanya menyaring query **Eloquent**. Query `DB::table('detection_logs')`/query builder mentah
  wajib `whereNull('deleted_at')`. Semua monitoring (dashboard, peta, analisis, prediksi, tabel, ekspor, `totalCount()`,
  `withCount` riwayat) lewat Eloquent. `Builder::delete()` SoftDeletes tidak mengisi `deleted_by` → pakai
  `DetectionDeletionService::trash*()` (UPDATE langsung). Hapus permanen wajib `withTrashed()->forceDelete()`.
  Route model binding `{detection}` tidak menemukan baris di sampah (404).
- Unique index `(node_name, detected_at)` juga berlaku untuk baris di sampah → importer memulihkannya (bukan insert) dan
  menghitungnya sebagai baris baru; salinan baris yang sama di berkas yang sama tetap dihitung duplikat.
  Pencocokan di `restoreTrashed()` memakai kunci `mb_strtolower(node)` + waktu karena collation MySQL (`utf8mb4_unicode_ci`)
  tidak membedakan huruf besar/kecil (di SQLite test perbandingannya biner — perilaku ini tidak teruji di test).
  SELECT baris sampah memakai `lockForUpdate()` (dalam transaksi import) agar tidak berubah sebelum UPDATE pemulihan.
- Query pakai `whereBetween` pada `detected_at` (bukan `DATE()`/`HOUR()`/`DAYNAME()`) agar index terpakai dan
  test tetap jalan di SQLite. Agregasi jam/hari dilakukan di PHP.
- Ekstensi `intl` tidak terpasang → jangan pakai `Number::format/fileSize`; format manual (lihat `DetectionImport::sizeForHumans()`).
- Ekstensi GD tidak terpasang di container → di test pakai `UploadedFile::fake()->create()`, bukan `->image()`.
- Timezone aplikasi `Asia/Jakarta` (`APP_TIMEZONE`); `detected_at` disimpan apa adanya dari alat (tanpa konversi).
- `fputcsv` memberi tanda kutip pada kolom waktu (ada spasi) — importer tetap bisa membacanya; di test, parse
  hasil ekspor dengan `str_getcsv`, jangan bandingkan string mentah.
- Hook GateGuard menahan perintah Bash yang menggabungkan penghapusan rekursif dengan perintah lain — jalankan
  penghapusan sebagai perintah terpisah.

## Domain

- Format CSV (baris 1 = header): `waktu,node,latitude,longitude`, waktu `Y/m/d H:i:s` atau `Y-m-d H:i:s`.
- Slot jam per 2 jam: 18, 20, 22, 00, 02, 04, 06 — deteksi 19:40 masuk slot 18:00; jam 08–17 tidak ditampilkan.
- Prediksi memakai **seluruh riwayat** (tidak ikut filter tanggal); hari tanpa deteksi diisi 0; butuh ≥ 2 hari;
  hasil negatif dipotong ke 0; `m > 0` → Meningkat.
- Metode prediksi masih akan ditinjau (keterbatasan: tidak ada ambang signifikansi, lambat merespons lonjakan baru —
  lihat skenario 05 & 08). Jangan ganti metode tanpa diminta.

## Test

- `tests/Unit/` — `DetectionAnalyzer`, `TrendPredictor` (PHPUnit murni, tanpa framework).
- `tests/Feature/` — `AuthTest`, `UserManagementTest`, `ProfileTest`, `PagesTest` (semua halaman + menu per peran, termasuk menu Sampah; `aria-current` tunggal di Sampah & Riwayat Unggahan),
  `DashboardTest`, `DetectionImportTest`, `DetectionManagementTest` (filter, paginasi, ekspor round-trip, pindah ke sampah per baris oleh petugas/admin),
  `DetectionBulkDeleteTest` (pindah ke sampah sesuai filter / terpilih, kosongkan semua permanen, validasi termasuk rentang terbalik & id tak ada, redirect tanpa `page`, petugas 403 untuk kosongkan semua, `clear_imports`),
  `DetectionTrashTest` (petugas pindah ke sampah + `deleted_by`, data sampah dikecualikan dari tabel/ekspor/dashboard/prediksi/riwayat, petugas 403 untuk sampah & aksi permanen, admin pulihkan/hapus permanen terpilih & semua, aksi semua mengikuti filter node, peta & analisis mengecualikan sampah, import ulang memulihkan baris sampah, kosongkan semua & hapus per unggahan ikut menghapus sampah),
  `DetectionImportDeletionTest` (tautan unggahan↔deteksi, hapus data per unggahan termasuk unggahan tanpa baris tertaut, unggah ulang, petugas 403),
  `PredictionScenarioTest` (upload tiap CSV fixture lewat endpoint asli), `DuplicateFileUploadTest`.
- `tests/Unit/CsvFingerprintTest` — normalisasi sidik jari berkas.
- Feature test halaman yang dilindungi wajib `actingAs(User::factory()->create())`; admin: `User::factory()->admin()`,
  nonaktif: `->inactive()`.
- `tests/Fixtures/csv/` — CSV dummy per skenario + `expected.json` dari `generate.py` (seed tetap) + `KETERANGAN.md`.
  Jika `TrendPredictor` diubah, perbarui `generate.py` lalu regenerasi:
  `python3 tests/Fixtures/csv/generate.py tests/Fixtures/csv`.
