@extends('layouts.admin')

@section('title', 'Edit Dokter')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/crud.css') }}">
@endpush

@section('content')
<!-- Page Header -->
<div class="mb-6">
    <a href="{{ route('doctors.index') }}" class="text-sm font-semibold text-blue-600 hover:underline flex items-center gap-1 mb-2">&larr; Kembali ke Daftar</a>
    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Edit Data Dokter</h1>
    <p class="text-sm text-slate-500">Perbarui informasi dokter untuk data operasional klinik.</p>
</div>

<!-- Form Card -->
<div class="bg-white border border-slate-200 rounded-xl shadow-sm max-w-2xl p-6 sm:p-8">
    <form action="{{ route('doctors.update', $doctor->id) }}" method="POST" class="flex flex-col gap-5">
        @csrf
        @method('PUT')

        <!-- Nama Dokter -->
        <div class="flex flex-col gap-1.5">
            <label for="name" class="text-sm font-semibold text-slate-700">Nama Lengkap Dokter</label>
            <input type="text" name="name" id="name" value="{{ old('name', $doctor->name) }}" required
                class="w-full px-4 py-2.5 rounded-lg border @error('name') border-red-300 bg-red-50/20 @else border-slate-300 focus:border-blue-500 @enderror focus:outline-none transition text-sm"
                placeholder="dr. Ahmad Subarjo, Sp.A">
            @error('name')
                <span class="text-xs text-red-600 font-medium">{{ $message }}</span>
            @enderror
        </div>

        <!-- Kategori Spesialisasi (untuk Filter Booking) -->
        <div class="flex flex-col gap-1.5">
            <label for="specialization_id" class="text-sm font-semibold text-slate-700">Kategori Spesialisasi (Filter Booking)</label>
            <select name="specialization_id" id="specialization_id" required
                class="w-full px-4 py-2.5 rounded-lg border @error('specialization_id') border-red-300 bg-red-50/20 @else border-slate-300 focus:border-blue-500 @enderror focus:outline-none transition text-sm bg-white">
                <option value="" disabled {{ old('specialization_id', $doctor->specialization_id) ? '' : 'selected' }}>-- Pilih Kategori Spesialisasi --</option>
                @foreach($specializations as $spec)
                    <option value="{{ $spec->id }}" {{ old('specialization_id', $doctor->specialization_id) == $spec->id ? 'selected' : '' }}>
                        {{ $spec->name }}
                    </option>
                @endforeach
            </select>
            @error('specialization_id')
                <span class="text-xs text-red-600 font-medium">{{ $message }}</span>
            @enderror
        </div>

        <!-- Spesialisasi -->
        <div class="flex flex-col gap-1.5">
            <label for="specialization" class="text-sm font-semibold text-slate-700">Label Spesialisasi</label>
            <input type="text" name="specialization" id="specialization" value="{{ old('specialization', $doctor->specialization) }}" required
                class="w-full px-4 py-2.5 rounded-lg border @error('specialization') border-red-300 bg-red-50/20 @else border-slate-300 focus:border-blue-500 @enderror focus:outline-none transition text-sm"
                placeholder="Spesialis Anak / Dokter Umum">
            @error('specialization')
                <span class="text-xs text-red-600 font-medium">{{ $message }}</span>
            @enderror
        </div>

        <!-- Tarif Konsultasi -->
        <div class="flex flex-col gap-1.5">
            <label for="consultation_fee" class="text-sm font-semibold text-slate-700">Tarif Konsultasi (Rp)</label>
            <input type="number" name="consultation_fee" id="consultation_fee" value="{{ old('consultation_fee', (int) $doctor->consultation_fee) }}" min="0" step="1000" required
                class="w-full px-4 py-2.5 rounded-lg border @error('consultation_fee') border-red-300 bg-red-50/20 @else border-slate-300 focus:border-blue-500 @enderror focus:outline-none transition text-sm"
                placeholder="100000">
            @error('consultation_fee')
                <span class="text-xs text-red-600 font-medium">{{ $message }}</span>
            @enderror
        </div>

        <!-- Jadwal Praktek -->
        <div class="flex flex-col gap-1.5">
            <label for="schedule" class="text-sm font-semibold text-slate-700">Jadwal Praktek</label>
            <input type="text" name="schedule" id="schedule" value="{{ old('schedule', $doctor->schedule) }}" required
                class="w-full px-4 py-2.5 rounded-lg border @error('schedule') border-red-300 bg-red-50/20 @else border-slate-300 focus:border-blue-500 @enderror focus:outline-none transition text-sm"
                placeholder="Senin - Jumat, 08:00 - 14:00">
            @error('schedule')
                <span class="text-xs text-red-600 font-medium">{{ $message }}</span>
            @enderror
        </div>

        <!-- Nomor Telepon -->
        <div class="flex flex-col gap-1.5">
            <label for="phone" class="text-sm font-semibold text-slate-700">Nomor Telepon</label>
            <input type="text" name="phone" id="phone" value="{{ old('phone', $doctor->phone) }}" required
                class="w-full px-4 py-2.5 rounded-lg border @error('phone') border-red-300 bg-red-50/20 @else border-slate-300 focus:border-blue-500 @enderror focus:outline-none transition text-sm"
                placeholder="08123456789">
            @error('phone')
                <span class="text-xs text-red-600 font-medium">{{ $message }}</span>
            @enderror
        </div>

        <!-- Action Buttons -->
        <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
            <a href="{{ route('doctors.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50 transition">
                Batal
            </a>
            <button type="submit" class="px-5 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold shadow transition">
                Perbarui Dokter
            </button>
        </div>
    </form>
</div>
@endsection
