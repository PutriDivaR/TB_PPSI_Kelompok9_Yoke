@extends('layouts.app')

@section('title', 'Pemusnahan '.$klaim['kode'])

@section('module_title', 'Modul Manajemen Klaim & Retur')

@section('content')

<div class="p-6 space-y-6">
<div class="max-w-xl mx-auto space-y-5"
     x-data="{
        foto: [],
        mengirim: false,
        pilihFoto(e) { [...e.target.files].forEach(f => this.foto.push({ file: f, nama: f.name, url: URL.createObjectURL(f) })); e.target.value = '' },
        hapusFoto(j) { URL.revokeObjectURL(this.foto[j].url); this.foto.splice(j, 1) },
        sinkron(el) { const dt = new DataTransfer(); this.foto.forEach(f => dt.items.add(f.file)); el.files = dt.files }
     }">

    @include('layouts.partials.flash')

    <a href="{{ route('klaim.sam.antrean') }}" class="inline-flex items-center gap-2 py-3 text-sm font-semibold text-slate-500 hover:text-red-600"><i class="fa-solid fa-arrow-left"></i>Kembali ke Antrean</a>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <p class="font-mono text-xs font-bold text-red-600">{{ $klaim['kode'] }} &middot; {{ $klaim['kode_stf'] }}</p>
        <p class="mt-1 text-lg font-bold text-slate-900">{{ $klaim['distributor'] }}</p>
        <p class="text-sm text-slate-500">{{ $klaim['kota'] }} &middot; kontainer {{ $klaim['nomor_kontainer'] }}</p>

        <table class="mt-4 w-full text-sm">
            <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-3 py-2 text-left">Produk</th>
                    <th class="px-3 py-2 text-right">Dimusnahkan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($klaim['hasil_sortir'] as $sortir)
                    @if ($sortir['tidak_layak'] > 0)
                        <tr>
                            <td class="px-3 py-2 font-semibold text-slate-900">{{ $sortir['produk'] }}</td>
                            <td class="px-3 py-2 text-right font-semibold">{{ number_format($sortir['tidak_layak'], 0, ',', '.') }} karton</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-700 text-sm px-4 py-3 flex items-start gap-3">
        <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
        <p>Kaleng yang tidak layak jual wajib dihancurkan dengan kendaraan operasional distributor dan disaksikan langsung oleh Sales Area Manager, agar tidak disalahgunakan. Foto proses pemusnahan menjadi lampiran Stock Disposal Write-off.</p>
    </div>

    <form method="POST" action="{{ route('klaim.sam.simpan-pemusnahan', $klaim['id']) }}" enctype="multipart/form-data" class="space-y-5" @submit="mengirim = true">
        @csrf
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
            <span class="text-sm font-semibold text-slate-700">Foto pemusnahan</span>
            <p class="text-xs text-slate-500">Minimal 1 foto, maksimal 8 (JPG/PNG/WEBP, maks 5 MB).</p>
            <input type="file" multiple class="hidden" name="foto_pemusnahan[]" x-effect="sinkron($el)">
            <div class="mt-3 grid grid-cols-3 gap-3">
                <template x-for="(f, j) in foto" :key="f.url">
                    <div class="relative">
                        <img :src="f.url" :alt="f.nama" class="w-full aspect-square object-cover rounded-lg border border-slate-200">
                        <button type="button" @click="hapusFoto(j)" class="absolute -top-2 -right-2 w-8 h-8 rounded-full bg-white border border-slate-200 text-slate-500 hover:text-red-600 shadow-sm" aria-label="Hapus foto"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                </template>
                <label x-show="foto.length < 8" class="aspect-square flex flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-slate-200 text-slate-500 hover:border-red-500 hover:text-red-600 cursor-pointer">
                    <i class="fa-solid fa-camera text-xl"></i>
                    <span class="text-sm font-bold">Ambil Foto</span>
                    <input type="file" accept="image/*" capture="environment" class="hidden" @change="pilihFoto($event)">
                </label>
            </div>
        </div>

        <button type="submit" :disabled="foto.length === 0 || mengirim" class="w-full py-3 rounded-lg bg-red-600 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed">
            <i class="fa-solid fa-fire mr-1"></i><span x-text="mengirim ? 'Menyimpan...' : 'Simpan & Teruskan ke Logistik Pusat'">Simpan & Teruskan ke Logistik Pusat</span>
        </button>
    </form>
</div>
</div>
@endsection
