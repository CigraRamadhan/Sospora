<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\PengaturanSistem;
use App\Models\Sarana;
use App\Models\User;
use App\Services\KetersediaanSlotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BookingController extends Controller
{
    public function __construct(private readonly KetersediaanSlotService $slotService) {}

    public function index(): View
    {
        $bookings = Auth::user()->bookings()
            ->with(['sarana.fotos', 'sarana.kategori', 'lapangan', 'pembayaran'])
            ->whereIn('status', ['menunggu_pembayaran', 'menunggu_konfirmasi', 'disetujui'])
            ->latest()
            ->paginate(10);

        return view('user.booking.index', compact('bookings'));
    }

    public function riwayat(): View
    {
        $bookings = Auth::user()->bookings()
            ->with(['sarana.fotos', 'sarana.kategori', 'lapangan'])
            ->whereIn('status', ['selesai', 'dibatalkan', 'ditolak'])
            ->latest()
            ->paginate(10);

        return view('user.booking.riwayat', compact('bookings'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $request->validate([
            'sarana_id' => ['required', 'exists:sarana,id'],
            'lapangan_id' => ['nullable', 'integer', 'exists:sarana_lapangan,id'],
            'tanggal' => ['required', 'date', 'after_or_equal:today'],
            'slot_mulai' => ['required', 'string'],
        ]);

        $sarana = Sarana::with(['fotos', 'kategori', 'activeLapangans'])->active()->findOrFail($request->sarana_id);
        $tanggal = $request->tanggal;
        $slotMulai = $request->slot_mulai;

        $lapangan = null;
        if ($sarana->usesLapangan()) {
            $lapangan = $sarana->activeLapangans->firstWhere('id', (int) $request->lapangan_id);

            if (! $lapangan) {
                return redirect()->route('sarana.show', $sarana->slug)
                    ->withErrors(['lapangan' => 'Silakan pilih lapangan yang tersedia terlebih dahulu.']);
            }
        }

        $slots = $this->slotService->getSlotsForDate($sarana, $tanggal, $lapangan?->id);
        $selectedSlot = collect($slots)->firstWhere('slot_mulai', $slotMulai);

        if (! $selectedSlot || $selectedSlot['status'] !== 'tersedia') {
            return redirect()->route('sarana.show', $sarana->slug)
                ->withErrors(['slot' => 'Slot yang dipilih tidak tersedia atau waktunya telah lewat. Silakan pilih slot lain.']);
        }

        $pengaturan = PengaturanSistem::first();

        return view('user.booking.create', compact('sarana', 'lapangan', 'tanggal', 'slotMulai', 'selectedSlot', 'pengaturan'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sarana_id' => ['required', 'exists:sarana,id'],
            'lapangan_id' => ['nullable', 'integer', 'exists:sarana_lapangan,id'],
            'tanggal' => ['required', 'date', 'after_or_equal:today'],
            'slot_mulai' => ['required', 'string'],
            'slot_selesai' => ['required', 'string'],
            'jumlah_peserta' => ['required', 'integer', 'min:1', 'max:100'],
            'catatan_user' => ['nullable', 'string', 'max:500'],
            'metode_bayar' => ['required', 'in:transfer,bayar_di_tempat'],
            'bukti_transfer' => ['required_if:metode_bayar,transfer', 'nullable', 'image', 'max:2048'],
        ]);

        $sarana = Sarana::with('activeLapangans')->active()->findOrFail($validated['sarana_id']);
        $lapanganId = isset($validated['lapangan_id']) ? (int) $validated['lapangan_id'] : null;

        try {
            DB::transaction(function () use ($validated, $sarana, $lapanganId, $request) {
                $isAvailable = $this->slotService->lockAndValidateSlot(
                    $sarana->id,
                    $validated['tanggal'],
                    $validated['slot_mulai'],
                    $lapanganId
                );

                if (! $isAvailable) {
                    throw new \Exception('Slot sudah terisi, waktu telah lewat, atau tidak valid.');
                }

                $matchedSlot = $this->slotService->findMatchingSlot($sarana, $validated['slot_mulai']);
                if (! $matchedSlot) {
                    throw new \Exception('Jadwal slot tidak sesuai dengan operasional sarana.');
                }

                $slotActiveKey = $lapanganId
                    ? sprintf('%d_%d_%s_%s', $sarana->id, $lapanganId, $validated['tanggal'], $matchedSlot['slot_mulai'])
                    : sprintf('%d_%s_%s', $sarana->id, $validated['tanggal'], $matchedSlot['slot_mulai']);

                $statusAwal = $validated['metode_bayar'] === 'bayar_di_tempat'
                    ? 'menunggu_konfirmasi'
                    : 'menunggu_pembayaran';

                $booking = Booking::create([
                    'kode_booking' => Booking::generateKodeBooking(),
                    'user_id' => Auth::id(),
                    'sarana_id' => $sarana->id,
                    'lapangan_id' => $lapanganId,
                    'tanggal' => $validated['tanggal'],
                    'slot_mulai' => $matchedSlot['slot_mulai'],
                    'slot_selesai' => $matchedSlot['slot_selesai'],
                    'jumlah_peserta' => $validated['jumlah_peserta'],
                    'catatan_user' => $validated['catatan_user'] ?? null,
                    'metode_bayar' => $validated['metode_bayar'],
                    'status' => $statusAwal,
                    'slot_active_key' => $slotActiveKey,
                ]);

                // Handle payment record
                $buktiPath = null;
                if ($request->hasFile('bukti_transfer')) {
                    $buktiPath = $request->file('bukti_transfer')->store('bukti-transfer', 'public');
                }

                $totalHarga = $sarana->harga_per_slot * (int) $validated['jumlah_peserta'];

                Pembayaran::create([
                    'booking_id' => $booking->id,
                    'metode' => $validated['metode_bayar'] === 'transfer' ? 'transfer' : 'tunai',
                    'bukti_transfer' => $buktiPath,
                    'jumlah' => $totalHarga,
                    'status_verifikasi' => 'menunggu',
                ]);

                // Notify admins (via database notification for in-app)
                $this->notifikasiAdmins($booking, $sarana);
            });
        } catch (\Exception $e) {
            return back()->withErrors(['slot' => $e->getMessage()])->withInput();
        }

        return redirect()->route('user.booking.index')
            ->with('success', 'Booking berhasil dibuat! Silakan cek status booking Anda.');
    }

    public function show(string $kodeBooking): View
    {
        $booking = Booking::with(['sarana.fotos', 'sarana.kategori', 'lapangan', 'pembayaran', 'verifikator'])
            ->where('kode_booking', $kodeBooking)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $pengaturan = PengaturanSistem::first();

        return view('user.booking.show', compact('booking', 'pengaturan'));
    }

    public function cancel(Booking $booking): RedirectResponse
    {
        abort_if($booking->user_id !== Auth::id(), 403);
        abort_if(! $booking->canBeCancelledByUser(), 403, 'Booking ini tidak dapat dibatalkan.');

        DB::transaction(function () use ($booking) {
            $booking->update([
                'status' => 'dibatalkan',
                'slot_active_key' => null,
            ]);

            $saranaNama = $booking->sarana?->nama_sarana ?? 'Sarana';

            Notifikasi::create([
                'user_id' => $booking->user_id,
                'booking_id' => $booking->id,
                'tipe' => 'status_berubah',
                'pesan' => "Booking {$booking->kode_booking} untuk {$saranaNama} telah dibatalkan.",
            ]);
        });

        return back()->with('success', 'Booking berhasil dibatalkan.');
    }

    public function uploadBukti(Request $request, Booking $booking): RedirectResponse
    {
        abort_if($booking->user_id !== Auth::id(), 403);
        abort_if($booking->status !== 'menunggu_pembayaran', 403, 'Status booking tidak sesuai.');

        $request->validate([
            'bukti_transfer' => ['required', 'image', 'max:2048'],
        ]);

        $path = $request->file('bukti_transfer')->store('bukti-transfer', 'public');

        DB::transaction(function () use ($booking, $path) {
            $pembayaran = $booking->pembayaran;
            if ($pembayaran) {
                if ($pembayaran->bukti_transfer) {
                    Storage::disk('public')->delete($pembayaran->bukti_transfer);
                }
                $pembayaran->update([
                    'bukti_transfer' => $path,
                    'status_verifikasi' => 'menunggu',
                ]);
            } else {
                Pembayaran::create([
                    'booking_id' => $booking->id,
                    'metode' => 'transfer',
                    'bukti_transfer' => $path,
                    'jumlah' => $booking->total_harga,
                    'status_verifikasi' => 'menunggu',
                ]);
            }

            $booking->update(['status' => 'menunggu_konfirmasi']);
        });

        return back()->with('success', 'Bukti transfer berhasil diunggah. Menunggu konfirmasi admin.');
    }

    public function buktiTransfer(Booking $booking): BinaryFileResponse
    {
        abort_if($booking->user_id !== Auth::id(), 403);

        $pembayaran = $booking->pembayaran;
        abort_if(! $pembayaran || ! $pembayaran->bukti_transfer, 404, 'Bukti transfer tidak ditemukan.');

        $path = $pembayaran->bukti_transfer;
        abort_if(! Storage::disk('public')->exists($path), 404, 'File bukti transfer tidak ditemukan.');

        return response()->file(Storage::disk('public')->path($path));
    }

    private function notifikasiAdmins(Booking $booking, Sarana $sarana): void
    {
        $admins = User::whereIn('role', ['admin', 'superadmin'])
            ->where('status', 'aktif')
            ->get();

        $lapanganLabel = $booking->lapangan ? " ({$booking->lapangan->nama_lapangan})" : '';
        $pemesanNama = $booking->user?->nama ?? 'Warga';

        foreach ($admins as $admin) {
            Notifikasi::create([
                'user_id' => $admin->id,
                'booking_id' => $booking->id,
                'tipe' => 'booking_baru',
                'pesan' => "Booking baru masuk: {$booking->kode_booking} untuk {$sarana->nama_sarana}{$lapanganLabel} oleh {$pemesanNama}.",
            ]);
        }
    }
}
