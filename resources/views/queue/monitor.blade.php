@extends('layouts.guest')

@section('title', 'Live Monitor Antrean Klinik')

@section('content')
<!-- Top Bar -->
<header class="bg-slate-900 text-white border-b border-slate-800 sticky top-0 z-40">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <a href="{{ url('/') }}" class="flex items-center gap-2 hover:opacity-90 transition">
                <span class="p-2 bg-blue-600 rounded-lg text-white">
                    <i class="ti ti-stethoscope text-xl"></i>
                </span>
                <div>
                    <span class="text-lg font-bold tracking-tight">SiKlinik</span>
                    <span class="hidden sm:inline text-xs text-slate-400 ml-2">Live Queue Display</span>
                </div>
            </a>
        </div>

        <div class="flex items-center gap-3">
            <span id="live-status-badge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                LIVE &middot; Auto-refresh 5 dtk
            </span>
            <span class="text-xs text-slate-400 hidden md:inline">
                Update: <strong id="queue-updated-at" class="text-white font-mono">{{ $snapshot['updated_at'] }}</strong>
            </span>
            @auth
                <a href="{{ auth()->user()->role === 'admin' ? route('admin.bookings.index') : route('patient.dashboard') }}"
                   class="px-3.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-xs font-bold text-white transition">
                    Kembali ke Portal
                </a>
            @else
                <a href="{{ route('login') }}"
                   class="px-3.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-xs font-bold text-white transition">
                    Masuk Portal
                </a>
            @endauth
        </div>
    </div>
</header>

<div id="queue-monitor-root"
     data-endpoint="{{ route('queue.monitor.data', ['date' => $snapshot['date']], false) }}"
     class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Date & Summary Stats -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                Monitor Antrean Klinik Real-Time
            </h1>
            <p class="text-sm text-slate-500 mt-1">
                Tanggal Layanan: <span id="queue-date-label" class="font-semibold text-slate-700">{{ $snapshot['date_formatted'] }}</span> (WIB)
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form action="{{ route('queue.monitor') }}" method="GET" class="flex items-center gap-2">
                <input type="date" name="date" value="{{ $snapshot['date'] }}"
                       class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-sm text-slate-700 focus:border-blue-500 focus:outline-none">
                <button type="submit" class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold rounded-xl shadow-sm transition">
                    Pilih Tanggal
                </button>
            </form>
            <button type="button" id="manual-refresh-btn"
                    class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold rounded-xl shadow-sm transition">
                <i class="ti ti-refresh"></i>
                Segarkan
            </button>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Antrean</p>
            <p id="stat-total" class="text-3xl font-extrabold text-slate-900 mt-1">{{ $snapshot['summary']['total'] }}</p>
        </div>
        <div class="bg-white border border-blue-200 rounded-2xl p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-blue-500">Sedang Dilayani</p>
            <p id="stat-in-service" class="text-3xl font-extrabold text-blue-700 mt-1">{{ $snapshot['summary']['in_service'] }}</p>
        </div>
        <div class="bg-white border border-amber-200 rounded-2xl p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-500">Menunggu Giliran</p>
            <p id="stat-waiting" class="text-3xl font-extrabold text-amber-600 mt-1">{{ $snapshot['summary']['waiting'] }}</p>
        </div>
        <div class="bg-white border border-emerald-200 rounded-2xl p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-500">Selesai Periksa</p>
            <p id="stat-completed" class="text-3xl font-extrabold text-emerald-600 mt-1">{{ $snapshot['summary']['completed'] }}</p>
        </div>
    </div>

    <!-- Main Split Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Now Calling Spotlight -->
        <div class="lg:col-span-5 flex flex-col gap-6">
            <div class="bg-gradient-to-br from-blue-700 via-blue-800 to-slate-900 text-white rounded-3xl p-8 shadow-xl relative overflow-hidden">
                <div class="flex items-center justify-between mb-6">
                    <span class="px-3 py-1 rounded-full bg-white/15 text-xs font-bold uppercase tracking-widest">
                        Sedang Dipanggil
                    </span>
                    <i class="ti ti-volume text-2xl text-blue-200"></i>
                </div>

                <div id="now-calling-box" class="text-center py-6">
                    @if($snapshot['current_calling'])
                        <div class="text-6xl sm:text-7xl font-black tracking-wider font-mono text-white">
                            {{ $snapshot['current_calling']['queue_number'] }}
                        </div>
                        <div class="mt-4 text-lg font-bold text-blue-100">
                            {{ $snapshot['current_calling']['patient_masked'] }}
                        </div>
                        <div class="mt-2 inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white/10 text-sm text-white font-semibold">
                            <i class="ti ti-stethoscope"></i>
                            {{ $snapshot['current_calling']['doctor_name'] }}
                        </div>
                        <div class="mt-2 text-xs text-blue-200">
                            {{ $snapshot['current_calling']['specialization'] }} &middot; Jam {{ $snapshot['current_calling']['booking_time'] }} WIB
                        </div>
                    @else
                        <div class="text-4xl font-extrabold font-mono text-blue-200/80">---</div>
                        <p class="mt-3 text-sm text-blue-100/80">Belum ada pasien yang sedang dipanggil saat ini.</p>
                    @endif
                </div>
            </div>

            <!-- Active Service List -->
            <div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
                <h2 class="text-base font-bold text-slate-900 mb-4 flex items-center gap-2">
                    <span class="h-2.5 w-2.5 rounded-full bg-blue-600"></span>
                    Pasien Dalam Pemeriksaan / Dipanggil
                </h2>
                <div id="active-calls-list" class="flex flex-col gap-3">
                    @forelse($snapshot['active_calls'] as $item)
                        <div class="flex items-center justify-between p-3.5 rounded-xl bg-blue-50 border border-blue-100">
                            <div class="flex items-center gap-3">
                                <span class="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-mono font-bold text-sm">
                                    {{ $item['queue_number'] }}
                                </span>
                                <div>
                                    <div class="font-bold text-slate-900 text-sm">{{ $item['patient_masked'] }}</div>
                                    <div class="text-xs text-slate-500">{{ $item['doctor_name'] }}</div>
                                </div>
                            </div>
                            <span class="text-xs font-semibold text-blue-700 font-mono">
                                {{ $item['booking_time'] }} WIB
                            </span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400 text-center py-4">Belum ada antrean aktif.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Waiting Queue Table -->
        <div class="lg:col-span-7 bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden flex flex-col">
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Daftar Antrean Menunggu</h2>
                    <p class="text-xs text-slate-500">Nama pasien disamarkan secara otomatis untuk menjaga privasi.</p>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">
                    Urutan FIFO
                </span>
            </div>

            <div class="overflow-x-auto flex-1">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                        <tr>
                            <th class="px-6 py-3">No. Antrean</th>
                            <th class="px-6 py-3">Pasien</th>
                            <th class="px-6 py-3">Dokter &amp; Poli</th>
                            <th class="px-6 py-3">Jam</th>
                            <th class="px-6 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody id="waiting-list-body" class="divide-y divide-slate-100">
                        @forelse($snapshot['waiting_list'] as $item)
                            <tr class="hover:bg-slate-50">
                                <td class="px-6 py-4 font-mono font-bold text-blue-700">{{ $item['queue_number'] }}</td>
                                <td class="px-6 py-4 font-semibold text-slate-900">{{ $item['patient_masked'] }}</td>
                                <td class="px-6 py-4">
                                    <div class="font-semibold text-slate-800">{{ $item['doctor_name'] }}</div>
                                    <div class="text-xs text-slate-400">{{ $item['specialization'] }}</div>
                                </td>
                                <td class="px-6 py-4 font-mono text-xs text-slate-600">{{ $item['booking_time'] }} WIB</td>
                                <td class="px-6 py-4">
                                    <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">Menunggu</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-slate-400 text-sm">
                                    Tidak ada pasien dalam daftar tunggu hari ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/queue-monitor.js') }}"></script>
@endpush
