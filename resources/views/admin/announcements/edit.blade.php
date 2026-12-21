@extends('layouts.admin')
@section('title', 'Edit Pengumuman | ' . setting('brand_name'))

@section('content')
<div class="space-y-6">
    <x-page-header title="Edit Pengumuman" subtitle="Perbarui isi atau jadwal tampil" class="animate-fade-up">
        <x-btn as="a" :href="route('admin.announcements.index')" variant="ghost" icon="arrow-left">Kembali</x-btn>
    </x-page-header>

    <form method="POST" action="{{ route('admin.announcements.update', $announcement) }}" class="max-w-3xl animate-fade-up" style="animation-delay: 120ms">
        @csrf
        @method('PUT')
        @include('admin.announcements._form', ['submitLabel' => 'Simpan Perubahan'])
    </form>
</div>
@endsection
