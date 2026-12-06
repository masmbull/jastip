<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu terakhir foto packing dibagikan ke WhatsApp pelanggan.
 * Dipakai badge "belum dikirim" di menu Packing supaya tidak ada
 * pesanan yang terlewat atau dobel dikirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('packing_sent_at')->nullable()->after('wa_invoice_error');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('packing_sent_at');
        });
    }
};
