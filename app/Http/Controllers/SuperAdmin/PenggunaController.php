<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PenggunaController extends Controller
{
    public function index(Request $request): View
    {
        $pengguna = User::where('role', 'user')
            ->withCount('bookings')
            ->when($request->filled('cari'), fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('nama', 'like', "%{$request->cari}%")
                    ->orWhere('email', 'like', "%{$request->cari}%")
                    ->orWhere('no_hp', 'like', "%{$request->cari}%");
            }))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('superadmin.pengguna.index', compact('pengguna'));
    }

    public function show(User $user): View
    {
        abort_if($user->role !== 'user', 404);

        $user->loadCount('bookings');

        $bookings = $user->bookings()
            ->with(['sarana', 'lapangan'])
            ->latest()
            ->paginate(10);

        return view('superadmin.pengguna.show', compact('user', 'bookings'));
    }

    public function toggleStatus(User $user): RedirectResponse
    {
        abort_if($user->role !== 'user', 404);

        $newStatus = $user->status === 'aktif' ? 'nonaktif' : 'aktif';
        $user->update(['status' => $newStatus]);

        $label = $newStatus === 'aktif' ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun pengguna {$user->nama} berhasil {$label}.");
    }
}
