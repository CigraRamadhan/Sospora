@php
    $isEdit = isset($sarana);
    $action = $isEdit ? route('superadmin.sarana.update', $sarana) : route('superadmin.sarana.store');
    $initialKategoriId = old('kategori_id', $isEdit ? $sarana->kategori_id : ($kategoris->first()?->id ?? ''));
    $initialLapangans = old('lapangans');
    if (is_null($initialLapangans)) {
        if ($isEdit && $sarana->lapangans->isNotEmpty()) {
            $initialLapangans = $sarana->lapangans->map(fn ($l) => [
                'id' => $l->id,
                'nama_lapangan' => $l->nama_lapangan,
                'deskripsi' => $l->deskripsi ?? '',
                'status' => $l->status,
            ])->values()->all();
        } else {
            $initialLapangans = [];
        }
    } else {
        $initialLapangans = array_values($initialLapangans);
    }
@endphp
<x:layouts.admin>
    <x-slot:title>{{ $isEdit ? 'Edit' : 'Tambah' }} Sarana</x-slot:title>

    <div
        class="p-6 lg:p-8 max-w-3xl"
        x-data="{
            kategoriId: '{{ $initialKategoriId }}',
            multiLapanganIds: {{ json_encode($multiLapanganKategoriIds ?? []) }},
            lapangans: {{ json_encode($initialLapangans) }},
            get requiresMultiple() {
                return this.multiLapanganIds.map(Number).includes(Number(this.kategoriId));
            },
            init() {
                this.ensureMinimumLapangans();
                this.$watch('kategoriId', () => this.ensureMinimumLapangans());
            },
            ensureMinimumLapangans() {
                if (this.requiresMultiple) {
                    while (this.lapangans.length < 2) {
                        this.lapangans.push({
                            id: '',
                            nama_lapangan: 'Lapangan ' + (this.lapangans.length + 1),
                            deskripsi: '',
                            status: 'aktif',
                        });
                    }
                }
            },
            addLapangan() {
                this.lapangans.push({
                    id: '',
                    nama_lapangan: 'Lapangan ' + (this.lapangans.length + 1),
                    deskripsi: '',
                    status: 'aktif',
                });
            },
            removeLapangan(index) {
                const minCount = this.requiresMultiple ? 2 : 0;
                if (this.lapangans.length > minCount) {
                    this.lapangans.splice(index, 1);
                }
            }
        }"
    >
        <a href="{{ route('superadmin.sarana.index') }}" class="inline-flex items-center gap-2 text-sm text-slate-500 hover:text-primary-600 mb-6 transition">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" /></svg>
            Kembali
        </a>

        <h1 class="font-heading font-extrabold text-2xl text-slate-900 mb-6">
            {{ $isEdit ? 'Edit Sarana: ' . $sarana->nama_sarana : 'Tambah Sarana Baru' }}
        </h1>

        <form action="{{ $action }}" method="POST" enctype="multipart/form-data">
            @csrf
            @if($isEdit) @method('PUT') @endif

            @if($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 text-sm mb-5">
                @foreach($errors->all() as $e) <p>• {{ $e }}</p> @endforeach
            </div>
            @endif

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
                {{-- Kategori --}}
                <div class="grid md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Kategori <span class="text-red-500">*</span></label>
                        <select name="kategori_id" x-model="kategoriId" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400 @error('kategori_id') border-red-400 @enderror">
                            @foreach($kategoris as $k)
                            <option value="{{ $k->id }}" {{ (string) $initialKategoriId === (string) $k->id ? 'selected' : '' }}>
                                {{ $k->icon }} {{ $k->nama_kategori }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Status</label>
                        <select name="status" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400">
                            <option value="aktif" {{ old('status', $isEdit ? $sarana->status : 'aktif') === 'aktif' ? 'selected' : '' }}>Aktif</option>
                            <option value="nonaktif" {{ old('status', $isEdit ? $sarana->status : '') === 'nonaktif' ? 'selected' : '' }}>Nonaktif</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Sarana <span class="text-red-500">*</span></label>
                    <input type="text" name="nama_sarana" value="{{ old('nama_sarana', $isEdit ? $sarana->nama_sarana : '') }}" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400 @error('nama_sarana') border-red-400 @enderror">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Lokasi <span class="text-red-500">*</span></label>
                    <input type="text" name="lokasi" value="{{ old('lokasi', $isEdit ? $sarana->lokasi : '') }}" required placeholder="Alamat lengkap sarana" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400 @error('lokasi') border-red-400 @enderror">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Deskripsi <span class="text-red-500">*</span></label>
                    <textarea name="deskripsi" rows="4" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400 resize-none @error('deskripsi') border-red-400 @enderror">{{ old('deskripsi', $isEdit ? $sarana->deskripsi : '') }}</textarea>
                </div>

                <div class="grid md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Jam Buka <span class="text-red-500">*</span></label>
                        <input type="time" name="jam_buka" value="{{ old('jam_buka', $isEdit ? substr($sarana->jam_buka, 0, 5) : '07:00') }}" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Jam Tutup <span class="text-red-500">*</span></label>
                        <input type="time" name="jam_tutup" value="{{ old('jam_tutup', $isEdit ? substr($sarana->jam_tutup, 0, 5) : '22:00') }}" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Interval Slot</label>
                        <select name="interval_slot_menit" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400">
                            @foreach([30 => '30 menit', 60 => '60 menit (1 jam)', 90 => '90 menit', 120 => '120 menit (2 jam)'] as $val => $label)
                            <option value="{{ $val }}" {{ old('interval_slot_menit', $isEdit ? $sarana->interval_slot_menit : 60) == $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Harga per Slot (Rp) <span class="text-red-500">*</span></label>
                    <input type="number" name="harga_per_slot" value="{{ old('harga_per_slot', $isEdit ? $sarana->harga_per_slot : '') }}" min="0" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary-400 @error('harga_per_slot') border-red-400 @enderror">
                </div>

                {{-- Daftar Lapangan / Court --}}
                <div class="pt-4 border-t border-slate-100">
                    <div class="flex items-start justify-between gap-4 mb-3">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">
                                Daftar Lapangan / Court
                                <span x-show="requiresMultiple" class="text-red-500">*</span>
                            </label>
                            <p x-show="requiresMultiple" class="text-xs text-primary-700 bg-primary-50 border border-primary-100 rounded-lg px-2.5 py-1.5 mt-1">
                                Kategori Futsal &amp; Badminton wajib memiliki minimal 2 lapangan aktif dalam satu sarana.
                            </p>
                            <p x-show="!requiresMultiple" x-cloak class="text-xs text-slate-400 mt-0.5">
                                Opsional — tambahkan jika sarana ini memiliki lebih dari satu lapangan/court.
                            </p>
                        </div>
                        <button
                            type="button"
                            x-on:click="addLapangan()"
                            class="shrink-0 px-3 py-2 rounded-xl bg-primary-50 text-primary-700 hover:bg-primary-100 text-xs font-semibold transition cursor-pointer"
                        >
                            + Tambah Lapangan
                        </button>
                    </div>

                    <div x-show="lapangans.length === 0" x-cloak class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-400">
                        Belum ada pembagian lapangan khusus (booking berlaku untuk seluruh sarana).
                    </div>

                    <div x-show="lapangans.length > 0" class="space-y-3">
                        <template x-for="(lapangan, index) in lapangans" :key="index">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 grid grid-cols-1 md:grid-cols-[1fr_1fr_130px_auto] gap-3 items-start">
                                <input type="hidden" :name="`lapangans[${index}][id]`" :value="lapangan.id ?? ''">

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Nama Lapangan</label>
                                    <input
                                        type="text"
                                        :name="`lapangans[${index}][nama_lapangan]`"
                                        x-model="lapangan.nama_lapangan"
                                        :required="requiresMultiple"
                                        placeholder="Contoh: Lapangan 1 / Court A"
                                        class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-primary-400"
                                    >
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Keterangan (Opsional)</label>
                                    <input
                                        type="text"
                                        :name="`lapangans[${index}][deskripsi]`"
                                        x-model="lapangan.deskripsi"
                                        placeholder="Contoh: Rumput Sintetis / Karpet BWF"
                                        class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-primary-400"
                                    >
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Status</label>
                                    <select
                                        :name="`lapangans[${index}][status]`"
                                        x-model="lapangan.status"
                                        class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-primary-400"
                                    >
                                        <option value="aktif">Aktif</option>
                                        <option value="nonaktif">Nonaktif</option>
                                    </select>
                                </div>

                                <div class="md:pt-5 flex justify-end">
                                    <button
                                        type="button"
                                        x-on:click="removeLapangan(index)"
                                        x-bind:disabled="requiresMultiple && lapangans.length <= 2"
                                        x-bind:class="requiresMultiple && lapangans.length <= 2 ? 'opacity-30 cursor-not-allowed' : 'hover:bg-red-50 text-red-600 cursor-pointer'"
                                        class="p-2 rounded-lg border border-slate-200 bg-white text-slate-500 transition"
                                        title="Hapus lapangan"
                                    >
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                    @error('lapangans') <p class="text-red-600 text-xs mt-1.5">{{ $message }}</p> @enderror
                </div>

                {{-- Photos --}}
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">
                        Foto Sarana
                        <span class="text-slate-400 font-normal text-xs">(max 3MB per file)</span>
                    </label>

                    @if($isEdit && $sarana->fotos->isNotEmpty())
                    <div class="flex gap-2 flex-wrap mb-3">
                        @foreach($sarana->fotos as $foto)
                        <div class="relative group">
                            <img src="{{ asset('storage/' . $foto->path_file) }}" class="w-20 h-20 rounded-xl object-cover border border-slate-200">
                            <form action="{{ route('superadmin.sarana.foto.destroy', [$sarana, $foto]) }}" method="POST" class="absolute inset-0 hidden group-hover:flex items-center justify-center bg-black/50 rounded-xl">
                                @csrf @method('DELETE')
                                <button type="submit" onclick="return confirm('Hapus foto ini?')" class="w-6 h-6 rounded-full bg-red-600 text-white text-xs flex items-center justify-center">✕</button>
                            </form>
                        </div>
                        @endforeach
                    </div>
                    @endif

                    <input type="file" name="fotos[]" accept="image/*" multiple class="w-full text-sm file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 cursor-pointer">
                    @error('fotos.*') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-6 flex gap-4">
                <a href="{{ route('superadmin.sarana.index') }}" class="flex-1 text-center py-3.5 rounded-2xl border border-slate-200 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
                <button type="submit" class="flex-1 py-3.5 rounded-2xl bg-primary-600 hover:bg-primary-700 text-white font-bold text-sm transition shadow-md">
                    {{ $isEdit ? 'Simpan Perubahan' : 'Tambah Sarana' }}
                </button>
            </div>
        </form>
    </div>
</x:layouts.admin>
