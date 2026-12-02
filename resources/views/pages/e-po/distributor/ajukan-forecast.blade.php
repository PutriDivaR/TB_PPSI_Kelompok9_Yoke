@extends('layouts.app')

@section('title', 'Forecast Bulanan')

@section('content')
<div class="space-y-6" x-data="forecastBulanan(@js($baris), {{ $editable ? 'true' : 'false' }})">
    <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Forecast Bulanan · Distributor DST-{{ str_pad($distributor->id_distributor, 3, '0', STR_PAD_LEFT) }}</p>
            <h1 class="text-lg font-bold text-slate-900">{{ $distributor->nama }} ({{ $distributor->wilayah->nama_wilayah }})</h1>
            <p class="mt-1 text-sm font-semibold text-red-600">Target kedatangan: {{ $tanggalEpo($periode, 'F Y') }}</p>
        </div>
        <a href="{{ route('e-po.distributor.hitung-forecast', ['periode' => $periode->format('Y-m')]) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            <i class="fa-solid fa-arrow-left mr-1"></i> Kembali
        </a>
    </div>

    @include('layouts.partials.flash')

    @php
        $rumusMusiman = collect($tahunHistoris)->map(fn (array $tahun, int $index) =>
            (3 - $index).' × sell-out '.$tahun['bulan_label']
        )->implode(' + ');
    @endphp
    <section class="rounded-xl border border-blue-200 bg-blue-50 p-5 text-sm text-blue-950">
        <h2 class="font-bold">Cara menghitung prediksi {{ $tanggalEpo($periode, 'F Y') }}</h2>
        <p class="mt-2 overflow-x-auto rounded-lg bg-white/70 px-4 py-3 font-mono text-xs leading-relaxed">
            Prediksi {{ $tanggalEpo($periode, 'F Y') }} =
            ({{ $rumusMusiman ?: 'sell-out bulan yang sama pada FY sebelumnya' }})
            ÷ jumlah bobot yang tersedia
        </p>
        <p class="mt-2 text-xs leading-relaxed">
            FY terbaru berbobot 3, lalu 2 dan 1. Hasil dibulatkan ke atas menjadi karton.
            Jika data bulan yang sama belum tersedia, sistem memakai hingga tiga bulan sell-out terakhir; tanpa histori, usulan dapat diisi manual.
        </p>
    </section>

    @if ($pratinjau)
        <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600">
            Pratinjau ini memakai histori yang tersedia saat ini untuk membantu membandingkan pola penjualan. Nilainya bukan pengajuan Forecast yang pernah dikirim ke Logistik.
        </div>
    @endif

    @if ($historiDihitungUlang)
        <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600">
            Prediksi pada tabel dihitung ulang dari histori yang tersedia saat ini. Usulan dan status Forecast yang benar-benar tersimpan tetap ditampilkan.
        </div>
    @endif

    @if ($revisiDiajukan && $editable)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
            Perubahan pada target {{ $tanggalEpo($periode, 'F Y') }} akan dikirim kembali ke Logistik untuk ditinjau. Forecast yang sudah memiliki E-PO tidak dapat diubah.
        </div>
    @endif

    @unless ($editable)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
            @if ($pratinjau)
                Periode ini tidak dapat diajukan kembali. Gunakan tabel berikut sebagai pratinjau perhitungan.
            @else
                Pengajuan atau perubahan tidak tersedia untuk periode ini.
            @endif
        </div>
    @endunless

    <form method="POST" action="{{ route('e-po.distributor.submit-forecast') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="periode" value="{{ $periode->format('Y-m') }}">

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Prediksi dan usulan per SKU</h2>
                    <p class="mt-1 text-[11px] text-slate-500">Usulan terisi dari prediksi otomatis dan boleh disesuaikan sebelum diajukan.</p>
                </div>
                <div class="flex flex-wrap gap-2 text-xs">
                    @if ($forecast)
                        <span class="rounded bg-slate-100 px-2 py-1 font-semibold text-slate-700">Status: {{ $forecast->status }}</span>
                    @endif
                    @if ($editable)
                        <button type="button" @click="pakaiPrediksi()" class="rounded-lg border border-slate-300 px-3 py-1.5 font-semibold hover:bg-slate-50">
                            <i class="fa-solid fa-wand-magic-sparkles mr-1 text-red-600"></i>Gunakan prediksi otomatis
                        </button>
                    @endif
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] text-sm">
                    <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left">SKU / Produk</th>
                            @foreach ($tahunHistoris as $tahun)
                                <th class="px-4 py-3 text-right">Sell-out {{ $tahun['bulan_label'] }}</th>
                            @endforeach
                            <th class="px-4 py-3 text-right">Prediksi target</th>
                            <th class="px-4 py-3 text-center">Usulan (karton)</th>
                            <th class="px-4 py-3 text-right">Harga / karton</th>
                            <th class="px-4 py-3 text-right">Estimasi nilai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="r in rows" :key="r.id">
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900" x-text="r.nama"></p>
                                    <p class="text-[10px] text-slate-500"><span class="font-mono" x-text="r.kode"></span><span x-show="r.kategori"> · <span x-text="r.kategori"></span></span></p>
                                </td>
                                @foreach ($tahunHistoris as $tahun)
                                    <td class="px-4 py-3 text-right text-slate-600" x-text="r.histori_bulan[{{ $loop->index }}] === null ? '—' : fmt(r.histori_bulan[{{ $loop->index }}])"></td>
                                @endforeach
                                <td class="px-4 py-3 text-right">
                                    <p class="font-bold text-slate-900" x-text="r.prediksi === null ? 'Belum ada histori' : fmt(r.prediksi)"></p>
                                    <p class="max-w-48 text-[9px] text-slate-400" x-text="r.sumber"></p>
                                    <p x-show="r.prediksi === null" class="mt-1 max-w-48 text-left text-[10px] text-amber-700">Belum ada histori; isi perkiraan manual.</p>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <input type="number" min="0" max="999999" step="1" x-model.number="r.usulan"
                                           :name="`usulan[${r.id}]`" :readonly="!editable"
                                           class="w-32 rounded border border-slate-300 px-2 py-1.5 text-center font-bold focus:border-red-500 focus:ring-red-500"
                                           :class="editable ? 'bg-white' : 'bg-slate-100 text-slate-500'">
                                </td>
                                <td class="px-4 py-3 text-right text-slate-600" x-text="money(r.harga)"></td>
                                <td class="px-4 py-3 text-right font-semibold text-slate-700" x-text="money((Number(r.usulan) || 0) * r.harga)"></td>
                            </tr>
                        </template>
                        <tr x-show="rows.length === 0">
                            <td colspan="{{ 5 + count($tahunHistoris) }}" class="px-4 py-8 text-center text-slate-500">Belum ada SKU yang dapat ditampilkan.</td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t border-slate-200 bg-slate-50 font-bold">
                        <tr>
                            <td colspan="{{ 1 + count($tahunHistoris) }}" class="px-4 py-3 text-xs uppercase">Total target bulan ini</td>
                            <td class="px-4 py-3 text-right"><span x-text="fmt(totalPrediksi)"></span> krt</td>
                            <td class="px-4 py-3 text-center"><span x-text="fmt(totalUsulan)"></span> krt</td>
                            <td></td>
                            <td class="px-4 py-3 text-right">Rp <span x-text="fmt(totalNilai)"></span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        @if ($editable)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <label class="flex max-w-3xl cursor-pointer items-start gap-3">
                    <input type="checkbox" name="konfirmasi" value="1" x-model="agree" class="mt-1 rounded border-slate-300 text-red-600 focus:ring-red-500">
                    <span class="text-xs text-slate-600">
                        <b class="text-slate-900">Saya telah memeriksa forecast untuk target {{ $tanggalEpo($periode, 'F Y') }}.</b><br>
                        Jumlah ini akan diajukan ke Logistik untuk penetapan kuota per SKU.
                    </span>
                </label>
                <div class="flex gap-3">
                    <button type="submit" name="aksi" value="draft" :disabled="!adaUsulan"
                            class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">
                        <i class="fa-regular fa-floppy-disk mr-1"></i>Simpan Draft
                    </button>
                    <button type="submit" name="aksi" value="kirim" :disabled="!agree || !adaUsulan"
                            class="rounded-lg bg-red-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40">
                        <i class="fa-solid fa-paper-plane mr-1"></i>{{ $revisiDiajukan ? 'Kirim Revisi Forecast ke Logistik' : 'Ajukan Forecast Bulan Ini' }}
                    </button>
                </div>
            </div>
        @endif
    </form>

    @if ($bisaDibatalkan && $forecast)
        <form method="POST" action="{{ route('e-po.distributor.hapus-forecast', $forecast) }}" class="flex justify-end">
            @csrf
            @method('DELETE')
            <button type="submit" class="rounded-lg border border-red-200 px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-50">
                Batalkan forecast {{ $tanggalEpo($periode, 'F Y') }}
            </button>
        </form>
    @endif
</div>

@push('scripts')
<script>
    function forecastBulanan(rows, editable) {
        return {
            rows: rows.map(row => ({ ...row })),
            editable,
            agree: false,
            fmt(value) { return new Intl.NumberFormat('id-ID').format(Math.round(Number(value) || 0)); },
            money(value) { return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value) || 0); },
            pakaiPrediksi() {
                this.rows.forEach(row => {
                    if (row.prediksi !== null) row.usulan = row.prediksi;
                });
            },
            get totalPrediksi() {
                return this.rows.reduce((total, row) => total + (Number(row.prediksi) || 0), 0);
            },
            get totalUsulan() {
                return this.rows.reduce((total, row) => total + (Number(row.usulan) || 0), 0);
            },
            get totalNilai() {
                return this.rows.reduce((total, row) => total + (Number(row.usulan) || 0) * Number(row.harga || 0), 0);
            },
            get adaUsulan() {
                return this.rows.some(row => Number(row.usulan) > 0);
            },
        };
    }
</script>
@endpush
@endsection
