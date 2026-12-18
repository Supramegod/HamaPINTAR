<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sampah data deteksi: baris yang dihapus pengguna hanya ditandai `deleted_at`
     * (dan siapa yang menghapus) sehingga admin dapat memulihkannya.
     */
    public function up(): void
    {
        Schema::table('detection_logs', function (Blueprint $table) {
            $table->softDeletes()->index();
            $table->foreignId('deleted_by')
                ->nullable()
                ->after('deleted_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('detection_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
        });
    }
};
