@extends('layouts.app')

@section('title', 'Data Produk (SKU)')
@section('module_title', 'Portal Admin')

@section('content')
<div x-data="{
    showForm: new URLSearchParams(window.location.search).get('openForm') === '1' || @json($errors->has('kode_sku') || $errors->has('nama_produk') || $errors->has('harga') || $errors->has('kategori') || $errors->has('gambar_produk'))
}" class="space-y-6">
    @include('layouts.partials.flash')

    {{-- Page Header --}}
    <div class="flex items-center justify-between">
        <div>
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-widest">MASTER DATA</div>
            <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight mt-1">Data Produk (SKU)</h1>
            <p class="text-sm text-slate-500 font-normal mt-1">
                Atur katalog produk master dan struktur harga resmi per karton.
            </p>
        </div>

        <button x-show="!showForm" 
                @click="showForm = true" 
                type="button"
                class="bg-[#0B132B] hover:bg-slate-900 text-white font-semibold px-4 py-2.5 rounded-xl text-xs shadow-xs transition flex items-center space-x-2 cursor-pointer">
            <i class="fa-solid fa-plus text-[11px]"></i>
            <span>Tambah SKU</span>
        </button>
    </div>

    {{-- Form SKU Baru (Frame Dark Navy) --}}
    <div x-cloak x-show="showForm" 
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="bg-white rounded-2xl p-6 border-2 border-slate-900 shadow-sm">
        
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-bold text-slate-900">Tambah Master Produk SKU Baru</h2>
            <button type="button" @click="showForm = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form action="{{ route('admin.produk.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        KODE SKU <span class="text-red-500">*</span>
                    </label>
                    <input type="text" 
                           name="kode_sku"
                           value="{{ old('kode_sku', 'SKU-' . str_pad($products->count() + 1, 3, '0', STR_PAD_LEFT)) }}"
                           required
                           placeholder="Contoh: SKU-001"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-800">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        NAMA PRODUK <span class="text-red-500">*</span>
                    </label>
                    <input type="text" 
                           name="nama_produk"
                           value="{{ old('nama_produk') }}"
                           placeholder="Contoh: Yoke Apple Cider 330ml"
                           required
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-800">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        HARGA / KARTON (RP) <span class="text-red-500">*</span>
                    </label>
                    <input type="number" 
                           name="harga"
                           value="{{ old('harga', 150000) }}"
                           min="1000"
                           step="1000"
                           required
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-800">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        FOTO / GAMBAR PRODUK
                    </label>
                    <input type="file" 
                           name="gambar_produk"
                           accept="image/jpeg,image/png,image/jpg,image/webp"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-3 py-1.5 text-xs text-slate-700 file:mr-2 file:py-1 file:px-2 file:rounded-lg file:border-0 file:text-[10px] file:font-semibold file:bg-slate-900 file:text-white hover:file:bg-slate-800 cursor-pointer focus:outline-none">
                    <p class="text-[10px] text-slate-400 mt-1">Format: JPG, PNG, WEBP (Maks. 2MB)</p>
                </div>
            </div>

            <div class="pt-2 flex items-center space-x-2">
                <button type="submit" 
                        class="bg-[#0B132B] hover:bg-slate-900 text-white font-semibold px-6 py-2 rounded-xl text-xs shadow-xs transition cursor-pointer">
                    Simpan SKU
                </button>
                <button type="button" 
                        @click="showForm = false"
                        class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold px-6 py-2 rounded-xl text-xs transition cursor-pointer">
                    Batal
                </button>
            </div>
        </form>
    </div>

    {{-- Master Products Table Card --}}
    <div class="bg-white rounded-2xl p-6 border border-slate-200/90 shadow-2xs space-y-4">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-100 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        <th class="pb-3 px-4 w-16">GAMBAR</th>
                        <th class="pb-3 px-4 w-28">SKU</th>
                        <th class="pb-3 px-4">PRODUK</th>
                        <th class="pb-3 px-4">KATEGORI</th>
                        <th class="pb-3 px-4">HARGA / KARTON</th>
                        <th class="pb-3 px-4 text-right">AKSI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($products as $prod)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="py-3 px-4">
                                @if($prod->gambar_produk && file_exists(public_path($prod->gambar_produk)))
                                    <img src="{{ asset($prod->gambar_produk) }}" alt="{{ $prod->nama_produk }}" class="w-10 h-10 rounded-lg object-cover border border-slate-200 shadow-2xs">
                                @else
                                    <div class="w-10 h-10 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400">
                                        <i class="fa-solid fa-box text-sm"></i>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 font-semibold text-slate-700">{{ $prod->kode_sku }}</td>
                            <td class="py-3.5 px-4 font-bold text-slate-900">{{ $prod->nama_produk }}</td>
                            <td class="py-3.5 px-4 text-slate-500">{{ $prod->kategori ?? 'Minuman' }}</td>
                            <td class="py-3.5 px-4 text-slate-700 font-medium">Rp {{ number_format($prod->harga, 0, ',', '.') }}</td>
                            <td class="py-3.5 px-4 text-right">
                                <form action="{{ route('admin.produk.delete', $prod) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Apakah Anda yakin ingin menghapus produk SKU {{ $prod->kode_sku }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" 
                                            title="Hapus master SKU"
                                            class="w-7 h-7 rounded-lg bg-red-600 hover:bg-red-700 text-white inline-flex items-center justify-center transition cursor-pointer">
                                        <i class="fa-solid fa-trash text-[10px]"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400">
                                Belum ada data produk SKU terdaftar di basis data. Klik tombol "Tambah SKU" di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
