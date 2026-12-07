<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Sarana;
use Carbon\Carbon;

class KetersediaanSlotService
{
    /**
     * Generate all time slots for a given facility (and optional court/lapangan) on a specific date,
     * including availability status (tersedia, terisi, tidak_tersedia).
     *
     * @return array<int, array{
     *     slot_mulai: string,
     *     slot_selesai: string,
     *     label: string,
     *     status: 'tersedia'|'terisi'|'tidak_tersedia',
     *     keterangan: string
     * }>
     */
    public function getSlotsForDate(Sarana $sarana, string $tanggal, ?int $lapanganId = null): array
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($timezone);
        $selectedDate = Carbon::parse($tanggal, $timezone)->startOfDay();
        $today = $now->copy()->startOfDay();
        $isToday = $selectedDate->equalTo($today);
        $isPast = $selectedDate->lt($today);
        $nowTime = $now->format('H:i');

        if ($sarana->status !== 'aktif' || $isPast) {
            return [];
        }

        $usesLapangan = $sarana->usesLapangan();
        if ($usesLapangan) {
            if ($lapanganId === null) {
                $lapanganId = $sarana->activeLapangans()->value('id');
            }

            if (! $lapanganId || ! $sarana->activeLapangans()->where('id', $lapanganId)->exists()) {
                return [];
            }
        }

        $dateString = $selectedDate->format('Y-m-d');

        // Fetch all active bookings on this date for the facility (and court if applicable)
        $bookedSlots = Booking::where('sarana_id', $sarana->id)
            ->whereDate('tanggal', $dateString)
            ->when($usesLapangan, fn ($query) => $query->where('lapangan_id', $lapanganId))
            ->whereNotIn('status', ['dibatalkan', 'ditolak'])
            ->get(['slot_mulai', 'slot_selesai'])
            ->mapWithKeys(function ($booking) {
                $start = substr($booking->slot_mulai, 0, 5);

                return [$start => true];
            })
            ->all();

        $slots = [];
        foreach ($this->generateScheduleWindows($sarana) as $window) {
            $slotStart = $window['slot_mulai'];
            $slotEnd = $window['slot_selesai'];

            $status = 'tersedia';
            $keterangan = 'Slot tersedia untuk dibooking';

            if (isset($bookedSlots[$slotStart])) {
                $status = 'terisi';
                $keterangan = 'Slot sudah dipesan';
            } elseif ($isToday && $slotStart <= $nowTime) {
                $status = 'tidak_tersedia';
                $keterangan = 'Waktu telah lewat';
            }

            $slots[] = [
                'slot_mulai' => $slotStart,
                'slot_selesai' => $slotEnd,
                'label' => sprintf('%s - %s WIB', $slotStart, $slotEnd),
                'status' => $status,
                'keterangan' => $keterangan,
            ];
        }

        return $slots;
    }

    /**
     * Find a valid schedule window matching the requested start time.
     *
     * @return array{slot_mulai: string, slot_selesai: string}|null
     */
    public function findMatchingSlot(Sarana $sarana, string $slotMulai): ?array
    {
        $normalizedStart = substr($slotMulai, 0, 5);

        foreach ($this->generateScheduleWindows($sarana) as $window) {
            if ($window['slot_mulai'] === $normalizedStart) {
                return $window;
            }
        }

        return null;
    }

    /**
     * Atomically check if slot is available with row lock within a DB transaction (BOK-05).
     * Returns true if available, false if already taken or invalid.
     */
    public function lockAndValidateSlot(int $saranaId, string $tanggal, string $slotMulai, ?int $lapanganId = null): bool
    {
        $sarana = Sarana::find($saranaId);
        if (! $sarana || $sarana->status !== 'aktif') {
            return false;
        }

        $usesLapangan = $sarana->usesLapangan();
        if ($usesLapangan) {
            if (! $lapanganId || ! $sarana->activeLapangans()->where('id', $lapanganId)->exists()) {
                return false;
            }
        } elseif ($lapanganId !== null) {
            return false;
        }

        if (! $this->findMatchingSlot($sarana, $slotMulai)) {
            return false;
        }

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($timezone);
        $selectedDate = Carbon::parse($tanggal, $timezone)->startOfDay();
        $today = $now->copy()->startOfDay();

        if ($selectedDate->lt($today)) {
            return false;
        }

        $normalizedStart = substr($slotMulai, 0, 5);
        if ($selectedDate->equalTo($today) && $normalizedStart <= $now->format('H:i')) {
            return false;
        }

        $dateString = $selectedDate->format('Y-m-d');
        $formattedSlotMulai = strlen($slotMulai) === 5 ? $slotMulai.':00' : $slotMulai;

        // Atomic check with row locking
        $existingBooking = Booking::where('sarana_id', $saranaId)
            ->whereDate('tanggal', $dateString)
            ->when($usesLapangan, fn ($query) => $query->where('lapangan_id', $lapanganId))
            ->where(function ($query) use ($slotMulai, $formattedSlotMulai, $normalizedStart) {
                $query->where('slot_mulai', $slotMulai)
                    ->orWhere('slot_mulai', $formattedSlotMulai)
                    ->orWhereRaw('substr(slot_mulai, 1, 5) = ?', [$normalizedStart]);
            })
            ->whereNotIn('status', ['dibatalkan', 'ditolak'])
            ->lockForUpdate()
            ->first();

        return $existingBooking === null;
    }

    /**
     * @return array<int, array{slot_mulai: string, slot_selesai: string}>
     */
    private function generateScheduleWindows(Sarana $sarana): array
    {
        $windows = [];
        $startTime = Carbon::createFromTimeString($sarana->jam_buka);
        $endTime = Carbon::createFromTimeString($sarana->jam_tutup);
        $intervalMinutes = max(15, (int) $sarana->interval_slot_menit);

        $cursor = $startTime->copy();

        while ($cursor->copy()->addMinutes($intervalMinutes)->lte($endTime)) {
            $slotStart = $cursor->format('H:i');
            $slotEnd = $cursor->copy()->addMinutes($intervalMinutes)->format('H:i');

            $windows[] = [
                'slot_mulai' => $slotStart,
                'slot_selesai' => $slotEnd,
            ];

            $cursor->addMinutes($intervalMinutes);
        }

        return $windows;
    }
}
