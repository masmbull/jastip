<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Foto bukti drop-off (resi/nota kurir) yang diunggah dari menu Packing.
            $table->string('resi_photo_path')->nullable()->after('resi');
            $table->timestamp('resi_photo_uploaded_at')->nullable()->after('resi_photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['resi_photo_path', 'resi_photo_uploaded_at']);
        });
    }
};
