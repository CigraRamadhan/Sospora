<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('booking', function (Blueprint $table) {
            $table->foreignId('lapangan_id')
                ->nullable()
                ->after('sarana_id')
                ->constrained('sarana_lapangan')
                ->nullOnDelete();

            $table->index(['sarana_id', 'lapangan_id', 'tanggal'], 'booking_sarana_lapangan_tanggal_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('booking', function (Blueprint $table) {
            $table->dropIndex('booking_sarana_lapangan_tanggal_idx');
            $table->dropConstrainedForeignId('lapangan_id');
        });
    }
};
