@extends('layouts.app')

@section('title', 'Data Distributor')
@section('module_title', 'Portal Admin')

@section('content')
<div x-data="{
    showForm: new URLSearchParams(window.location.search).get('openForm') === '1' || @json($errors->has('nama') || $errors->has('kontak') || $errors->has('telepon') || $errors->has('wilayah')),
    selectedWilayahFilter: 'Semua',
    selectedWilayah: @js(old('wilayah', 'Sumbar')),
    showEditModal: false,
    editForm: {
        id: null,
        kode: '',
        nama: '',
        kontak: '',
        telepon: '',
        wilayah: 'Sumbar',
        alamat_gudang: '',
        nomor_mou: '',
        status_aktif: 1,
        updateUrl: ''
    },
    openEditModal(data) {
        this.editForm = { ...data };
        this.showEditModal = true;
    }
}" class="space-y-6">
    @include('layouts.partials.flash')

    {{-- Page Header --}}
    <div class="flex items-center justify-between">
        <div>
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-widest">MASTER DATA</div>
            <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight mt-1">Data Distributor</h1>
            <p class="text-sm text-slate-500 font-normal mt-1">
                Kelola profil distributor, cakupan wilayah operasional (Sumbar dan Riau), dan kontak resmi perusahaan.
            </p>
        </div>

        <button x-show="!showForm" 
                @click="showForm = true" 
                type="button"
                class="bg-emerald-700 hover:bg-emerald-800 text-white font-semibold px-4 py-2.5 rounded-xl text-xs shadow-xs transition flex items-center space-x-2 cursor-pointer">
            <i class="fa-solid fa-plus text-[11px]"></i>
            <span>Tambah distributor</span>
        </button>
    </div>

    {{-- Form Distributor Baru (Sesuai Mockup Layar 4 - Frame Hijau) --}}
    <div x-cloak x-show="showForm" 
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="bg-white rounded-2xl p-6 border-2 border-emerald-500/60 shadow-sm">
        
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-bold text-slate-900">Distributor baru</h2>
            <button type="button" @click="showForm = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form action="{{ route('admin.distributor.store') }}" method="POST" class="space-y-4">
            @csrf

            <!-- 4 Fields Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        NAMA PERUSAHAAN <span class="text-red-500">*</span>
                    </label>
                    <input type="text" 
                           name="nama"
                           value="{{ old('nama') }}"
                           placeholder="PT / CV ..."
                           required
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-600">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        NAMA KONTAK RESMI <span class="text-red-500">*</span>
                    </label>
                    <input type="text" 
                           name="kontak"
                           value="{{ old('kontak') }}"
                           placeholder="Nama penanggung jawab"
                           required
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-600">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        TELEPON
                    </label>
                    <input type="text" 
                           name="telepon"
                           value="{{ old('telepon') }}"
                           placeholder="0xxx-xxx-xxx"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-600">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        NOMOR MOU <span class="text-red-500">*</span>
                    </label>
                    <input type="text"
                           name="nomor_mou"
                           value="{{ old('nomor_mou') }}"
                           placeholder="MOU-xxxx/xx"
                           required
                           maxlength="60"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-600">
                </div>
            </div>

            <!-- Cakupan Wilayah Selector -->
            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-2">
                    CAKUPAN WILAYAH <span class="text-red-500">*</span>
                </label>
                <input type="hidden" name="wilayah" :value="selectedWilayah">
                <div class="flex items-center space-x-2">
                    <button type="button" 
                            @click="selectedWilayah = 'Sumbar'"
                            class="px-4 py-1.5 rounded-xl text-xs font-semibold transition cursor-pointer"
                            :class="selectedWilayah === 'Sumbar' ? 'bg-[#0B132B] text-white shadow-xs' : 'bg-slate-200/80 hover:bg-slate-300 text-slate-700'">
                        Sumbar
                    </button>
                    <button type="button" 
                            @click="selectedWilayah = 'Riau'"
                            class="px-4 py-1.5 rounded-xl text-xs font-semibold transition cursor-pointer"
                            :class="selectedWilayah === 'Riau' ? 'bg-[#0B132B] text-white shadow-xs' : 'bg-slate-200/80 hover:bg-slate-300 text-slate-700'">
                        Riau
                    </button>
                </div>
            </div>

            <!-- Buttons -->
            <div class="pt-2 flex items-center space-x-2">
                <button type="submit" 
                        class="bg-emerald-700 hover:bg-emerald-800 text-white font-semibold px-6 py-2 rounded-xl text-xs shadow-xs transition cursor-pointer">
                    Simpan
                </button>
                <button type="button" 
                        @click="showForm = false"
                        class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold px-6 py-2 rounded-xl text-xs transition cursor-pointer">
                    Batal
                </button>
            </div>
        </form>
    </div>

    {{-- Table Card Container --}}
    <div class="bg-white rounded-2xl p-6 border border-slate-200/90 shadow-2xs space-y-5">

        {{-- Filter Tabs Wilayah --}}
        <div class="flex items-center space-x-2">
            @foreach(['Semua', 'Sumbar', 'Riau'] as $tab)
                <button type="button" @click="selectedWilayahFilter = '{{ $tab }}'"
                        class="px-4 py-1.5 rounded-xl text-xs font-semibold transition cursor-pointer"
                        :class="selectedWilayahFilter === '{{ $tab }}' ? 'bg-[#0B132B] text-white shadow-xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700'">
                    {{ $tab }}
                </button>
            @endforeach
        </div>

        {{-- Table Data Distributor --}}
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-100 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        <th class="pb-3 px-4 w-28">KODE</th>
                        <th class="pb-3 px-4">DISTRIBUTOR</th>
                        <th class="pb-3 px-4">WILAYAH</th>
                        <th class="pb-3 px-4">KONTAK RESMI</th>
                        <th class="pb-3 px-4">STATUS</th>
                        <th class="pb-3 px-4 text-right">AKSI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($distributors as $dist)
                        @php 
                            $wilayahName = $dist->wilayah->nama_wilayah ?? '-';
                            $rawKontak = $dist->kontak ?? '';
                            $kontakNama = $rawKontak;
                            $telepon = '';
                            if (preg_match('/^(.*?)\s*\((.*?)\)$/', $rawKontak, $matches)) {
                                $kontakNama = trim($matches[1]);
                                $telepon = trim($matches[2]);
                            }
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition-colors"
                            x-show="selectedWilayahFilter === 'Semua' || '{{ $wilayahName }}'.includes(selectedWilayahFilter)">
                            <td class="py-3.5 px-4 font-semibold text-slate-700">DST-{{ str_pad($dist->id_distributor, 3, '0', STR_PAD_LEFT) }}</td>
                            <td class="py-3.5 px-4 font-bold text-slate-900">{{ $dist->nama }}</td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-md text-[11px] font-bold text-white inline-block {{ str_contains(strtolower($wilayahName), 'sumbar') ? 'bg-emerald-600' : 'bg-red-600' }}">
                                    {{ $wilayahName }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900">{{ $dist->kontak ?? '-' }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-md text-[11px] font-bold text-white inline-block {{ $dist->status_aktif ? 'bg-emerald-600' : 'bg-slate-700' }}">
                                    {{ $dist->status_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right">
                                <div class="inline-flex items-center space-x-1.5">
                                    {{-- Tombol Edit Distributor --}}
                                    <button type="button" 
                                            @click="openEditModal({
                                                id: {{ $dist->id_distributor }},
                                                kode: 'DST-{{ str_pad($dist->id_distributor, 3, '0', STR_PAD_LEFT) }}',
                                                nama: {{ json_encode($dist->nama) }},
                                                kontak: {{ json_encode($kontakNama) }},
                                                telepon: {{ json_encode($telepon) }},
                                                wilayah: {{ json_encode(str_contains(strtolower($wilayahName), 'riau') ? 'Riau' : 'Sumbar') }},
                                                alamat_gudang: {{ json_encode($dist->alamat_gudang ?? '') }},
                                                nomor_mou: {{ json_encode($dist->nomor_mou ?? '') }},
                                                status_aktif: {{ $dist->status_aktif ? 1 : 0 }},
                                                updateUrl: {{ json_encode(route('admin.distributor.update', $dist)) }}
                                            })"
                                            title="Edit data distributor"
                                            class="w-7 h-7 rounded-lg bg-sky-600 hover:bg-sky-700 text-white inline-flex items-center justify-center transition cursor-pointer">
                                        <i class="fa-solid fa-pen-to-square text-[10px]"></i>
                                    </button>

                                    {{-- Tombol Hapus Distributor --}}
                                    <form action="{{ route('admin.distributor.delete', $dist) }}" method="POST" class="inline"
                                          onsubmit="return confirm('Apakah Anda yakin ingin menghapus data distributor {{ $dist->nama }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" 
                                                title="Hapus distributor"
                                                class="w-7 h-7 rounded-lg bg-red-600 hover:bg-red-700 text-white inline-flex items-center justify-center transition cursor-pointer">
                                            <i class="fa-solid fa-trash text-[10px]"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400">
                                Belum ada data distributor terdaftar di basis data. Klik tombol "Tambah distributor" di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal Edit Distributor --}}
    <div x-cloak 
         x-show="showEditModal" 
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="showEditModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
         style="display: none;">

        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 transform transition-all text-left"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             @click.away="showEditModal = false">

            {{-- Modal Header --}}
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-5">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center text-lg font-bold shadow-xs">
                        <i class="fa-solid fa-building-circle-check"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Edit Data Distributor</h3>
                        <p class="text-xs text-slate-400 font-medium">
                            Kode: <span x-text="editForm.kode" class="font-bold text-slate-700"></span>
                        </p>
                    </div>
                </div>
                <button type="button" @click="showEditModal = false" class="text-slate-400 hover:text-slate-600 transition p-1 cursor-pointer">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            {{-- Modal Form --}}
            <form :action="editForm.updateUrl" method="POST" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        NAMA PERUSAHAAN <span class="text-red-500">*</span>
                    </label>
                    <input type="text" 
                           name="nama"
                           x-model="editForm.nama"
                           placeholder="PT / CV ..."
                           required
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-600">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            KONTAK RESMI <span class="text-red-500">*</span>
                        </label>
                        <input type="text" 
                               name="kontak"
                               x-model="editForm.kontak"
                               placeholder="Nama penanggung jawab"
                               required
                               class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-600">
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            TELEPON
                        </label>
                        <input type="text" 
                               name="telepon"
                               x-model="editForm.telepon"
                               placeholder="0xxx-xxx-xxx"
                               class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-600">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Cakupan Wilayah Selector -->
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            CAKUPAN WILAYAH <span class="text-red-500">*</span>
                        </label>
                        <input type="hidden" name="wilayah" :value="editForm.wilayah">
                        <div class="flex items-center space-x-2">
                            <button type="button" 
                                    @click="editForm.wilayah = 'Sumbar'"
                                    class="px-4 py-2 rounded-xl text-xs font-semibold transition cursor-pointer"
                                    :class="editForm.wilayah === 'Sumbar' ? 'bg-[#0B132B] text-white shadow-xs' : 'bg-slate-200/80 hover:bg-slate-300 text-slate-700'">
                                Sumbar
                            </button>
                            <button type="button" 
                                    @click="editForm.wilayah = 'Riau'"
                                    class="px-4 py-2 rounded-xl text-xs font-semibold transition cursor-pointer"
                                    :class="editForm.wilayah === 'Riau' ? 'bg-[#0B132B] text-white shadow-xs' : 'bg-slate-200/80 hover:bg-slate-300 text-slate-700'">
                                Riau
                            </button>
                        </div>
                    </div>

                    <!-- Status Operasional Selector -->
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            STATUS OPERASIONAL <span class="text-red-500">*</span>
                        </label>
                        <input type="hidden" name="status_aktif" :value="editForm.status_aktif">
                        <div class="flex items-center space-x-2">
                            <button type="button" 
                                    @click="editForm.status_aktif = 1"
                                    class="px-4 py-2 rounded-xl text-xs font-semibold transition cursor-pointer"
                                    :class="editForm.status_aktif == 1 ? 'bg-emerald-600 text-white shadow-xs' : 'bg-slate-200/80 hover:bg-slate-300 text-slate-700'">
                                Aktif
                            </button>
                            <button type="button" 
                                    @click="editForm.status_aktif = 0"
                                    class="px-4 py-2 rounded-xl text-xs font-semibold transition cursor-pointer"
                                    :class="editForm.status_aktif == 0 ? 'bg-slate-700 text-white shadow-xs' : 'bg-slate-200/80 hover:bg-slate-300 text-slate-700'">
                                Nonaktif
                            </button>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            NOMOR MOU
                        </label>
                        <input type="text" 
                               name="nomor_mou"
                               x-model="editForm.nomor_mou"
                               placeholder="MOU-xxxx/xx"
                               class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-600">
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            ALAMAT GUDANG
                        </label>
                        <input type="text" 
                               name="alamat_gudang"
                               x-model="editForm.alamat_gudang"
                               placeholder="Jl. ..."
                               class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-600">
                    </div>
                </div>

                {{-- Action Buttons --}}
                <div class="pt-4 flex items-center justify-end space-x-2 border-t border-slate-100">
                    <button type="button" 
                            @click="showEditModal = false"
                            class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold px-5 py-2.5 rounded-xl text-xs transition cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" 
                            class="bg-sky-600 hover:bg-sky-700 text-white font-semibold px-6 py-2.5 rounded-xl text-xs shadow-xs transition cursor-pointer flex items-center space-x-1.5">
                        <i class="fa-solid fa-floppy-disk text-[11px]"></i>
                        <span>Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
