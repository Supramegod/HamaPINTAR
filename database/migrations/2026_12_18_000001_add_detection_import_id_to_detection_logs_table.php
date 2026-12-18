<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menautkan deteksi ke unggahan yang pertama kali menyimpannya.
     * Data lama (sebelum fitur ini) tetap null.
     */
    public function up(): void
    {
        Schema::table('detection_logs', function (Blueprint $table) {
            $table->foreignId('detection_import_id')
                ->nullable()
                ->after('longitude')
                ->index()
                ->constrained('detection_imports')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('detection_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('detection_import_id');
        });
    }
};
