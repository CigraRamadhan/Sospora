<x:layouts.admin>
    <x-slot:title>Detail Pengguna — {{ $user->nama }}</x-slot:title>

    <div class="p-6 lg:p-8 max-w-4xl">
        <a href="{{ route('superadmin.pengguna.index') }}" class="inline-flex items-center gap-2 text-sm text-slate-500 hover:text-primary-600 mb-6 transition">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" /></svg>
            Kembali ke Daftar Pengguna
        </a>

        {{-- Info Pengguna --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 mb-6">
            <div class="flex items-start justify-between">
                <div class="flex items-center gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-sky-600 text-white font-bold flex items-center justify-center text-xl flex-shrink-0">
                        {{ strtoupper(substr($user->nama, 0, 1)) }}
                    </div>
                    <div>
                        <h1 class="font-heading font-extrabold text-2xl text-slate-900">{{ $user->nama }}</h1>
                        <p class="text-sm text-slate-500 mt-0.5">{{ $user->email }}</p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-lg text-xs font-semibold {{ $user->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-600' }}">
                    {{ ucfirst($user->status) }}
                </span>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6 pt-6 border-t border-slate-100">
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wider font-semibold mb-1">No. HP</p>
                    <p class="text-sm font-medium text-slate-800">{{ $user->no_hp ?: '-' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wider font-semibold mb-1">Total Booking</p>
                    <p class="text-sm font-medium text-slate-800">{{ $user->bookings_count }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wider font-semibold mb-1">Terdaftar</p>
                    <p class="text-sm font-medium text-slate-800">{{ $user->created_at->format('d M Y, H:i') }}</p>
                </div>
                <div>
                    <form action="{{ route('superadmin.pengguna.toggle-status', $user) }}" method="POST">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl text-sm font-semibold border transition {{ $user->status === 'aktif' ? 'border-amber-200 text-amber-700 hover:bg-amber-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">
                            {{ $user->status === 'aktif' ? 'Nonaktifkan Akun' : 'Aktifkan Akun' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Riwayat Booking --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="font-heading font-bold text-lg text-slate-900">Riwayat Booking</h2>
            </div>

            @if($bookings->isEmpty())
            <div class="py-12">
                <x-empty-state icon="calendar" title="Belum Ada Booking" message="Pengguna ini belum pernah melakukan booking." />
            </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="text-left px-5 py-3 font-semibold text-xs text-slate-500 uppercase tracking-wider">Kode</th>
                            <th class="text-left px-5 py-3 font-semibold text-xs text-slate-500 uppercase tracking-wider">Sarana</th>
                            <th class="text-left px-5 py-3 font-semibold text-xs text-slate-500 uppercase tracking-wider hidden md:table-cell">Tanggal</th>
                            <th class="text-left px-5 py-3 font-semibold text-xs text-slate-500 uppercase tracking-wider hidden md:table-cell">Waktu</th>
                            <th class="text-left px-5 py-3 font-semibold text-xs text-slate-500 uppercase tracking-wider">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach($bookings as $booking)
                        <tr class="hover:bg-slate-50/50 transition">
                            <td class="px-5 py-4">
                                <span class="font-mono text-xs font-semibold text-primary-600">{{ $booking->kode_booking }}</span>
                            </td>
                            <td class="px-5 py-4">
                                <p class="font-medium text-slate-800">{{ $booking->sarana?->nama_sarana ?? 'Sarana Tidak Tersedia' }}</p>
                                @if($booking->lapangan)
                                    <p class="text-xs text-slate-500">{{ $booking->lapangan->nama_lapangan }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-4 hidden md:table-cell text-xs text-slate-600">
                                {{ \Carbon\Carbon::parse($booking->tanggal)->format('d M Y') }}
                            </td>
                            <td class="px-5 py-4 hidden md:table-cell text-xs text-slate-600">
                                {{ $booking->slot_mulai }} — {{ $booking->slot_selesai }}
                            </td>
                            <td class="px-5 py-4">
                                @php
                                    $statusColors = [
                                        'menunggu_konfirmasi' => 'bg-amber-100 text-amber-700',
                                        'disetujui' => 'bg-blue-100 text-blue-700',
                                        'menunggu_pembayaran' => 'bg-yellow-100 text-yellow-700',
                                        'dibayar' => 'bg-indigo-100 text-indigo-700',
                                        'selesai' => 'bg-emerald-100 text-emerald-700',
                                        'ditolak' => 'bg-red-100 text-red-600',
                                        'dibatalkan' => 'bg-slate-100 text-slate-500',
                                    ];
                                @endphp
                                <span class="px-2 py-1 rounded-lg text-xs font-semibold {{ $statusColors[$booking->status] ?? 'bg-slate-100 text-slate-500' }}">
                                    {{ str_replace('_', ' ', ucfirst($booking->status)) }}
                                </span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-4 border-t border-slate-100">
                {{ $bookings->links() }}
            </div>
            @endif
        </div>
    </div>
</x:layouts.admin>
