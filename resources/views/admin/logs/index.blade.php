@extends('layouts.admin')

@section('title', 'Redis Log Viewer')

@section('content')
<!-- Page Header -->
<div class="mb-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Redis Logging &amp; Debugging Monitor</h1>
        <p class="text-sm text-slate-500">Pemantauan aktivitas sistem, audit antrean, dan pelacakan error secara terstruktur menggunakan Redis List (<code class="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded">{{ $redisStatus['log_key'] }}</code>).</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        @if($redisStatus['connected'])
            <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                Connected: {{ $redisStatus['label'] }}
            </span>
        @else
            <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                {{ $redisStatus['label'] }}
            </span>
        @endif

        <form action="{{ route('admin.logs.clear') }}" method="POST" class="inline">
            @csrf
            @method('DELETE')
            <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-xs font-bold transition">
                Bersihkan Log
            </button>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Log Tercatat</p>
        <p class="text-2xl font-extrabold text-slate-900 mt-1">{{ $stats['total'] }}</p>
    </div>
    <div class="bg-white border border-blue-200 rounded-xl p-4 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-blue-500">Level INFO</p>
        <p class="text-2xl font-extrabold text-blue-700 mt-1">{{ $stats['info'] }}</p>
    </div>
    <div class="bg-white border border-amber-200 rounded-xl p-4 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-amber-500">Level WARNING</p>
        <p class="text-2xl font-extrabold text-amber-600 mt-1">{{ $stats['warning'] }}</p>
    </div>
    <div class="bg-white border border-red-200 rounded-xl p-4 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-wider text-red-500">Level ERROR</p>
        <p class="text-2xl font-extrabold text-red-600 mt-1">{{ $stats['error'] }}</p>
    </div>
</div>

<!-- Debugging Simulation Panel (Demo UAS) -->
<div class="bg-slate-900 text-white rounded-xl p-5 mb-6 shadow-sm">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h2 class="text-sm font-bold uppercase tracking-wider text-blue-300">Simulasi 3 Kasus Debugging (Demo UAS)</h2>
            <p class="text-xs text-slate-300 mt-1">Klik tombol berikut untuk merekam contoh event debugging ke Redis secara real-time (data sensitif seperti password/NIK disensor otomatis).</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form action="{{ route('admin.logs.simulate') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="case" value="slot_conflict">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold transition">
                    1. Konflik Jadwal (WARNING)
                </button>
            </form>
            <form action="{{ route('admin.logs.simulate') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="case" value="slow_query">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-sky-500 hover:bg-sky-600 text-slate-950 text-xs font-bold transition">
                    2. Slow Response (WARNING)
                </button>
            </form>
            <form action="{{ route('admin.logs.simulate') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="case" value="runtime_error">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-500 hover:bg-red-600 text-white text-xs font-bold transition">
                    3. Runtime Exception (ERROR)
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="bg-white border border-slate-200 rounded-xl p-4 mb-6 shadow-sm">
    <form action="{{ route('admin.logs.index') }}" method="GET" class="flex flex-col sm:flex-row sm:items-end gap-3">
        <div class="sm:w-48 flex flex-col gap-1">
            <label for="level" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Level Log</label>
            <select name="level" id="level" class="px-3 py-2 rounded-lg border border-slate-300 text-sm bg-white focus:border-blue-500 focus:outline-none">
                <option value="">-- Semua Level --</option>
                @foreach(['INFO', 'WARNING', 'ERROR', 'DEBUG', 'CRITICAL'] as $lvl)
                    <option value="{{ $lvl }}" {{ $selectedLevel === $lvl ? 'selected' : '' }}>{{ $lvl }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex-1 flex flex-col gap-1">
            <label for="q" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Cari Event / Konteks</label>
            <input type="text" name="q" id="q" value="{{ $searchTerm }}" placeholder="Misal: booking.created, queue.called, slot_conflict..."
                   class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:border-blue-500 focus:outline-none">
        </div>

        <div class="flex gap-2">
            <a href="{{ route('admin.logs.index') }}" class="px-4 py-2 border border-slate-300 rounded-lg text-slate-700 text-sm font-semibold hover:bg-slate-50 transition">
                Reset
            </a>
            <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold rounded-lg shadow transition">
                Filter Log
            </button>
        </div>
    </form>
</div>

<!-- Log Entries Table -->
<div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
    @if(empty($logs))
        <div class="p-12 text-center text-slate-500 text-sm">
            Belum ada entri log pada Redis untuk filter saat ini. Coba lakukan aksi booking, panggil antrean, atau jalankan simulasi di atas.
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-700">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase font-semibold border-b border-slate-200">
                    <tr>
                        <th class="px-5 py-3">Waktu</th>
                        <th class="px-5 py-3">Level</th>
                        <th class="px-5 py-3">Event / Pesan</th>
                        <th class="px-5 py-3">Context (JSON)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($logs as $log)
                        @php
                            $lvl = strtoupper((string) ($log['level'] ?? 'INFO'));
                            $badgeClass = match ($lvl) {
                                'ERROR', 'CRITICAL' => 'bg-red-100 text-red-800',
                                'WARNING' => 'bg-amber-100 text-amber-800',
                                'DEBUG' => 'bg-slate-100 text-slate-700',
                                default => 'bg-blue-100 text-blue-800',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50 align-top">
                            <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs text-slate-500">
                                {{ $log['timestamp'] ?? '-' }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $badgeClass }}">
                                    {{ $lvl }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 font-mono text-xs font-bold text-slate-900">
                                {{ $log['message'] ?? '-' }}
                            </td>
                            <td class="px-5 py-3.5">
                                <pre class="text-xs font-mono bg-slate-900 text-emerald-300 rounded-lg p-2.5 overflow-x-auto max-w-xl">{{ json_encode($log['context'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
