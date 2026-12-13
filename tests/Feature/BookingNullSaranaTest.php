<?php

use App\Models\Booking;
use App\Models\KategoriSarana;
use App\Models\Sarana;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

beforeEach(function () {
    $this->user = User::create([
        'nama' => 'Warga Test',
        'email' => 'warga-test@example.com',
        'no_hp' => '081234567890',
        'password' => bcrypt('password'),
        'role' => 'user',
        'status' => 'aktif',
    ]);

    $this->admin = User::create([
        'nama' => 'Admin Test',
        'email' => 'admin-test@example.com',
        'no_hp' => '081234567891',
        'password' => bcrypt('password'),
        'role' => 'admin',
        'status' => 'aktif',
    ]);

    $this->superadmin = User::create([
        'nama' => 'SuperAdmin Test',
        'email' => 'superadmin-test@example.com',
        'no_hp' => '081234567892',
        'password' => bcrypt('password'),
        'role' => 'superadmin',
        'status' => 'aktif',
    ]);
});

test('booking pages render cleanly when sarana and booking data are empty', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.booking.index'))
        ->assertOk()
        ->assertSee('Tidak Ada Booking');

    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk();

    $this->actingAs($this->user)
        ->get(route('user.booking.index'))
        ->assertOk()
        ->assertSee('Belum Ada Booking Aktif');

    $this->actingAs($this->user)
        ->get(route('user.booking.riwayat'))
        ->assertOk()
        ->assertSee('Belum Ada Riwayat');

    $this->actingAs($this->user)
        ->get(route('user.dashboard'))
        ->assertOk();

    $this->actingAs($this->superadmin)
        ->get(route('superadmin.dashboard'))
        ->assertOk();

    $this->actingAs($this->superadmin)
        ->get(route('superadmin.laporan.index'))
        ->assertOk();
});

test('booking pages and actions work when related sarana is soft deleted', function () {
    $kategori = KategoriSarana::create([
        'nama_kategori' => 'Futsal',
        'slug' => 'futsal',
        'icon' => '⚽',
    ]);

    $sarana = Sarana::create([
        'kategori_id' => $kategori->id,
        'nama_sarana' => 'GOR Dihapus',
        'slug' => 'gor-dihapus',
        'deskripsi' => 'Deskripsi',
        'lokasi' => 'Bandung',
        'harga_per_slot' => 100000,
        'jam_buka' => '08:00:00',
        'jam_tutup' => '20:00:00',
        'interval_slot_menit' => 60,
        'status' => 'aktif',
    ]);

    $booking = Booking::create([
        'kode_booking' => 'SOSPORA-TEST-SOFTDEL',
        'user_id' => $this->user->id,
        'sarana_id' => $sarana->id,
        'tanggal' => now()->format('Y-m-d'),
        'slot_mulai' => '09:00:00',
        'slot_selesai' => '10:00:00',
        'jumlah_peserta' => 1,
        'metode_bayar' => 'bayar_di_tempat',
        'status' => 'menunggu_konfirmasi',
        'slot_active_key' => $sarana->id.'_'.now()->format('Y-m-d').'_09:00',
    ]);

    $sarana->delete();

    $this->actingAs($this->admin)
        ->get(route('admin.booking.index'))
        ->assertOk()
        ->assertSee('GOR Dihapus')
        ->assertSee('(Dihapus)');

    $this->actingAs($this->admin)
        ->get(route('admin.booking.show', $booking))
        ->assertOk()
        ->assertSee('GOR Dihapus')
        ->assertSee('(Dihapus)');

    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('GOR Dihapus');

    $this->actingAs($this->user)
        ->get(route('user.booking.index'))
        ->assertOk()
        ->assertSee('GOR Dihapus');

    $this->actingAs($this->user)
        ->get(route('user.booking.show', $booking->kode_booking))
        ->assertOk()
        ->assertSee('GOR Dihapus');

    $this->actingAs($this->user)
        ->get(route('user.dashboard'))
        ->assertOk()
        ->assertSee('GOR Dihapus');

    $this->actingAs($this->superadmin)
        ->get(route('superadmin.dashboard'))
        ->assertOk()
        ->assertSee('GOR Dihapus');

    $this->actingAs($this->superadmin)
        ->get(route('superadmin.laporan.index'))
        ->assertOk()
        ->assertSee('GOR Dihapus');

    $this->actingAs($this->superadmin)
        ->get(route('superadmin.pengguna.show', $this->user))
        ->assertOk()
        ->assertSee('GOR Dihapus');

    $this->actingAs($this->admin)
        ->post(route('admin.booking.setujui', $booking))
        ->assertRedirect();

    expect($booking->fresh()->status)->toBe('disetujui');

    $this->actingAs($this->admin)
        ->post(route('admin.booking.selesai', $booking))
        ->assertRedirect();

    $this->actingAs($this->user)
        ->get(route('user.booking.riwayat'))
        ->assertOk()
        ->assertSee('GOR Dihapus');
});

test('booking views render cleanly even when sarana and user relations are null', function () {
    View::share('errors', new ViewErrorBag);

    $booking = new Booking([
        'kode_booking' => 'SOSPORA-TEST-NULL',
        'user_id' => $this->user->id,
        'sarana_id' => 99999,
        'tanggal' => now()->format('Y-m-d'),
        'slot_mulai' => '10:00:00',
        'slot_selesai' => '11:00:00',
        'jumlah_peserta' => 1,
        'metode_bayar' => 'transfer',
        'status' => 'menunggu_pembayaran',
    ]);
    $booking->id = 99999;
    $booking->created_at = now();
    $booking->setRelation('sarana', null);
    $booking->setRelation('lapangan', null);
    $booking->setRelation('user', null);
    $booking->setRelation('pembayaran', null);
    $booking->setRelation('verifikator', null);

    $paginator = new LengthAwarePaginator([$booking], 1, 15, 1, ['path' => '/']);

    $this->actingAs($this->admin);

    $this->view('admin.booking.index', [
        'bookings' => $paginator,
        'saranas' => collect(),
    ])->assertSee('Sarana Tidak Tersedia')->assertSee('Pengguna Dihapus');

    $this->view('admin.booking.show', [
        'booking' => $booking,
    ])->assertSee('Sarana Tidak Tersedia')->assertSee('Pengguna Dihapus');

    $this->view('admin.dashboard', [
        'stats' => [
            'menunggu_verifikasi' => 0,
            'disetujui_hari_ini' => 0,
            'total_sarana_aktif' => 0,
            'booking_hari_ini' => 0,
        ],
        'bookingMenunggu' => collect([$booking]),
    ])->assertSee('Sarana Tidak Tersedia')->assertSee('Pengguna Dihapus');

    $this->actingAs($this->superadmin);

    $this->view('superadmin.dashboard', [
        'stats' => [
            'total_sarana' => 0,
            'sarana_aktif' => 0,
            'total_admin' => 1,
            'total_user' => 1,
            'total_booking' => 1,
            'booking_bulan_ini' => 1,
            'booking_menunggu' => 0,
            'pendapatan_bulan_ini' => 0,
        ],
        'bookingTerbaru' => collect([$booking]),
    ])->assertSee('Sarana Tidak Tersedia')->assertSee('Pengguna Dihapus');

    $this->view('superadmin.laporan.index', [
        'bookings' => collect([$booking]),
        'statsByStatus' => collect(['menunggu_pembayaran' => 1]),
        'statsBySarana' => collect(),
        'totalPendapatan' => 0,
        'bulan' => now()->month,
        'tahun' => now()->year,
        'availableYears' => collect([now()->year]),
    ])->assertSee('Sarana Tidak Tersedia')->assertSee('Pengguna Dihapus');

    $this->actingAs($this->user);

    $this->view('user.booking.index', [
        'bookings' => $paginator,
    ])->assertSee('Sarana Tidak Tersedia');

    $this->view('user.booking.riwayat', [
        'bookings' => $paginator,
    ])->assertSee('Sarana Tidak Tersedia');

    $this->view('user.booking.show', [
        'booking' => $booking,
        'pengaturan' => null,
    ])->assertSee('Sarana Tidak Tersedia');

    $this->view('user.dashboard', [
        'stats' => [
            'aktif' => 1,
            'total' => 1,
            'selesai' => 0,
            'notifikasi_belum_dibaca' => 0,
        ],
        'bookingTerbaru' => collect([$booking]),
    ])->assertSee('Sarana Tidak Tersedia');
});
