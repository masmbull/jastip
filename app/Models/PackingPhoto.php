<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto hasil packing milik satu pesanan (tahap setelah LUNAS).
 * Disimpan di disk publik sehingga bisa diambil oleh halaman admin
 * dan di-blob ulang oleh Web Share API sebelum dikirim ke WhatsApp.
 */
class PackingPhoto extends Model
{
    protected $fillable = [
        'order_id',
        'file_path',
        'file_name',
        'file_size',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * URL tampilan dengan cache-buster (foto bisa diganti dengan nama sama).
     */
    public function getUrlAttribute(): string
    {
        return media_url($this->file_path) ?? asset('storage/'.$this->file_path);
    }
}
