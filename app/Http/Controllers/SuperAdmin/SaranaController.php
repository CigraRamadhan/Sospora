<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\KategoriSarana;
use App\Models\Sarana;
use App\Models\SaranaFoto;
use App\Models\SaranaLapangan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SaranaController extends Controller
{
    public function index(Request $request): View
    {
        $query = Sarana::with(['kategori'])->withCount('lapangans')->withTrashed()->latest();

        if ($request->filled('kategori')) {
            $query->where('kategori_id', $request->kategori);
        }

        if ($request->filled('status')) {
            if ($request->status === 'dihapus') {
                $query->onlyTrashed();
            } else {
                $query->withoutTrashed()->where('status', $request->status);
            }
        }

        $sarana = $query->paginate(15)->withQueryString();
        $kategoris = KategoriSarana::orderBy('nama_kategori')->get();

        return view('superadmin.sarana.index', compact('sarana', 'kategoris'));
    }

    public function create(): View
    {
        $kategoris = KategoriSarana::orderBy('nama_kategori')->get();
        $multiLapanganKategoriIds = $kategoris
            ->filter(fn (KategoriSarana $kategori) => $kategori->requiresMultipleLapangan())
            ->pluck('id')
            ->values();

        return view('superadmin.sarana.create', compact('kategoris', 'multiLapanganKategoriIds'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateSarana($request);

        DB::transaction(function () use ($validated, $request) {
            $sarana = Sarana::create([
                'kategori_id' => $validated['kategori_id'],
                'nama_sarana' => $validated['nama_sarana'],
                'slug' => Str::slug($validated['nama_sarana']),
                'deskripsi' => $validated['deskripsi'],
                'lokasi' => $validated['lokasi'],
                'harga_per_slot' => $validated['harga_per_slot'],
                'jam_buka' => $validated['jam_buka'],
                'jam_tutup' => $validated['jam_tutup'],
                'interval_slot_menit' => $validated['interval_slot_menit'],
                'status' => $validated['status'],
            ]);

            $this->syncLapangans($sarana, $validated['lapangans'] ?? []);
            $this->handleFotoUpload($request, $sarana);
        });

        return redirect()->route('superadmin.sarana.index')->with('success', 'Sarana berhasil ditambahkan.');
    }

    public function edit(Sarana $sarana): View
    {
        $kategoris = KategoriSarana::orderBy('nama_kategori')->get();
        $multiLapanganKategoriIds = $kategoris
            ->filter(fn (KategoriSarana $kategori) => $kategori->requiresMultipleLapangan())
            ->pluck('id')
            ->values();
        $sarana->load(['fotos', 'lapangans']);

        return view('superadmin.sarana.edit', compact('sarana', 'kategoris', 'multiLapanganKategoriIds'));
    }

    public function update(Request $request, Sarana $sarana): RedirectResponse
    {
        $validated = $this->validateSarana($request, $sarana);

        DB::transaction(function () use ($validated, $request, $sarana) {
            $slug = $sarana->nama_sarana !== $validated['nama_sarana']
                ? Str::slug($validated['nama_sarana'])
                : $sarana->slug;

            $sarana->update([
                'kategori_id' => $validated['kategori_id'],
                'nama_sarana' => $validated['nama_sarana'],
                'slug' => $slug,
                'deskripsi' => $validated['deskripsi'],
                'lokasi' => $validated['lokasi'],
                'harga_per_slot' => $validated['harga_per_slot'],
                'jam_buka' => $validated['jam_buka'],
                'jam_tutup' => $validated['jam_tutup'],
                'interval_slot_menit' => $validated['interval_slot_menit'],
                'status' => $validated['status'],
            ]);

            $this->syncLapangans($sarana, $validated['lapangans'] ?? []);
            $this->handleFotoUpload($request, $sarana);
        });

        return redirect()->route('superadmin.sarana.index')->with('success', 'Sarana berhasil diperbarui.');
    }

    public function toggleStatus(Sarana $sarana): RedirectResponse
    {
        $newStatus = $sarana->status === 'aktif' ? 'nonaktif' : 'aktif';
        $sarana->update(['status' => $newStatus]);

        $label = $newStatus === 'aktif' ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Sarana {$sarana->nama_sarana} berhasil {$label}.");
    }

    public function destroy(Sarana $sarana): RedirectResponse
    {
        // Check if sarana has active bookings
        $hasActiveBookings = $sarana->bookings()
            ->whereNotIn('status', ['selesai', 'dibatalkan', 'ditolak'])
            ->exists();

        if ($hasActiveBookings) {
            return back()->withErrors(['error' => 'Sarana ini memiliki booking aktif dan tidak dapat dihapus. Nonaktifkan terlebih dahulu.']);
        }

        $sarana->delete(); // Soft delete

        return redirect()->route('superadmin.sarana.index')->with('success', 'Sarana berhasil dihapus.');
    }

    public function deleteFoto(Sarana $sarana, SaranaFoto $foto): RedirectResponse
    {
        abort_if($foto->sarana_id !== $sarana->id, 404);

        Storage::disk('public')->delete($foto->path_file);
        $foto->delete();

        return back()->with('success', 'Foto berhasil dihapus.');
    }

    private function validateSarana(Request $request, ?Sarana $sarana = null): array
    {
        $kategori = KategoriSarana::find($request->input('kategori_id'));
        $requiresMultipleLapangan = $kategori?->requiresMultipleLapangan() ?? false;

        // Filter out completely blank lapangan rows if submitted from optional categories
        $rawLapangans = collect($request->input('lapangans', []))
            ->filter(fn ($row) => is_array($row) && trim((string) ($row['nama_lapangan'] ?? '')) !== '')
            ->values()
            ->all();

        $request->merge(['lapangans' => $rawLapangans]);

        $validated = $request->validate([
            'kategori_id' => ['required', 'exists:kategori_sarana,id'],
            'nama_sarana' => ['required', 'string', 'max:150'],
            'deskripsi' => ['required', 'string'],
            'lokasi' => ['required', 'string', 'max:255'],
            'harga_per_slot' => ['required', 'numeric', 'min:0'],
            'jam_buka' => ['required', 'date_format:H:i'],
            'jam_tutup' => ['required', 'date_format:H:i', 'after:jam_buka'],
            'interval_slot_menit' => ['required', 'integer', 'in:30,60,90,120'],
            'status' => ['required', 'in:aktif,nonaktif'],
            'fotos.*' => ['nullable', 'image', 'max:3072'],
            'lapangans' => $requiresMultipleLapangan ? ['required', 'array', 'min:2'] : ['nullable', 'array'],
            'lapangans.*.id' => ['nullable', 'integer'],
            'lapangans.*.nama_lapangan' => ['required', 'string', 'max:100'],
            'lapangans.*.deskripsi' => ['nullable', 'string', 'max:255'],
            'lapangans.*.status' => ['nullable', 'in:aktif,nonaktif'],
        ], [
            'lapangans.required' => 'Sarana dengan kategori Futsal atau Badminton wajib memiliki minimal 2 lapangan.',
            'lapangans.min' => 'Sarana dengan kategori Futsal atau Badminton wajib memiliki minimal 2 lapangan.',
        ]);

        $lapangans = $validated['lapangans'] ?? [];

        // Check unique court names within the same sarana
        $names = collect($lapangans)->map(fn ($item) => strtolower(trim($item['nama_lapangan'])));
        if ($names->count() !== $names->unique()->count()) {
            throw ValidationException::withMessages([
                'lapangans' => 'Nama lapangan dalam satu sarana tidak boleh duplikat.',
            ]);
        }

        if ($requiresMultipleLapangan) {
            $activeCount = collect($lapangans)->filter(fn ($item) => ($item['status'] ?? 'aktif') === 'aktif')->count();
            if ($activeCount < 2) {
                throw ValidationException::withMessages([
                    'lapangans' => 'Minimal harus ada 2 lapangan berstatus aktif untuk kategori Futsal atau Badminton.',
                ]);
            }
        }

        if ($sarana) {
            $keptIds = collect($lapangans)
                ->pluck('id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            $removedLapangans = $sarana->lapangans()
                ->when(! empty($keptIds), fn ($query) => $query->whereNotIn('id', $keptIds))
                ->get();

            foreach ($removedLapangans as $removed) {
                $hasActiveBookings = $removed->bookings()
                    ->whereNotIn('status', ['selesai', 'dibatalkan', 'ditolak'])
                    ->exists();

                if ($hasActiveBookings) {
                    throw ValidationException::withMessages([
                        'lapangans' => "Lapangan \"{$removed->nama_lapangan}\" masih memiliki booking aktif dan tidak dapat dihapus.",
                    ]);
                }
            }
        }

        return $validated;
    }

    private function syncLapangans(Sarana $sarana, array $lapanganInputs): void
    {
        $keptIds = [];

        foreach ($lapanganInputs as $index => $row) {
            $lapanganId = isset($row['id']) ? (int) $row['id'] : null;
            $payload = [
                'nama_lapangan' => trim($row['nama_lapangan']),
                'deskripsi' => isset($row['deskripsi']) && trim((string) $row['deskripsi']) !== '' ? trim($row['deskripsi']) : null,
                'status' => $row['status'] ?? 'aktif',
                'urutan' => $index + 1,
            ];

            if ($lapanganId) {
                $existing = $sarana->lapangans()->where('id', $lapanganId)->first();
                if ($existing) {
                    $existing->update($payload);
                    $keptIds[] = $existing->id;

                    continue;
                }
            }

            $created = SaranaLapangan::create([
                'sarana_id' => $sarana->id,
                ...$payload,
            ]);
            $keptIds[] = $created->id;
        }

        $sarana->lapangans()
            ->when(! empty($keptIds), fn ($query) => $query->whereNotIn('id', $keptIds))
            ->delete();
    }

    private function handleFotoUpload(Request $request, Sarana $sarana): void
    {
        if (! $request->hasFile('fotos')) {
            return;
        }

        $lastUrutan = $sarana->fotos()->max('urutan') ?? 0;

        foreach ($request->file('fotos') as $index => $file) {
            $path = $file->store("sarana/{$sarana->id}", 'public');
            SaranaFoto::create([
                'sarana_id' => $sarana->id,
                'path_file' => $path,
                'urutan' => $lastUrutan + $index + 1,
            ]);
        }
    }
}
