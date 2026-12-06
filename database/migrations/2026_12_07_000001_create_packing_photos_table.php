<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto hasil packing per pesanan. Satu pesanan bisa punya banyak foto,
 * dan seluruh foto itu dibagikan sekaligus lewat share sheet WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packing_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_photos');
    }
};
