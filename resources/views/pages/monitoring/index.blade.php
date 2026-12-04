@extends('layouts.app')

@section('title', 'Monitoring Pengiriman')

@section('module_title', 'Modul Monitoring Pengiriman')

@section('content')
@php
    $poOptionsPayload = $purchaseOrders->mapWithKeys(fn ($po) => [
        (string) $po->id_po => [
            'eta' => $po->suggested_eta_awal ?? date('Y-m-d', strtotime('+3 days')),
            'total_sisa' => (int) ($po->total_sisa_karton ?? 0),
            'total_po' => (int) ($po->total_po_karton ?? 0),
            'items' => $po->remaining_items ?? [],
        ],
    ])->all();
@endphp
<div class="space-y-6" x-data="{
    showInputModal: false,
    etaAwal: '{{ date('Y-m-d', strtotime('+3 days')) }}',
    etaTerkini: '{{ date('Y-m-d', strtotime('+3 days')) }}',
    selectedPoId: '',
    poCatalog: {{ \Illuminate\Support\Js::from($poOptionsPayload) }},
    selectedPoItems: [],
    selectedPoTotalSisa: 0,
    pilihPo(poId) {
        this.selectedPoId = poId;
        const data = this.poCatalog[String(poId)];
        if (!data) {
            this.selectedPoItems = [];
            this.selectedPoTotalSisa = 0;
            return;
        }
        if (data.eta) {
            this.etaAwal = data.eta;
            this.etaTerkini = data.eta;
        }
        this.selectedPoTotalSisa = Number(data.total_sisa || 0);
        this.alokasiMuatan(2000);
    },
    alokasiMuatan(kapasitasKontainer) {
        const data = this.poCatalog[String(this.selectedPoId)];
        if (!data) return;
        let sisaKapasitas = kapasitasKontainer === null ? Infinity : Number(kapasitasKontainer);
        this.selectedPoItems = (data.items || []).map(item => {
            const sisaItem = Number(item.sisa || 0);
            const kirim = Math.min(sisaItem, Math.max(0, sisaKapasitas));
            sisaKapasitas -= kirim;
            return { ...item, kirim };
        });
    },
    get totalKirimKontainer() {
        return this.selectedPoItems.reduce((sum, item) => sum + Number(item.kirim || 0), 0);
    }
}">

    @include('layouts.partials.flash')

    <!-- TOP HEADER / CONTEXT BAR -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-4 lg:p-5 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center space-x-4">
            <div class="w-12 h-12 bg-red-50 rounded-xl flex items-center justify-center text-slate-700 border border-red-100">
                <i class="fa-solid fa-truck-moving text-xl text-red-600"></i>
            </div>
            <div>
                <div class="flex items-center space-x-2">
                    @if($currentRole === 'logistik')
                        <span class="text-[10px] font-bold uppercase tracking-wider text-red-600">Logistik Pusat</span>
                        <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-slate-100 text-slate-700">LOG-PST-001</span>
                    @elseif($currentRole === 'sam')
                        <span class="text-[10px] font-bold uppercase tracking-wider text-blue-600">Senior Area Manager</span>
                        <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-slate-100 text-slate-700">SAM-SBR-01</span>
                    @else
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Distributor Regional</span>
                        <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-slate-100 text-slate-700">
                            {{ $activeDistributor?->nomor_mou ?? ('DST-REG-' . str_pad($activeDistributor?->id_distributor ?? 1, 3, '0', STR_PAD_LEFT)) }}
                        </span>
                    @endif
                </div>
                <h1 class="text-base lg:text-lg font-extrabold text-slate-900">
                    @if($currentRole === 'logistik')
                        Operasional & Distribusi Logistik Nasional
                    @elseif($currentRole === 'sam')
                        Monitoring Pengiriman Wilayah Sumatera Barat
                    @else
                        {{ $activeDistributor?->nama ?? '-' }}
                    @endif
                </h1>
            </div>
        </div>

        <!-- STEPPER TAHAPAN (Dokumen A3) -->
        <div class="flex items-center space-x-3 text-xs">
            <div class="flex items-center space-x-2 bg-red-50 text-red-700 font-bold px-3 py-1.5 rounded-lg border border-red-200">
                <span class="w-5 h-5 rounded-full bg-red-600 text-white flex items-center justify-center text-[10px]">1</span>
                <span>Monitoring Pengiriman</span>
                <span class="text-[10px] px-1.5 py-0.5 rounded bg-red-200 text-red-800 ml-1">Tahap Aktif</span>
            </div>
            <i class="fa-solid fa-chevron-right text-[10px] text-slate-300"></i>
            <div class="flex items-center space-x-2 text-slate-500 px-2 py-1.5">
                <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-[10px] font-bold">2</span>
                <span>Daftar Kontainer Aktif</span>
            </div>
            <i class="fa-solid fa-chevron-right text-[10px] text-slate-300"></i>
            <div class="flex items-center space-x-2 text-slate-500 px-2 py-1.5">
                <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-[10px] font-bold">3</span>
                <span>Peringatan Keterlambatan</span>
            </div>
        </div>
    </div>

    <!-- STATS CARD SECTION (4 Metric Cards) -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-base font-bold text-slate-900">Ringkasan Status Pengiriman</h2>
                <p class="text-xs text-slate-500">Pemantauan real-time pengiriman kontainer aktif untuk periode berjalan</p>
            </div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                {{ $stats['total_aktif'] }} Kontainer Aktif
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Total Kontainer Aktif -->
            <div class="bg-slate-50/80 rounded-xl border border-slate-200/80 p-4">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Total Kontainer Aktif</span>
                <div class="mt-2 text-3xl font-black text-slate-900">{{ $stats['total_aktif'] }}</div>
                <div class="mt-1 text-xs text-slate-500 font-medium">
                    <span class="font-semibold text-slate-700">{{ $stats['dalam_perjalanan'] }}</span> dalam perjalanan • 
                    <span class="font-semibold text-slate-700">{{ $stats['menunggu_muat'] }}</span> menunggu muat
                </div>
            </div>

            <!-- Kontainer Terlambat -->
            <div class="bg-red-50/50 rounded-xl border border-red-200/80 p-4">
                <span class="text-[10px] font-bold uppercase tracking-wider text-red-600">Kontainer Terlambat</span>
                <div class="mt-2 text-3xl font-black text-red-600">{{ $stats['total_terlambat'] }}</div>
                <div class="mt-1 text-xs text-red-600/90 font-medium flex items-center gap-1">
                    @if($stats['total_terlambat'] > 0)
                        <i class="fa-solid fa-triangle-exclamation text-[10px]"></i>
                        @if(($stats['max_hari_terlambat'] ?? 0) > 0)
                            Maks. {{ $stats['max_hari_terlambat'] }} hari melewati batas ETA / SLA
                        @else
                            Melewati standar waktu pengiriman
                        @endif
                    @else
                        <i class="fa-solid fa-circle-check text-[10px] text-emerald-600"></i>
                        <span class="text-emerald-700">Semua dalam batas ETA &amp; SLA</span>
                    @endif
                </div>
            </div>

            <!-- Volume Pengiriman -->
            <div class="bg-slate-50/80 rounded-xl border border-slate-200/80 p-4">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Volume Pengiriman</span>
                <div class="mt-2 text-3xl font-black text-slate-900">{{ number_format($stats['total_volume'], 0, ',', '.') }}</div>
                <div class="mt-1 text-xs text-slate-500 font-medium">
                    {{ number_format($stats['volume_perjalanan'], 0, ',', '.') }} karton dalam perjalanan
                </div>
            </div>

            <!-- Distributor Aktif / Gudang Tujuan -->
            @if($currentRole === 'distributor')
                <div class="bg-slate-50/80 rounded-xl border border-slate-200/80 p-4">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Gudang Tujuan</span>
                    <div class="mt-2 text-xl font-black text-slate-900 truncate">
                        {{ $activeDistributor?->wilayah?->nama_wilayah ?? 'Gudang Distributor' }}
                    </div>
                    <div class="mt-1 text-xs text-slate-500 font-medium truncate" title="{{ $activeDistributor?->alamat_gudang ?? '-' }}">
                        {{ Str::limit($activeDistributor?->alamat_gudang ?? '-', 38) }}
                    </div>
                </div>
            @else
                <div class="bg-slate-50/80 rounded-xl border border-slate-200/80 p-4">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Distributor Aktif</span>
                    <div class="mt-2 text-3xl font-black text-slate-900">{{ $stats['distributor_aktif'] }}</div>
                    <div class="mt-1 text-xs text-slate-500 font-medium truncate">
                        {{ $stats['distributor_aktif'] }} Cabang Operasional Terhubung
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- DAFTAR KONTAINER AKTIF (TABLE SECTION) -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="text-base font-bold text-slate-900">Daftar Kontainer Aktif</h3>
                <p class="text-xs text-slate-500">Kontainer yang sedang bergerak, menunggu muat, atau memerlukan perhatian</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="text-xs font-bold px-3 py-1.5 rounded-full bg-slate-100 text-slate-700">
                    {{ $shipments->count() }} Kontainer Prioritas
                </span>
                @if($currentRole === 'logistik')
                    <button type="button" @click="showInputModal = true" 
                            class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-sm transition transform hover:-translate-y-0.5">
                        <i class="fa-solid fa-plus-circle text-sm"></i>
                        <span>Input Pengiriman Baru</span>
                    </button>
                @endif
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="p-4 bg-slate-50 border-b border-slate-200/80">
            <form method="GET" action="{{ route('monitoring.index') }}" class="flex flex-wrap items-center gap-3">
                <input type="hidden" name="role" value="{{ $currentRole }}">

                <!-- Filter Distributor (Hanya untuk Logistik dan SAM) -->
                @if($currentRole !== 'distributor')
                <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-slate-600">Distributor:</label>
                    <select name="distributor" onchange="this.form.submit()" class="text-xs rounded-lg border-slate-300 py-1.5 px-3 bg-white font-medium focus:ring-red-500 focus:border-red-500">
                        <option value="semua" {{ $filterDistributor === 'semua' ? 'selected' : '' }}>Semua</option>
                        @foreach($distributorList as $dist)
                            <option value="{{ $dist->id_distributor }}" {{ $filterDistributor == $dist->id_distributor ? 'selected' : '' }}>
                                {{ $dist->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif

                <!-- Filter Status -->
                <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-slate-600">Status:</label>
                    <select name="status" onchange="this.form.submit()" class="text-xs rounded-lg border-slate-300 py-1.5 px-3 bg-white font-medium focus:ring-red-500 focus:border-red-500">
                        <option value="semua" {{ $filterStatus === 'semua' ? 'selected' : '' }}>Semua</option>
                        <option value="Menunggu Muat" {{ $filterStatus === 'Menunggu Muat' ? 'selected' : '' }}>Menunggu Muat</option>
                        <option value="Dalam Perjalanan" {{ $filterStatus === 'Dalam Perjalanan' ? 'selected' : '' }}>Dalam Perjalanan</option>
                        <option value="Terlambat" {{ $filterStatus === 'Terlambat' ? 'selected' : '' }}>Terlambat</option>
                        <option value="Sampai di Gudang" {{ $filterStatus === 'Sampai di Gudang' ? 'selected' : '' }}>Sampai di Gudang</option>
                        <option value="Diterima Sebagian" {{ $filterStatus === 'Diterima Sebagian' ? 'selected' : '' }}>Penerimaan Sebagian</option>
                        <option value="Selesai" {{ $filterStatus === 'Selesai' ? 'selected' : '' }}>Selesai</option>
                    </select>
                </div>

                <!-- Filter Periode -->
                <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-slate-600">Periode:</label>
                    <select name="periode" onchange="this.form.submit()" class="text-xs rounded-lg border-slate-300 py-1.5 px-3 bg-white font-medium focus:ring-red-500 focus:border-red-500">
                        <option value="semua" {{ (!$filterPeriode || $filterPeriode === 'semua') ? 'selected' : '' }}>Semua Periode</option>
                        @foreach($periodeList ?? [] as $periodeVal)
                            <option value="{{ $periodeVal }}" {{ $filterPeriode === $periodeVal ? 'selected' : '' }}>
                                {{ \Carbon\Carbon::createFromFormat('!Y-m', $periodeVal)->translatedFormat('F Y') }}
                            </option>
                        @endforeach
                    </select>
                </div>

                @if(($filterDistributor && $filterDistributor !== 'semua') || ($filterStatus && $filterStatus !== 'semua') || ($filterPeriode && $filterPeriode !== 'semua'))
                <a href="{{ route('monitoring.index') }}" class="text-xs text-red-600 font-semibold hover:underline flex items-center gap-1 ml-auto">
                    <i class="fa-solid fa-rotate-left text-[10px]"></i> Reset Filter
                </a>
                @endif
            </form>
        </div>

        <!-- Table Kontainer -->
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-600">
                <thead class="bg-slate-100/80 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-5">No. Kontainer</th>
                        <th class="py-3.5 px-4">{{ $currentRole === 'distributor' ? 'Gudang Tujuan' : 'Distributor' }}</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4">ETA</th>
                        <th class="py-3.5 px-4">Volume</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/80 font-medium">
                    @forelse($shipments as $shipment)
                    @php
                        $distributorNama = $shipment->po?->forecast?->distributor?->nama ?? '-';
                        $distributorKota = $shipment->po?->forecast?->distributor?->wilayah?->nama_wilayah ?? '-';

                        $volumeKarton = 0;
                        foreach ($shipment->detailPengirimanRecords as $detail) {
                            $volumeKarton += (int) $detail->jumlah_dikirim;
                        }
                    @endphp
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="py-4 px-5">
                            <div class="font-bold text-slate-900 text-sm flex items-center gap-2">
                                <i class="fa-solid fa-box text-slate-400 text-xs"></i>
                                {{ $shipment->nomor_kontainer }}
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                {{ $shipment->nama_vessel ?? '-' }} &middot; Ref: {{ $shipment->po?->nomor_po ?? '-' }}
                            </div>
                        </td>
                        <td class="py-4 px-4">
                            @if($currentRole === 'distributor')
                                <div class="font-semibold text-slate-800">{{ $distributorKota }}</div>
                                <div class="text-[11px] text-slate-400 truncate max-w-xs">{{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}</div>
                            @else
                                <div class="font-semibold text-slate-800">{{ $distributorNama }}</div>
                                <div class="text-[11px] text-slate-400">{{ $distributorKota }}</div>
                            @endif
                        </td>
                        <td class="py-4 px-4">
                            @php
                                $eval = $shipment->evaluasi_sla ?? null;
                                $isLateEffective = $shipment->status === 'Terlambat' || ($eval['is_terlambat'] ?? false);
                                $overdueDays = max((int) ($eval['hari_terlambat_eta'] ?? 0), (int) ($eval['hari_lewat_sla_berjalan'] ?? 0));
                            @endphp
                            @if($isLateEffective)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-red-50 text-red-700 border border-red-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-red-600"></span>
                                    Terlambat
                                </span>
                                @if($overdueDays > 0)
                                    <div class="text-[10px] text-red-600 font-semibold mt-1">+{{ $overdueDays }} hr lewat batas</div>
                                @endif
                            @elseif($shipment->status === 'Dalam Perjalanan')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                    Dalam Perjalanan
                                </span>
                            @elseif($shipment->status === 'Menunggu Muat')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    Menunggu Muat
                                </span>
                            @elseif($shipment->status === 'Selesai')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                    <i class="fa-solid fa-check-double text-[10px]"></i>
                                    Selesai
                                </span>
                            @elseif($shipment->status === 'Diterima Sebagian')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                    <i class="fa-solid fa-box-open text-[10px]"></i>
                                    Penerimaan Sebagian
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                    {{ $shipment->status }}
                                </span>
                            @endif
                        </td>
                        <td class="py-4 px-4">
                            <div class="font-semibold text-slate-800">
                                {{ \Carbon\Carbon::parse($shipment->eta_terkini)->translatedFormat('d M Y') }}
                            </div>
                            @if($shipment->eta_terkini != $shipment->eta_awal)
                                <div class="text-[10px] text-red-500 font-medium">Revisi dari {{ \Carbon\Carbon::parse($shipment->eta_awal)->format('d/m') }}</div>
                            @elseif($isLateEffective && ($eval['tahap_berisiko'] ?? null))
                                <div class="text-[10px] text-red-500 font-medium truncate max-w-[140px]">Lewat SLA: {{ $eval['tahap_berisiko'] }}</div>
                            @endif
                        </td>
                        <td class="py-4 px-4 font-semibold text-slate-800">
                            {{ number_format($volumeKarton, 0, ',', '.') }} karton
                        </td>
                        <td class="py-4 px-5 text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                <!-- Tombol Update Status (Khusus Logistik Pusat) -->
                                @if($currentRole === 'logistik')
                                    <a href="{{ route('monitoring.update', $shipment->id_pengiriman) }}" 
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white font-bold text-xs rounded-lg transition shadow-sm">
                                        <i class="fa-solid fa-truck-fast text-[11px]"></i>
                                        Update Status Kontainer
                                    </a>
                                @endif

                                <!-- Tombol Konfirmasi Penerimaan (Khusus Distributor jika sudah sampai gudang dan belum lengkap) -->
                                @if($currentRole === 'distributor' && ($shipment->sudah_tiba ?? false) && $shipment->status !== 'Selesai' && !($shipment->penerimaan_lengkap ?? false))
                                    <a href="{{ route('monitoring.konfirmasi', $shipment->id_pengiriman) }}" 
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition shadow-sm">
                                        <i class="fa-solid fa-clipboard-check text-[11px]"></i>
                                        {{ $shipment->penerimaanBarangRecord ? 'Perbarui Penerimaan' : 'Konfirmasi Terima' }}
                                    </a>
                                @endif

                                <!-- Tombol Lihat Detail (Semua Aktor) -->
                                <a href="{{ route('monitoring.detail', $shipment->id_pengiriman) }}" 
                                   class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs transition">
                                    <span>Lihat Detail</span>
                                    <i class="fa-solid fa-arrow-right text-[10px] text-slate-400"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-12 text-center text-slate-400">
                            <i class="fa-solid fa-box-open text-4xl mb-3 text-slate-300"></i>
                            <p class="font-semibold text-sm">Tidak ada kontainer pengiriman yang sesuai filter.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ETA & PERINGATAN KETERLAMBATAN SECTION (Dokumen A3) -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="text-base font-bold text-slate-900">ETA & Peringatan Keterlambatan</h3>
                <p class="text-xs text-slate-500">Pantau kontainer yang berisiko keterlambatan dan tindak lanjut segera</p>
            </div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-red-50 text-red-700 border border-red-200">
                <span class="w-2 h-2 rounded-full bg-red-600 animate-ping"></span>
                {{ $delayedContainers->count() }} Kontainer Berisiko
            </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($delayedContainers as $delayed)
            @php
                $distName = $delayed->po?->forecast?->distributor?->nama ?? '-';
                $destKota = $delayed->po?->forecast?->distributor?->wilayah?->nama_wilayah ?? '-';
                $rute = "Tj. Priok (JKT) &rarr; {$destKota}";
                $evalAlert = $delayed->evaluasi_sla ?? null;
                $keteranganAlert = $evalAlert['ringkasan_alasan']
                    ?? $delayed->milestonePengirimanRecords->last()?->keterangan
                    ?? 'Terdapat penyesuaian lead time perjalanan.';
                $badgeAlert = ($evalAlert['is_terlambat'] ?? false) ? 'Terlambat' : 'Berisiko Terlambat';
            @endphp
            <div class="border border-red-200 rounded-xl p-5 bg-gradient-to-br from-red-50/40 via-white to-white shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between">
                        <div>
                            <span class="text-base font-black text-slate-900">{{ $delayed->nomor_kontainer }}</span>
                            <div class="text-xs text-slate-500 font-medium mt-0.5">
                                Rute: {!! $rute !!} &middot; <span class="font-semibold text-slate-700">{{ $distName }}</span>
                            </div>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold {{ $badgeAlert === 'Terlambat' ? 'bg-red-600 text-white' : 'bg-amber-100 text-amber-800 border border-amber-300' }}">
                            {{ $badgeAlert }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-4 my-4 py-3 border-y border-slate-100">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">ETA Awal</span>
                            <div class="text-sm font-bold text-slate-600 mt-0.5">
                                {{ \Carbon\Carbon::parse($delayed->eta_awal)->translatedFormat('d F Y') }}
                            </div>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-red-600">ETA Revisi</span>
                            <div class="text-sm font-extrabold text-red-600 mt-0.5">
                                {{ \Carbon\Carbon::parse($delayed->eta_terkini)->translatedFormat('d F Y') }}
                            </div>
                        </div>
                    </div>

                    <!-- Alert Box Keterangan -->
                    <div class="bg-red-50/90 border border-red-200/80 rounded-lg p-3 text-xs text-red-800 flex items-start gap-2.5">
                        <i class="fa-solid fa-circle-exclamation text-red-600 mt-0.5"></i>
                        <span class="leading-relaxed">{{ $keteranganAlert }}</span>
                    </div>
                </div>

                <div class="mt-4 pt-3 flex items-center justify-between">
                    <span class="text-[11px] text-slate-400 font-medium">
                        Kapal: {{ $delayed->nama_vessel ?? '-' }}
                    </span>
                    <a href="{{ route('monitoring.detail', $delayed->id_pengiriman) }}" class="text-xs font-bold text-red-600 hover:text-red-700 flex items-center gap-1">
                        <span>Pantau Perjalanan</span>
                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </a>
                </div>
            </div>
            @empty
            <div class="col-span-2 py-8 text-center text-slate-400">
                <i class="fa-solid fa-circle-check text-3xl text-emerald-500 mb-2"></i>
                <p class="font-semibold text-sm text-slate-700">Semua pengiriman berjalan tepat waktu sesuai jadwal ETA.</p>
            </div>
            @endforelse
        </div>
    </div>

    <!-- MODAL INPUT PENGIRIMAN BARU (KHUSUS LOGISTIK PUSAT) -->
    @if($currentRole === 'logistik')
    <div x-show="showInputModal" 
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         style="display: none;">
        
        <div @click.away="showInputModal = false" 
             x-show="showInputModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[90vh] overflow-y-auto my-8">
            
            <div class="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/50 sticky top-0 z-10 backdrop-blur-xs">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-red-100 text-red-600 flex items-center justify-center font-bold">
                        <i class="fa-solid fa-ship text-base"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">Input Pengiriman Kontainer Baru</h3>
                        <p class="text-xs text-slate-500">Daftarkan nomor kontainer, alokasi muatan karton per SKU, dan jadwal ETA</p>
                    </div>
                </div>
                <button type="button" @click="showInputModal = false" class="text-slate-400 hover:text-slate-600 w-8 h-8 rounded-lg flex items-center justify-center">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('monitoring.store') }}" class="p-6 space-y-4">
                @csrf

                <!-- Pilih E-PO -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Pilih Purchase Order (E-PO) Terverifikasi <span class="text-red-500">*</span>
                    </label>
                    @if($purchaseOrders->isNotEmpty())
                        <select name="id_po" required
                                @change="pilihPo($event.target.value)"
                                class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                            <option value="">-- Pilih Nomor E-PO --</option>
                            @foreach($purchaseOrders as $po)
                                <option value="{{ $po->id_po }}">
                                    {{ $po->nomor_po }} &middot; {{ $po->forecast?->distributor?->nama ?? 'Distributor' }} &middot; Sisa {{ number_format($po->total_sisa_karton ?? 0, 0, ',', '.') }} karton (Target {{ $tanggalEpo($po->forecast?->periode, 'F Y') }})
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-slate-500">Hanya menampilkan E-PO Disetujui yang masih memiliki sisa karton belum dikirim.</p>
                    @else
                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800 flex items-center gap-2">
                            <i class="fa-solid fa-circle-info text-amber-600"></i>
                            <span>Seluruh E-PO yang disetujui sudah habis dikirim ke kontainer.</span>
                        </div>
                    @endif
                </div>

                <!-- Alokasi Muatan Karton per SKU (Opsi 1) -->
                <div x-show="selectedPoItems.length > 0" x-cloak class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="text-xs font-bold text-slate-800 block">Alokasi Muatan Kontainer Ini</span>
                            <span class="text-[10px] text-slate-500">Standar kapasitas 1 kontainer = 2.000 karton. Sisa PO otomatis tersedia untuk kontainer berikutnya.</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="alokasiMuatan(2000)" class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 text-[10px] font-bold text-slate-700 hover:bg-slate-100">
                                1 Kontainer (2.000)
                            </button>
                            <button type="button" x-show="selectedPoTotalSisa > 2000" @click="alokasiMuatan(null)" class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 text-[10px] font-bold text-slate-700 hover:bg-slate-100">
                                Isi Semua Sisa
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-100/80 text-[10px] uppercase text-slate-500">
                                <tr>
                                    <th class="px-3 py-2 text-left">Produk</th>
                                    <th class="px-3 py-2 text-right">Sisa PO</th>
                                    <th class="px-3 py-2 text-right">Kirim Kontainer Ini (Karton)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(item, idx) in selectedPoItems" :key="item.id_detail_po">
                                    <tr>
                                        <td class="px-3 py-2">
                                            <span class="font-bold text-slate-800 block" x-text="item.nama_produk"></span>
                                            <span class="text-[10px] font-mono text-slate-400" x-text="item.kode_sku"></span>
                                            <input type="hidden" :name="'items[' + idx + '][id_detail_po]'" :value="item.id_detail_po">
                                        </td>
                                        <td class="px-3 py-2 text-right font-semibold text-slate-600">
                                            <span x-text="Number(item.sisa).toLocaleString('id-ID')"></span> ktn
                                        </td>
                                        <td class="px-3 py-2 text-right">
                                            <input type="number"
                                                   :name="'items[' + idx + '][jumlah_dikirim]'"
                                                   x-model.number="item.kirim"
                                                   min="0"
                                                   :max="item.sisa"
                                                   required
                                                   class="w-28 rounded-lg border-slate-300 py-1.5 px-2 text-right text-xs font-bold focus:border-red-500 focus:ring-red-500">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-between text-[11px] pt-1">
                        <span class="text-slate-600">
                            Total muatan kontainer ini:
                            <strong class="text-slate-900" x-text="totalKirimKontainer.toLocaleString('id-ID') + ' karton'"></strong>
                        </span>
                        <span class="font-semibold"
                              :class="(selectedPoTotalSisa - totalKirimKontainer) > 0 ? 'text-amber-700' : 'text-emerald-700'"
                              x-text="(selectedPoTotalSisa - totalKirimKontainer) > 0 ? ('Sisa setelah dikirim: ' + (selectedPoTotalSisa - totalKirimKontainer).toLocaleString('id-ID') + ' karton') : 'PO akan langsung tuntas (Sisa 0)'">
                        </span>
                    </div>
                </div>

                <!-- Nomor Kontainer & Nama Vessel -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nomor Kontainer <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="nomor_kontainer" required placeholder="Contoh: CNTR-2026-025" 
                               class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium uppercase font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Armada / Feeder Vessel
                        </label>
                        <input type="text" name="nama_vessel" placeholder="Contoh: MV Meratus Sabang V.14" 
                               class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                    </div>
                </div>

                <!-- ETA Awal & ETA Terkini -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Estimasi Tiba (ETA Awal) <span class="text-red-500">*</span>
                        </label>
                        <input type="date" name="eta_awal" x-model="etaAwal" @change="etaTerkini = etaAwal" required 
                               class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                        <p class="mt-1 text-[10px] text-slate-500">Tanggal ETA awal harus berada dalam bulan target Forecast PO.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            ETA Terkini (Revisi)
                        </label>
                        <input type="date" name="eta_terkini" x-model="etaTerkini" 
                               class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                    </div>
                </div>

                <!-- Status Awal -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Status Awal Pengiriman <span class="text-red-500">*</span>
                    </label>
                    <select name="status" required class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                        <option value="Menunggu Muat">Menunggu Muat (Stuffing Pabrik & Dokumen Booking)</option>
                        <option value="Dalam Perjalanan">Dalam Perjalanan (Pelayaran Aktif)</option>
                    </select>
                </div>

                <!-- Catatan / Keterangan Milestone 1 -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Catatan Milestone 1 (Booking Dikonfirmasi)
                    </label>
                    <textarea name="keterangan" rows="2" placeholder="Catatan jadwal muat, kapal, atau kondisi stuffing..." 
                              class="w-full text-xs rounded-xl border-slate-300 p-3 focus:ring-red-500 focus:border-red-500 font-medium"></textarea>
                </div>

                <!-- Footer Buttons -->
                <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                    <button type="button" @click="showInputModal = false" class="px-4 py-2.5 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition">
                        Batal
                    </button>
                    <button type="submit" @disabled($purchaseOrders->isEmpty())
                            class="px-5 py-2.5 {{ $purchaseOrders->isEmpty() ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-red-600 hover:bg-red-700 text-white' }} font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-2">
                        <i class="fa-solid fa-paper-plane text-xs"></i>
                        <span>Simpan & Daftarkan Kontainer</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
