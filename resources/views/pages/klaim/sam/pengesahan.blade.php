@extends('layouts.app')

@section('title', 'Stock Take Form '.$klaim['kode'])

@section('module_title', 'Modul Manajemen Klaim & Retur')

@section('content')

<div class="p-6 space-y-6">
<div class="max-w-xl mx-auto space-y-5"
     x-data="{
        pad: { sam: { kosong: true, aktif: false, ctx: null }, dist: { kosong: true, aktif: false, ctx: null } },
        namaDistributor: @js(old('nama_penandatangan_distributor', '')),
        mengirim: false,
        init() { ['sam', 'dist'].forEach(k => this.siapkan(k)) },
        kanvas(k) { return this.$refs['kanvas_' + k] },
        siapkan(k) {
            const c = this.kanvas(k), r = window.devicePixelRatio || 1;
            c.width = c.offsetWidth * r;
            c.height = c.offsetHeight * r;
            this.pad[k].ctx = c.getContext('2d');
            Object.assign(this.pad[k].ctx, { lineWidth: 2.5 * r, lineCap: 'round', lineJoin: 'round', strokeStyle: '#0f172a' });
        },
        titik(k, e) {
            const c = this.kanvas(k), b = c.getBoundingClientRect();
            return [(e.clientX - b.left) * c.width / b.width, (e.clientY - b.top) * c.height / b.height];
        },
        mulai(k, e) { this.pad[k].aktif = true; e.target.setPointerCapture(e.pointerId); this.pad[k].ctx.beginPath(); this.pad[k].ctx.moveTo(...this.titik(k, e)) },
        gerak(k, e) { if (!this.pad[k].aktif) return; this.pad[k].ctx.lineTo(...this.titik(k, e)); this.pad[k].ctx.stroke(); this.pad[k].kosong = false },
        berhenti(k) { this.pad[k].aktif = false },
        hapus(k) { const c = this.kanvas(k); this.pad[k].ctx.clearRect(0, 0, c.width, c.height); this.pad[k].kosong = true },
        get siap() { return !this.pad.sam.kosong && !this.pad.dist.kosong && this.namaDistributor.trim() !== '' },
        kirim() {
            this.$refs.ttd_sam.value = this.kanvas('sam').toDataURL('image/png');
            this.$refs.ttd_dist.value = this.kanvas('dist').toDataURL('image/png');
            this.mengirim = true;
        }
     }">

    @include('layouts.partials.flash')

    <a href="{{ route('klaim.sam.verifikasi', $klaim['id']) }}" class="inline-flex items-center gap-2 py-3 text-sm font-semibold text-slate-500 hover:text-red-600"><i class="fa-solid fa-arrow-left"></i>Kembali ke Hitung Bersama</a>

    {{-- Pratinjau dokumen --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6">
        <div class="text-center border-b border-slate-200 pb-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">PT Yoke Food Industries Indonesia</p>
            <p class="mt-1 text-base font-extrabold uppercase tracking-wide text-slate-900">Stock Take Form</p>
            @if ($bak['kode'])
                <p class="mt-1 font-mono text-xs font-bold text-red-600">{{ $bak['kode'] }}</p>
            @else
                <p class="mt-1 text-xs text-slate-500">Nomor dokumen diberikan saat ditandatangani</p>
            @endif
        </div>

        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
            <div class="col-span-2"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Distributor</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $klaim['distributor'] }}{{ $klaim['kota'] ? ', '.$klaim['kota'] : '' }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Nomor Kontainer</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $klaim['nomor_kontainer'] }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Kode Klaim</dt><dd class="mt-0.5 font-mono text-xs font-bold text-red-600">{{ $klaim['kode'] }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tanggal Tiba</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $tanggalEpo($klaim['tanggal_tiba'], 'd M Y') }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tanggal Stock Take</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $tanggalEpo($bak['tanggal_verifikasi'], 'd M Y') }}</dd></div>
        </dl>

        <p class="mt-4 text-sm text-slate-600 leading-relaxed">Hasil penghitungan bersama setelah sortir di gudang distributor, disaksikan Sales Area Manager:</p>

        <table class="mt-3 w-full text-sm">
            <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-3 py-2 text-left">Produk</th>
                    <th class="px-3 py-2 text-right">Rusak</th>
                    <th class="px-3 py-2 text-right">Layak Jual</th>
                    <th class="px-3 py-2 text-right">Diklaim</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($bak['hasil_sortir'] as $sortir)
                    <tr>
                        <td class="px-3 py-2"><p class="font-semibold text-slate-900">{{ $sortir['produk'] }}</p>@if ($sortir['kurang'] > 0)<p class="text-xs text-slate-500">Kurang terhadap invoice {{ number_format($sortir['kurang'], 0, ',', '.') }} karton</p>@endif</td>
                        <td class="px-3 py-2 text-right">{{ number_format($sortir['rusak'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 text-right text-emerald-700">{{ number_format($sortir['layak_jual'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 text-right font-semibold">{{ number_format($sortir['tidak_layak'] + $sortir['kurang'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-4 rounded-lg bg-slate-50 p-3 text-sm">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Rincian per Jenis</p>
            @foreach ($bak['baris'] as $baris)
                <p class="mt-1 flex justify-between gap-3"><span class="text-slate-700">{{ $baris['produk'] }} &middot; {{ $baris['jenis'] }}</span><span class="font-semibold whitespace-nowrap {{ $baris['terverifikasi'] !== $baris['karton'] ? 'text-red-600' : 'text-slate-900' }}">{{ number_format($baris['terverifikasi'], 0, ',', '.') }} karton</span></p>
            @endforeach
            <p class="mt-2 pt-2 border-t border-slate-200 flex justify-between font-bold text-slate-900"><span>Total diklaim ke perusahaan</span><span>{{ number_format($bak['total'], 0, ',', '.') }} karton</span></p>
        </div>
    </div>

    <form method="POST" action="{{ route('klaim.sam.sahkan', $klaim['id']) }}" class="space-y-5" @submit="kirim()">
        @csrf
        <input type="hidden" name="tanda_tangan" x-ref="ttd_sam">
        <input type="hidden" name="tanda_tangan_distributor" x-ref="ttd_dist">

        @foreach (['sam' => 'Sales Area Manager', 'dist' => 'Perwakilan Distributor'] as $kunci => $judul)
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tanda Tangan {{ $judul }}</p>
                    <button type="button" @click="hapus('{{ $kunci }}')" class="px-4 py-3 -my-3 text-sm font-semibold text-slate-500 hover:text-red-600"><i class="fa-solid fa-eraser mr-1"></i>Hapus</button>
                </div>
                <div class="relative">
                    <canvas x-ref="kanvas_{{ $kunci }}" aria-label="Area tanda tangan {{ $judul }}"
                            @pointerdown="mulai('{{ $kunci }}', $event)" @pointermove="gerak('{{ $kunci }}', $event)" @pointerup="berhenti('{{ $kunci }}')" @pointercancel="berhenti('{{ $kunci }}')"
                            class="block w-full h-40 touch-none bg-white rounded-lg border-2 border-dashed border-slate-200 cursor-crosshair"></canvas>
                    <p x-show="pad.{{ $kunci }}.kosong" class="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-slate-400">Tanda tangan di sini</p>
                </div>
                @if ($kunci === 'sam')
                    <label class="block">
                        <span class="text-sm font-semibold text-slate-700">Nama penanda tangan</span>
                        <input type="text" value="{{ $pengesah['nama'] }} ({{ $pengesah['jabatan'] }})" readonly class="mt-1 w-full px-4 py-3 text-sm border border-slate-200 rounded-lg bg-slate-50">
                    </label>
                @else
                    <label class="block">
                        <span class="text-sm font-semibold text-slate-700">Nama perwakilan {{ $klaim['distributor'] }}</span>
                        <input type="text" name="nama_penandatangan_distributor" x-model="namaDistributor" required maxlength="150" placeholder="Contoh: kepala gudang atau admin distributor" class="mt-1 w-full px-4 py-3 text-sm border border-slate-200 rounded-lg">
                    </label>
                @endif
            </div>
        @endforeach

        <div class="rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 flex items-start gap-3">
            <i class="fa-solid fa-lock mt-0.5"></i>
            <p>Stock Take Form yang sudah ditandatangani bersifat final. Langkah berikutnya: pemusnahan kaleng rusak yang Anda saksikan dan foto, lalu klaim diteruskan ke Tim Logistik Pusat Jakarta.</p>
        </div>

        <button type="submit" :disabled="!siap || mengirim" class="w-full py-3 rounded-lg bg-red-600 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed">
            <i class="fa-solid fa-file-signature mr-1"></i><span x-text="mengirim ? 'Menyimpan...' : 'Tanda Tangani Stock Take Form'">Tanda Tangani Stock Take Form</span>
        </button>
    </form>
</div>
</div>
@endsection
