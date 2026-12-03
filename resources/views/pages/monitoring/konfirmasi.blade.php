@extends('layouts.app')

@section('title', 'Konfirmasi Penerimaan Barang')

@section('module_title', 'Modul Monitoring Pengiriman')

@section('content')
<div class="space-y-6">

    @include('layouts.partials.flash')

    <!-- TOP HEADER -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-4 lg:p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-600 flex items-center gap-1">
                    <i class="fa-solid fa-clipboard-check"></i> Modul Monitoring Pengiriman
                </span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-emerald-100 text-emerald-800">
                    Khusus Distributor
                </span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Konfirmasi Penerimaan Barang</h1>
            <p class="text-xs text-slate-500">
                Konfirmasi bahwa barang telah diterima di gudang distributor, lengkap dengan kondisi dan catatan penerimaan.
            </p>
        </div>
        <a href="{{ route('monitoring.detail', $shipment->id_pengiriman) }}" class="inline-flex items-center gap-2 px-4 py-2 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition">
            <i class="fa-solid fa-arrow-left"></i> Kembali ke Detail
        </a>
    </div>

    <!-- MAIN FORM & SIDEBAR (GRID) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- FORM KONFIRMASI (2 COLUMNS) -->
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
            <div class="flex items-center justify-between pb-4 mb-6 border-b border-slate-100">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">Form Konfirmasi Penerimaan</h2>
                    <p class="text-xs text-slate-500">Lengkapi data penerimaan aktual barang di gudang distributor.</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1 rounded bg-slate-100 text-slate-600">4 Langkah</span>
            </div>

            <form method="POST" action="{{ route('monitoring.konfirmasi.store', $shipment->id_pengiriman) }}" class="space-y-6">
                @csrf

                <!-- 1. Tanggal Penerimaan Aktual -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-slate-800 text-white text-[9px] mr-1.5">1</span>
                        Tanggal Penerimaan Aktual
                    </label>
                    <div class="relative max-w-sm">
                        <input type="date" name="tanggal_pembaruan"
                               value="{{ old('tanggal_pembaruan', $shipment->penerimaanBarangRecord?->tanggal_terima?->format('Y-m-d') ?? date('Y-m-d')) }}"
                               @readonly($shipment->penerimaanBarangRecord)
                               required class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-emerald-500 focus:border-emerald-500 font-medium">
                    </div>
                    <p class="text-[10px] text-slate-400 mt-1">
                        @if ($shipment->penerimaanBarangRecord)
                            Koreksi jumlah kumulatif memakai tanggal kedatangan yang sama. Kedatangan lain dicatat sebagai pengiriman baru.
                        @else
                            Isi tanggal barang benar-benar tiba di gudang, bukan tanggal saat konfirmasi. Setiap kedatangan dicatat pada pengiriman tersendiri.
                        @endif
                    </p>
                </div>

                <!-- 2. Jumlah dan Kondisi per Produk -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-2">
                        <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-slate-800 text-white text-[9px] mr-1.5">2</span>
                        Jumlah Penerimaan Aktual per Produk
                    </label>
                    <p class="mb-3 text-[10px] text-slate-500">Masukkan jumlah kumulatif yang sudah diterima. Isi 0 jika belum diterima; catat jumlah baik secara terpisah.</p>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full min-w-[560px] text-xs">
                            <thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-3 py-2 text-left">Produk</th>
                                    <th class="px-3 py-2 text-right">Dikirim</th>
                                    <th class="px-3 py-2 text-right">Diterima (Karton)</th>
                                    <th class="px-3 py-2 text-right">Kondisi Baik (Karton)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($shipment->detailPengirimanRecords as $dp)
                                    @php
                                        $penerimaanBaris = $dp->detailPenerimaanRecords->first();
                                        $jumlahDiterimaAwal = (int) old('items.'.$dp->id_detail_pengiriman.'.jumlah_diterima', $penerimaanBaris?->jumlah_diterima ?? $dp->jumlah_dikirim);
                                        $jumlahBaikAwal = (int) old('items.'.$dp->id_detail_pengiriman.'.jumlah_baik', min($penerimaanBaris?->jumlah_baik ?? $jumlahDiterimaAwal, $jumlahDiterimaAwal));
                                    @endphp
                                    <tr x-data="{ diterima: {{ $jumlahDiterimaAwal }}, baik: {{ $jumlahBaikAwal }} }">
                                        <td class="px-3 py-2">
                                            <span class="block font-semibold text-slate-800">{{ $dp->detailPo?->produk?->nama_produk ?? '-' }}</span>
                                            <span class="text-[10px] text-slate-500">{{ $dp->detailPo?->produk?->kode_sku ?? '-' }}</span>
                                            <input type="hidden" name="items[{{ $dp->id_detail_pengiriman }}][id_detail_pengiriman]" value="{{ $dp->id_detail_pengiriman }}">
                                        </td>
                                        <td class="px-3 py-2 text-right font-semibold">{{ number_format($dp->jumlah_dikirim, 0, ',', '.') }}</td>
                                        <td class="px-3 py-2">
                                            <input type="number"
                                                   name="items[{{ $dp->id_detail_pengiriman }}][jumlah_diterima]"
                                                   value="{{ $jumlahDiterimaAwal }}"
                                                   x-model.number="diterima"
                                                   @input="if (Number(baik) > Number(diterima)) { baik = Number(diterima); }"
                                                   min="0"
                                                   max="{{ $dp->jumlah_dikirim }}"
                                                   required
                                                   class="w-28 rounded-lg border-slate-300 py-1.5 text-right text-xs focus:border-emerald-500 focus:ring-emerald-500">
                                        </td>
                                        <td class="px-3 py-2">
                                            <input type="number"
                                                   name="items[{{ $dp->id_detail_pengiriman }}][jumlah_baik]"
                                                   value="{{ $jumlahBaikAwal }}"
                                                   x-model.number="baik"
                                                   min="0"
                                                   :max="diterima"
                                                   required
                                                   class="w-28 rounded-lg border-slate-300 py-1.5 text-right text-xs focus:border-emerald-500 focus:ring-emerald-500">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 3. Catatan Penerimaan -->
                <div x-data="{ count: 0 }">
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-slate-800 text-white text-[9px] mr-1.5">3</span>
                        Catatan Penerimaan
                    </label>
                    <textarea name="keterangan" rows="3" maxlength="250" @input="count = $el.value.length"
                              placeholder="Barang diterima lengkap, segel kontainer utuh. Tidak ditemukan kerusakan saat pembongkaran di gudang."
                              class="w-full text-xs rounded-xl border-slate-300 p-3 focus:ring-emerald-500 focus:border-emerald-500 font-medium"></textarea>
                    <div class="text-right text-[10px] text-slate-400 mt-1">
                        <span x-text="count">0</span> / 250 karakter
                    </div>
                </div>

                <!-- 4. Simpan Penerimaan -->
                <div class="pt-4 border-t border-slate-100 flex items-center gap-3">
                    <button type="submit" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-2">
                        <i class="fa-solid fa-circle-check"></i>
                        Simpan Jumlah Penerimaan
                    </button>
                    <a href="{{ route('monitoring.detail', $shipment->id_pengiriman) }}" class="px-5 py-2.5 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition">
                        Kembali
                    </a>
                </div>
            </form>
        </div>

        <!-- SIDEBAR RINGKASAN & MUATAN (1 COLUMN) -->
        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-5">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Ringkasan Pengiriman</span>
                <div class="flex items-center justify-between mt-1">
                    <h3 class="text-xl font-black text-slate-900">{{ $shipment->nomor_kontainer }}</h3>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $shipment->penerimaanBarangRecord ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700' }}">
                        {{ $shipment->penerimaanBarangRecord ? 'Penerimaan Belum Lengkap' : 'Menunggu Penerimaan' }}
                    </span>
                </div>

                <div class="divide-y divide-slate-100 text-xs mt-4">
                    <div class="py-2.5 flex justify-between">
                        <span class="text-slate-500">No. Pengiriman</span>
                        <span class="font-bold text-slate-800">SHP-{{ date('Y') }}-{{ str_pad($shipment->id_pengiriman, 4, '0', STR_PAD_LEFT) }}</span>
                    </div>
                    <div class="py-2.5 flex justify-between">
                        <span class="text-slate-500">Wilayah Tujuan</span>
                        <span class="font-bold text-slate-800">{{ $shipment->po?->forecast?->distributor?->wilayah?->nama_wilayah ?? '-' }}</span>
                    </div>
                    <div class="py-2.5 flex justify-between">
                        <span class="text-slate-500">ETA</span>
                        <span class="font-bold text-slate-800">{{ \Carbon\Carbon::parse($shipment->eta_terkini)->translatedFormat('D, d M Y') }}</span>
                    </div>
                    <div class="py-2.5 flex justify-between">
                        <span class="text-slate-500">Distributor</span>
                        <span class="font-bold text-slate-800">{{ $shipment->po?->forecast?->distributor?->nama ?? '-' }}</span>
                    </div>
                    <div class="py-2.5 flex justify-between">
                        <span class="text-slate-500">Gudang Tujuan</span>
                        <span class="font-bold text-slate-800 truncate max-w-[160px]" title="{{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}">
                            {{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- MUATAN YANG DITERIMA (Dokumen A3) -->
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-5">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Muatan yang Diterima</span>
                
                <div class="divide-y divide-slate-100 text-xs mt-3">
                    @php $totalMuatanKarton = 0; @endphp
                    @forelse($shipment->detailPengirimanRecords as $dp)
                    @php
                        $karton = (int) $dp->jumlah_dikirim;
                        $totalMuatanKarton += (int) $dp->detailPenerimaanRecords->sum('jumlah_diterima');
                    @endphp
                    <div class="py-2 flex justify-between">
                        <span class="text-slate-700 font-semibold truncate max-w-[170px]">{{ $dp->detailPo?->produk?->nama_produk ?? '-' }}</span>
                        <span class="font-black text-slate-900 shrink-0">{{ number_format($dp->detailPenerimaanRecords->sum('jumlah_diterima'), 0, ',', '.') }} / {{ number_format($karton, 0, ',', '.') }} karton</span>
                    </div>
                    @empty
                    <div class="py-2 flex justify-between">
                        <span class="text-slate-700 font-semibold">Tidak ada detail muatan</span>
                        <span class="font-black text-slate-900">0 karton</span>
                    </div>
                    @endforelse
                    <div class="pt-3 pb-1 flex justify-between border-t-2 border-slate-200 font-black text-sm">
                        <span class="text-slate-800">Total Diterima / Dikirim:</span>
                        <span class="text-emerald-600">{{ number_format($totalMuatanKarton, 0, ',', '.') }} karton</span>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>
@endsection
