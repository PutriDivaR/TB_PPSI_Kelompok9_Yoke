@extends('layouts.app')

@section('title', 'Pembaruan Status Pengiriman')

@section('module_title', 'Modul Monitoring Pengiriman')

@section('content')
<div class="space-y-6">

    @include('layouts.partials.flash')

    @php
        $maxUrutan = (int) $shipment->milestonePengirimanRecords()->max('urutan');
        $isCompleted = $shipment->status === 'Selesai' && $shipment->penerimaan_lengkap;
        $maxUrutan = $isCompleted ? max(7, $maxUrutan) : min(6, $maxUrutan);
        $nextUrutan = $maxUrutan + 1;
        // Tahap 1 s.d. 6 diperbarui oleh Logistik. Tahap 7 (Selesai) eksklusif oleh Distributor.
        $nextStageName = ($nextUrutan <= 6) ? ($milestoneStages[$nextUrutan] ?? null) : null;

        $selesaiMilestone = $shipment->milestonePengirimanRecords()->where('nama_tahap', 'Selesai')->first();
        $tanggalSelesai = $shipment->penerimaanBarangRecord?->tanggal_terima 
            ?? $selesaiMilestone?->tanggal_pembaruan 
            ?? $shipment->updated_at;
        $receiptLines = $shipment->penerimaanBarangRecord?->detailPenerimaanRecordsAsPenerimaan ?? collect();
        $adaKerusakan = $receiptLines->contains(fn ($r) => (int) $r->jumlah_baik < (int) $r->jumlah_diterima);
        if ($receiptLines->isEmpty()) {
            $kondisiSelesai = '-';
            $kondisiBaik = false;
        } elseif (! $adaKerusakan) {
            $kondisiSelesai = 'Diterima Baik';
            $kondisiBaik = true;
        } else {
            $totalRusak = (int) $receiptLines->sum(fn ($r) => max(0, (int) $r->jumlah_diterima - (int) $r->jumlah_baik));
            $kondisiSelesai = "Ada Kerusakan / Kurang Baik ({$totalRusak} karton)";
            $kondisiBaik = false;
        }
        $catatanSelesai = $selesaiMilestone?->keterangan 
            ?? ($shipment->penerimaanBarangRecord ? 'Barang telah diterima dan diverifikasi di gudang distributor.' : 'Pengiriman telah selesai dan diterima di gudang.');
    @endphp

    <!-- TOP HEADER -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-4 lg:p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="text-[10px] font-bold uppercase tracking-wider {{ $isCompleted ? 'text-emerald-600' : 'text-red-600' }} flex items-center gap-1">
                    <i class="fa-solid {{ $isCompleted ? 'fa-circle-check' : 'fa-shield-halved' }}"></i> Modul Monitoring Pengiriman
                </span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold {{ $isCompleted ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700' }}">
                    @if($isCompleted)
                        Status Pengiriman: Selesai
                    @elseif($currentRole === 'logistik')
                        Khusus Tim Logistik Pusat
                    @else
                        Khusus Distributor
                    @endif
                </span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">
                @if($isCompleted)
                    @if($currentRole === 'distributor')
                        Tanda Terima & Berita Acara Penerimaan Barang (GRN)
                    @else
                        Rekapitulasi Penutupan Pengiriman (Delivery Closure)
                    @endif
                @else
                    Pembaruan Status Pengiriman
                @endif
            </h1>
            <p class="text-xs text-slate-500">
                @if($isCompleted)
                    @if($currentRole === 'distributor')
                        Bukti resmi konfirmasi penerimaan fisik kontainer di gudang distributor. Dokumen pengiriman telah selesai.
                    @else
                        Kontainer telah tiba di gudang tujuan dan serah terima telah diverifikasi oleh distributor. Dokumen pengiriman ditutup.
                    @endif
                @else
                    Perbarui status kontainer yang sedang dalam pengiriman, mulai dari barang sampai hingga selesai.
                @endif
            </p>
        </div>
        <div class="flex items-center gap-2">
            @if($isCompleted)
                <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-3.5 py-2 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition">
                    <i class="fa-solid fa-print"></i> Cetak {{ $currentRole === 'distributor' ? 'Tanda Terima' : 'BAST' }}
                </button>
            @endif
            <a href="{{ route('monitoring.detail', $shipment->id_pengiriman) }}" class="inline-flex items-center gap-2 px-4 py-2 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Detail
            </a>
        </div>
    </div>

    <!-- 7-STEP PROGRESS TIMELINE (Dokumen A3) -->
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6 overflow-x-auto">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-bold text-slate-900">Progres Pengiriman</h3>
            <span class="text-xs text-slate-500 font-semibold">
                Kontainer: <strong class="text-slate-900">{{ $shipment->nomor_kontainer }}</strong> &middot; Tj. Priok &rarr; {{ $shipment->po?->forecast?->distributor?->wilayah?->nama_wilayah ?? '-' }}
            </span>
        </div>

        <div class="min-w-[700px] flex items-center justify-between relative mt-6 mb-2">
            <!-- Line Background -->
            <div class="absolute left-6 right-6 top-1/2 -translate-y-1/2 h-1 bg-slate-200 -z-0"></div>
            <div class="absolute left-6 top-1/2 -translate-y-1/2 h-1 bg-emerald-500 -z-0" 
                 style="width: {{ $isCompleted ? 100 : min(100, max(0, ($maxUrutan - 1) / 6 * 100)) }}%;"></div>

            @foreach($milestoneStages as $stepNum => $stepName)
            @php
                $isPassed = $isCompleted ? true : ($stepNum <= $maxUrutan);
                $isCurrent = $isCompleted ? false : ($stepNum === ($maxUrutan + 1));
            @endphp
            <div class="relative z-10 flex flex-col items-center text-center w-28">
                <div class="w-8 h-8 rounded-full flex items-center justify-center font-bold text-xs shadow-sm transition
                    {{ $isPassed ? 'bg-emerald-600 text-white' : ($isCurrent ? 'bg-red-600 text-white ring-4 ring-red-100 animate-pulse' : 'bg-white border-2 border-slate-300 text-slate-400') }}">
                    @if($isPassed)
                        <i class="fa-solid fa-check text-[11px]"></i>
                    @else
                        {{ $stepNum }}
                    @endif
                </div>
                <span class="text-[10px] font-bold mt-2 leading-tight {{ $isPassed ? 'text-slate-900' : ($isCurrent ? 'text-red-600' : 'text-slate-400') }}">
                    {{ $stepName }}
                </span>
            </div>
            @endforeach
        </div>
    </div>

    <!-- MAIN SECTION & SIDEBAR (GRID) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        @if($isCompleted)
            <!-- ==================== TAMPILAN KETIKA PENGIRIMAN TELAH SELESAI ==================== -->
            <div class="lg:col-span-2 space-y-6">

                @if($currentRole === 'distributor')
                    <!-- ==================== MODE DISTRIBUTOR: TANDA TERIMA & BAP (GRN) ==================== -->
                    <!-- Banner Konfirmasi Sukses -->
                    <div class="p-5 bg-emerald-50/80 border border-emerald-200 rounded-xl flex items-start gap-4">
                        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                            <i class="fa-solid fa-boxes-packing text-lg"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="font-extrabold text-sm text-emerald-950">Penerimaan Barang Selesai Terkonfirmasi</h3>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-200/80 text-emerald-900 border border-emerald-300">
                                    Tahapan Sudah Lengkap
                                </span>
                            </div>
                            <p class="text-xs text-emerald-800 mt-1 leading-relaxed">
                                Konfirmasi penerimaan kontainer <strong class="text-emerald-950">{{ $shipment->nomor_kontainer }}</strong> telah berhasil disimpan secara resmi. Seluruh tahapan milestone telah selesai dan stok muatan siap diproses di gudang distributor.
                            </p>
                        </div>
                    </div>

                    <!-- Panel 1: Tanda Terima Barang Elektronik (Electronic GRN) -->
                    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
                        <div class="flex items-center justify-between pb-3.5 mb-5 border-b border-slate-100">
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                    <i class="fa-solid fa-receipt text-emerald-600"></i>
                                    Tanda Terima Barang Elektronik (Electronic GRN)
                                </h3>
                                <p class="text-xs text-slate-500">Bukti serah terima resmi muatan kontainer ke gudang distributor.</p>
                            </div>
                            <span class="text-xs font-black px-2.5 py-1 rounded bg-emerald-100 text-emerald-800">GRN-{{ date('Y') }}-{{ str_pad($shipment->id_pengiriman, 5, '0', STR_PAD_LEFT) }}</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Gudang Penerima</span>
                                <div class="font-bold text-slate-900 text-sm mt-1">{{ $shipment->po?->forecast?->distributor?->nama ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}</div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Waktu Penerimaan Aktual</span>
                                <div class="font-bold text-slate-900 text-sm mt-1">
                                    {{ \Carbon\Carbon::parse($tanggalSelesai)->translatedFormat('d F Y') }}
                                </div>
                                <div class="text-[11px] text-emerald-700 font-semibold mt-0.5 flex items-center gap-1">
                                    <i class="fa-solid fa-clock text-[10px]"></i> Pukul {{ \Carbon\Carbon::parse($tanggalSelesai)->format('H:i') }} WIB &middot; Terkonfirmasi
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Hasil Pengecekan Kondisi</span>
                                <div class="mt-1">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $kondisiBaik ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                        <i class="fa-solid {{ $kondisiBaik ? 'fa-circle-check' : 'fa-triangle-exclamation' }} text-[10px] mr-1"></i>
                                        {{ $kondisiSelesai }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-1">Hasil verifikasi segel kontainer dan fisik karton</div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Nomor Referensi E-PO</span>
                                <div class="font-bold text-slate-900 text-sm mt-1">{{ $shipment->po?->nomor_po ?? '-' }}</div>
                                <div class="text-[11px] text-emerald-700 font-semibold mt-0.5">Tersinkronisasi dengan E-PO</div>
                            </div>
                        </div>

                        <div class="mt-4 p-3.5 rounded-xl bg-slate-100/70 border border-slate-200 text-xs">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block mb-1">Catatan Penerimaan Gudang:</span>
                            <p class="text-slate-700 italic">"{{ $catatanSelesai }}"</p>
                        </div>
                    </div>

                    <!-- Panel 2: Rekonsiliasi & Tindak Lanjut Klaim -->
                    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
                        <div class="flex items-center justify-between pb-3.5 mb-4 border-b border-slate-100">
                            <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                <i class="fa-solid fa-shield-cat text-amber-600"></i>
                                Rekonsiliasi Klaim & Garansi Muatan
                            </h3>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-600">Garansi Pengiriman</span>
                        </div>

                        @if($kondisiBaik)
                            <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900 flex items-center gap-3">
                                <i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>
                                <div>
                                    <span class="font-bold block">Tidak Ada Laporan Kerusakan</span>
                                    <span class="text-[11px] text-emerald-700">Semua muatan tercatat dalam kondisi baik. Pengiriman ini tidak memerlukan proses klaim kerusakan atau retur.</span>
                                </div>
                            </div>
                        @else
                            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                                <div class="flex items-start gap-3">
                                    <i class="fa-solid fa-triangle-exclamation text-amber-600 text-base mt-0.5"></i>
                                    <div>
                                        <span class="font-bold block text-sm">Tercatat Kondisi: {{ $kondisiSelesai }}</span>
                                        <span class="text-xs text-amber-800 mt-1 block">
                                            Karena ditemukan kendala fisik saat penerimaan barang di gudang, Anda dapat membuat pengajuan Berita Acara Kerusakan (BAK) untuk ditindaklanjuti oleh Sales Area Manager (SAM).
                                        </span>
                                        <div class="mt-3">
                                            <a href="{{ route('klaim.distributor.ajukan') }}" class="inline-flex items-center gap-2 px-3.5 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs rounded-lg transition shadow-xs">
                                                <i class="fa-solid fa-file-circle-plus"></i>
                                                <span>Ajukan Klaim Kerusakan / Retur</span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Tombol Navigasi Distributor -->
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <button type="button" onclick="window.print()" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-2">
                            <i class="fa-solid fa-print"></i>
                            <span>Cetak Tanda Terima Barang (GRN)</span>
                        </button>
                        <a href="{{ route('monitoring.detail', $shipment->id_pengiriman) }}" class="px-5 py-2.5 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-2">
                            <i class="fa-solid fa-box-archive"></i>
                            <span>Lihat Detail Muatan Kontainer</span>
                        </a>
                        <a href="{{ route('monitoring.index') }}" class="px-5 py-2.5 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition flex items-center gap-2">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Kembali ke Monitoring Pengiriman</span>
                        </a>
                    </div>
                @else
                    <!-- ==================== MODE LOGISTIK: REKAP PENUTUPAN PENGIRIMAN ==================== -->
                    <!-- Banner Penutupan Sukses -->
                    <div class="p-5 bg-emerald-50/80 border border-emerald-200 rounded-xl flex items-start gap-4">
                        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                            <i class="fa-solid fa-circle-check text-lg"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="font-extrabold text-sm text-emerald-950">Seluruh Tahapan Milestone Telah Selesai</h3>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-200/80 text-emerald-900 border border-emerald-300">
                                    Tahapan Sudah Lengkap
                                </span>
                            </div>
                            <p class="text-xs text-emerald-800 mt-1 leading-relaxed">
                                Kontainer <strong class="text-emerald-950">{{ $shipment->nomor_kontainer }}</strong> telah selesai diserahterimakan dan dikonfirmasi oleh gudang distributor. Seluruh 7 tahapan perjalanan telah tuntas dan berkas pengiriman telah ditutup.
                            </p>
                        </div>
                    </div>

                    <!-- Panel 1: Berita Acara Serah Terima & Verifikasi Gudang -->
                    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
                        <div class="flex items-center justify-between pb-3.5 mb-5 border-b border-slate-100">
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                    <i class="fa-solid fa-file-signature text-emerald-600"></i>
                                    Berita Acara Serah Terima (BAST) & Konfirmasi Distributor
                                </h3>
                                <p class="text-xs text-slate-500">Bukti serah terima fisik barang dari Logistik Pusat kepada Distributor.</p>
                            </div>
                            <span class="text-xs font-black px-2.5 py-1 rounded bg-slate-100 text-slate-700">BAST-{{ date('Y') }}-{{ str_pad($shipment->id_pengiriman, 4, '0', STR_PAD_LEFT) }}</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Pihak Penerima (Distributor)</span>
                                <div class="font-bold text-slate-900 text-sm mt-1">{{ $shipment->po?->forecast?->distributor?->nama ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}</div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Waktu Konfirmasi Selesai</span>
                                <div class="font-bold text-slate-900 text-sm mt-1">
                                    {{ \Carbon\Carbon::parse($tanggalSelesai)->translatedFormat('d F Y') }}
                                </div>
                                <div class="text-[11px] text-emerald-700 font-semibold mt-0.5 flex items-center gap-1">
                                    <i class="fa-solid fa-clock text-[10px]"></i> {{ \Carbon\Carbon::parse($tanggalSelesai)->format('H:i') }} WIB &middot; Terverifikasi
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Kondisi Serah Terima Fisik</span>
                                <div class="mt-1 flex items-center gap-2">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $kondisiBaik ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                        <i class="fa-solid {{ $kondisiBaik ? 'fa-check' : 'fa-triangle-exclamation' }} text-[10px] mr-1"></i>
                                        {{ $kondisiSelesai }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-1">Status verifikasi fisik di area unloading gudang</div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Status Armada & Kontainer</span>
                                <div class="font-bold text-slate-900 text-sm mt-1">Kontainer Released & Selesai</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">Muatan telah dibongkar, armada telah dilepas</div>
                            </div>
                        </div>

                        <div class="mt-4 p-3.5 rounded-xl bg-slate-100/70 border border-slate-200 text-xs">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block mb-1">Catatan Berita Acara Penerimaan:</span>
                            <p class="text-slate-700 italic">"{{ $catatanSelesai }}"</p>
                        </div>
                    </div>

                    <!-- Panel 2: Evaluasi Waktu Pengiriman & SLA -->
                    @php
                        $evalSelesai = $shipment->evaluasi_sla ?? null;
                        $hariLewatEtaSelesai = (int) ($evalSelesai['hari_terlambat_eta'] ?? 0);
                    @endphp
                    <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
                        <div class="flex items-center justify-between pb-3.5 mb-4 border-b border-slate-100">
                            <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                <i class="fa-solid fa-chart-line text-blue-600"></i>
                                Evaluasi Waktu Pengiriman (SLA Logistik)
                            </h3>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200">Standar Siklus {{ $totalCycleSlaDays ?? 30 }} Hari</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                                <span class="text-[10px] text-slate-400 font-bold block uppercase">Tanggal PO Disetujui</span>
                                <span class="font-extrabold text-slate-800 text-sm mt-1 block">
                                    {{ $shipment->po?->tanggal_disetujui ? \Carbon\Carbon::parse($shipment->po->tanggal_disetujui)->translatedFormat('d M Y') : \Carbon\Carbon::parse($shipment->eta_awal)->subDays($totalCycleSlaDays ?? 30)->translatedFormat('d M Y') }}
                                </span>
                                <span class="text-[10px] text-slate-500">Tj. Priok, Jakarta</span>
                            </div>
                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                                <span class="text-[10px] text-slate-400 font-bold block uppercase">Target Estimasi (ETA Awal)</span>
                                <span class="font-extrabold text-slate-800 text-sm mt-1 block">
                                    {{ \Carbon\Carbon::parse($shipment->eta_awal)->translatedFormat('d M Y') }}
                                </span>
                                <span class="text-[10px] text-slate-500">SLA {{ $totalCycleSlaDays ?? 30 }} Hari Kalender</span>
                            </div>
                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                                <span class="text-[10px] text-slate-400 font-bold block uppercase">Aktual Selesai di Gudang</span>
                                <span class="font-extrabold text-slate-800 text-sm mt-1 block">
                                    {{ \Carbon\Carbon::parse($tanggalSelesai)->translatedFormat('d M Y') }}
                                </span>
                                @if($hariLewatEtaSelesai > 0)
                                    <span class="text-[10px] text-red-600 font-bold flex items-center gap-1">
                                        <i class="fa-solid fa-triangle-exclamation"></i> Terlambat +{{ $hariLewatEtaSelesai }} hari dari ETA
                                    </span>
                                @else
                                    <span class="text-[10px] text-emerald-600 font-bold flex items-center gap-1">
                                        <i class="fa-solid fa-circle-check"></i> Tepat Waktu (Sesuai ETA)
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Navigasi Logistik -->
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <button type="button" onclick="window.print()" class="px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-2">
                            <i class="fa-solid fa-print"></i>
                            <span>Cetak Berita Acara Serah Terima (BAST)</span>
                        </button>
                        <a href="{{ route('monitoring.detail', $shipment->id_pengiriman) }}" class="px-5 py-2.5 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-2">
                            <i class="fa-solid fa-list-check"></i>
                            <span>Lihat Detail Operasional Kontainer</span>
                        </a>
                        <a href="{{ route('monitoring.index') }}" class="px-5 py-2.5 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition flex items-center gap-2">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Kembali ke Dashboard Logistik</span>
                        </a>
                    </div>
                @endif

            </div>

            <!-- ==================== SIDEBAR RINGKASAN STATUS SELESAI (1 KOLOM) ==================== -->
            <div class="space-y-6">
                <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Status Penutupan Pengiriman</span>
                    <div class="flex items-center justify-between mt-1">
                        <h3 class="text-xl font-black text-slate-900">{{ $shipment->nomor_kontainer }}</h3>
                        <span class="px-2.5 py-1 rounded-full text-xs font-black bg-emerald-100 text-emerald-800 border border-emerald-200 flex items-center gap-1">
                            <i class="fa-solid fa-check-double text-[10px]"></i>
                            Selesai
                        </span>
                    </div>

                    <div class="divide-y divide-slate-100 text-xs mt-4">
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">No. Pengiriman</span>
                            <span class="font-bold text-slate-800">SHP-{{ date('Y') }}-{{ str_pad($shipment->id_pengiriman, 4, '0', STR_PAD_LEFT) }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Rute</span>
                            <span class="font-bold text-slate-800">Tj. Priok &rarr; {{ $shipment->po?->forecast?->distributor?->wilayah?->nama_wilayah ?? '-' }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Kapal</span>
                            <span class="font-bold text-slate-800">{{ $shipment->nama_vessel ?? '-' }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Waktu Selesai</span>
                            <span class="font-bold text-emerald-700">{{ \Carbon\Carbon::parse($tanggalSelesai)->translatedFormat('d M Y, H:i') }} WIB</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Distributor</span>
                            <span class="font-bold text-slate-800 truncate max-w-[150px]">{{ $shipment->po?->forecast?->distributor?->nama ?? '-' }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Gudang Tujuan</span>
                            <span class="font-bold text-slate-800 truncate max-w-[150px]" title="{{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}">
                                {{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}
                            </span>
                        </div>
                    </div>

                    <div class="mt-4 pt-4 border-t border-slate-100">
                        <div class="flex items-center justify-between text-xs mb-1.5">
                            <span class="font-bold text-slate-700">Tahap Akhir (7 dari 7 Selesai)</span>
                            <span class="font-black text-emerald-600">100%</span>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden">
                            <div class="bg-emerald-500 h-2 rounded-full w-full"></div>
                        </div>
                        <p class="text-[10px] text-slate-400 mt-2">Semua tahapan perjalanan dan serah terima gudang telah selesai secara penuh.</p>
                    </div>
                </div>

                <!-- Box Status Penutupan Dokumen -->
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 text-xs text-slate-600">
                    <div class="font-bold text-slate-800 flex items-center gap-2 mb-1.5">
                        <i class="fa-solid fa-lock text-slate-400"></i>
                        <span>Formulir Status Tertutup</span>
                    </div>
                    <p class="leading-relaxed text-[11px] text-slate-500">
                        Pengiriman ini telah berstatus <strong>Final</strong>. Formulir pembaruan status dinonaktifkan permanen untuk menjaga integritas riwayat perjalanan.
                    </p>
                </div>
            </div>

        @else
            <!-- ==================== TAMPILAN AKTIF KETIKA MASIH DALAM PENGIRIMAN ==================== -->
            <!-- FORM PEMBARUAN (2 COLUMNS) -->
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200/80 shadow-sm p-6">
                <div class="flex items-center justify-between pb-4 mb-6 border-b border-slate-100">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900">Form Pembaruan Status</h2>
                        <p class="text-xs text-slate-500">Lengkapi langkah berikut untuk mencatat kejadian terbaru di lapangan.</p>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-1 rounded bg-slate-100 text-slate-600">5 Langkah</span>
                </div>

                <form method="POST" action="{{ route('monitoring.milestone.store', $shipment->id_pengiriman) }}" class="space-y-6">
                    @csrf

                    <!-- Langkah 1: Pilih Pengiriman / Kontainer -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-slate-800 text-white text-[9px] mr-1.5">1</span>
                            Pengiriman / Kontainer Terpilih
                        </label>
                        <div class="bg-slate-50 rounded-xl border border-slate-200 p-3.5 flex items-center justify-between">
                            <div>
                                <div class="font-extrabold text-sm text-slate-900">{{ $shipment->nomor_kontainer }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    {{ $shipment->nama_vessel ?? '-' }} &middot; Ref: {{ $shipment->po?->nomor_po ?? '-' }}
                                </div>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                {{ $shipment->status }}
                            </span>
                        </div>
                    </div>

                    <!-- Langkah 2: Pilih Milestone Terbaru -->
                    <div x-data="{ selectedMilestone: {{ \Illuminate\Support\Js::from($nextStageName ?? '') }} }">
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-bold text-slate-700">
                                <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-slate-800 text-white text-[9px] mr-1.5">2</span>
                                Pilih Milestone Terbaru
                            </label>
                            @if($nextStageName)
                                <span class="text-[11px] font-bold text-red-600 bg-red-50 border border-red-200 px-2.5 py-0.5 rounded-full flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-red-600 animate-pulse"></span>
                                    Target Berikutnya: {{ $nextStageName }}
                                </span>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($milestoneStages as $sNum => $sName)
                            @php
                                $isPassed = $sNum < $maxUrutan;
                                $isCurrent = $sNum === $maxUrutan;
                                $isNext = $sNum === $nextUrutan && $sNum <= 6;
                                $isLocked = $sNum > $nextUrutan;
                                $isStage7 = $sNum === 7;
                                $isDisabled = $isPassed || $isCurrent || $isLocked || $isStage7;
                            @endphp
                            <label class="relative flex items-center p-3.5 rounded-xl border transition select-none
                                   {{ $isDisabled ? 'opacity-60 bg-slate-100/70 border-slate-200 cursor-not-allowed' : 'cursor-pointer hover:bg-slate-50 border-red-500 bg-red-50/30 ring-2 ring-red-100 shadow-xs' }}">
                                
                                @if($isPassed)
                                    <span class="w-4 h-4 rounded-full bg-emerald-600 text-white flex items-center justify-center text-[9px] mr-3 shrink-0" title="Milestone sudah selesai">
                                        <i class="fa-solid fa-check"></i>
                                    </span>
                                @elseif($isCurrent)
                                    <span class="w-4 h-4 rounded-full bg-slate-400 text-white flex items-center justify-center text-[9px] mr-3 shrink-0" title="Milestone status saat ini">
                                        <i class="fa-solid fa-clock"></i>
                                    </span>
                                @elseif($isStage7)
                                    <span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-700 border border-emerald-300 flex items-center justify-center text-[9px] mr-3 shrink-0" title="Khusus Distributor">
                                        <i class="fa-solid fa-clipboard-check"></i>
                                    </span>
                                @elseif($isNext)
                                    <input type="radio" name="nama_tahap" value="{{ $sName }}" 
                                           @click="selectedMilestone = '{{ $sName }}'"
                                           checked class="text-red-600 focus:ring-red-500 mr-3 shrink-0 cursor-pointer">
                                @else
                                    <span class="w-4 h-4 rounded-full bg-slate-200 text-slate-400 flex items-center justify-center text-[9px] mr-3 shrink-0" title="Tahapan berikutnya terkunci">
                                        <i class="fa-solid fa-lock"></i>
                                    </span>
                                @endif

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="font-bold text-xs {{ $isPassed ? 'text-slate-400 line-through' : ($isNext ? 'text-slate-900 font-black' : ($isCurrent ? 'text-slate-700 font-extrabold' : 'text-slate-400')) }} block">
                                            {{ $sName }}
                                        </span>
                                        @if($isPassed)
                                            <span class="text-[9px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded">
                                                Selesai
                                            </span>
                                        @elseif($isCurrent)
                                            <span class="text-[9px] font-bold text-slate-700 bg-slate-200 px-1.5 py-0.5 rounded">
                                                Status Saat Ini
                                            </span>
                                        @elseif($isStage7)
                                            <span class="text-[9px] font-bold text-emerald-800 bg-emerald-100 border border-emerald-200 px-1.5 py-0.5 rounded">
                                                Khusus Distributor
                                            </span>
                                        @elseif($isNext)
                                            <span class="text-[9px] font-extrabold text-red-700 bg-red-100 border border-red-200 px-1.5 py-0.5 rounded animate-pulse">
                                                Tahap Berikutnya
                                            </span>
                                        @else
                                            <span class="text-[9px] font-medium text-slate-400">
                                                Terkunci
                                            </span>
                                        @endif
                                    </div>
                                    <span class="text-[10px] text-slate-400 block mt-0.5">
                                        @if($isStage7)
                                            Konfirmasi Penerimaan Distributor &middot; SLA {{ $slaConfig[$sNum]['sla_hari'] ?? 3 }} hr
                                        @else
                                            Tahap ke-{{ $sNum }} &middot; SLA maks {{ $slaConfig[$sNum]['sla_hari'] ?? '-' }} hari
                                        @endif
                                    </span>
                                </div>
                            </label>
                            @endforeach
                        </div>

                        @if($nextStageName === 'Muat di Pelabuhan Asal')
                            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                                <p class="sm:col-span-2 text-xs text-amber-900 font-medium">
                                    <i class="fa-solid fa-file-invoice mr-1"></i>
                                    Saat barang berangkat dari pabrik, isi dokumen Sell-In. Tanggalnya mengikuti waktu kejadian di bawah.
                                </p>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Invoice <span class="text-red-500">*</span></label>
                                    <input name="nomor_invoice" maxlength="60" required value="{{ old('nomor_invoice') }}" class="w-full text-xs rounded-lg border-slate-300 bg-white py-2 px-3 focus:ring-red-500 focus:border-red-500" placeholder="Contoh: INV-YFI-2026-001">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor DO <span class="text-red-500">*</span></label>
                                    <input name="nomor_do" maxlength="60" required value="{{ old('nomor_do') }}" class="w-full text-xs rounded-lg border-slate-300 bg-white py-2 px-3 focus:ring-red-500 focus:border-red-500" placeholder="Contoh: DO-YFI-2026-001">
                                </div>
                            </div>
                        @endif

                        @if($maxUrutan == 6)
                            <div class="mt-3 p-4 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 flex items-start gap-3">
                                <i class="fa-solid fa-clock-rotate-left text-amber-600 text-lg mt-0.5"></i>
                                <div>
                                    <span class="font-bold text-sm block">Menunggu Konfirmasi Penerimaan oleh Distributor</span>
                                    <span class="text-xs text-amber-800 mt-1 block">
                                        Barang telah sampai di gudang tujuan (Tahap 6: Barang Sudah Sampai). Tahap 7 (Selesai) akan otomatis tercatat dan siap setelah pihak Distributor menyelesaikan Formulir Konfirmasi Penerimaan Barang.
                                    </span>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Langkah 3: Input Tanggal & Waktu + Revisi ETA -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-slate-800 text-white text-[9px] mr-1.5">3</span>
                            Input Tanggal, Waktu Kejadian &amp; Revisi ETA
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <span class="text-[10px] font-semibold text-slate-500 block mb-1">Tanggal Kejadian</span>
                                <input type="date" name="tanggal_pembaruan" value="{{ old('tanggal_pembaruan', date('Y-m-d')) }}" required
                                       class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                            </div>
                            <div>
                                <span class="text-[10px] font-semibold text-slate-500 block mb-1">Waktu (WIB)</span>
                                <input type="time" name="waktu_pembaruan" value="{{ old('waktu_pembaruan', date('H:i')) }}" required
                                       class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                            </div>
                            <div>
                                <span class="text-[10px] font-semibold text-slate-500 block mb-1">Revisi ETA Terkini (Opsional)</span>
                                <input type="date" name="eta_terkini" value="{{ old('eta_terkini', \Carbon\Carbon::parse($shipment->eta_terkini)->format('Y-m-d')) }}"
                                       min="{{ \Carbon\Carbon::parse($shipment->eta_awal)->format('Y-m-d') }}"
                                       class="w-full text-xs rounded-xl border-slate-300 py-2.5 px-3 focus:ring-red-500 focus:border-red-500 font-medium">
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 mt-1">Isi sesuai waktu kejadian sebenarnya. Jika tanggal kejadian melewati ETA atau SLA tahap, status otomatis ditandai <strong>Terlambat</strong>.</p>
                    </div>

                    <!-- Langkah 4: Tambahkan Catatan -->
                    <div x-data="{ count: 0 }">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-slate-800 text-white text-[9px] mr-1.5">4</span>
                            Tambahkan Catatan Bila Diperlukan
                        </label>
                        <textarea name="keterangan" rows="3" maxlength="250" @input="count = $el.value.length"
                                  placeholder="Contoh: Muatan telah dibongkar dari kapal di pelabuhan tujuan dan mulai diantar via armada darat..."
                                  class="w-full text-xs rounded-xl border-slate-300 p-3 focus:ring-red-500 focus:border-red-500 font-medium"></textarea>
                        <div class="text-right text-[10px] text-slate-400 mt-1">
                            <span x-text="count">0</span> / 250 karakter
                        </div>
                    </div>

                    <!-- Langkah 5: Tombol Simpan -->
                    <div class="pt-4 border-t border-slate-100 flex items-center gap-3">
                        @if($nextStageName)
                            <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-2">
                                <i class="fa-solid fa-floppy-disk text-xs"></i>
                                <span>Simpan Pembaruan Status ({{ $nextStageName }})</span>
                            </button>
                        @elseif($maxUrutan == 6)
                            <button type="button" disabled class="px-6 py-2.5 bg-amber-100 text-amber-800 border border-amber-300 font-bold text-xs rounded-lg cursor-not-allowed flex items-center gap-2">
                                <i class="fa-solid fa-hourglass-half text-xs"></i>
                                <span>Menunggu Konfirmasi Distributor (Tahap 7)</span>
                            </button>
                        @else
                            <button type="button" disabled class="px-6 py-2.5 bg-slate-200 text-slate-400 font-bold text-xs rounded-lg cursor-not-allowed flex items-center gap-2">
                                <i class="fa-solid fa-circle-check text-xs"></i>
                                <span>Tahapan Sudah Lengkap</span>
                            </button>
                        @endif
                        <a href="{{ route('monitoring.detail', $shipment->id_pengiriman) }}" class="px-5 py-2.5 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold text-xs rounded-lg transition">
                            Batal
                        </a>
                    </div>
                </form>
            </div>

            <!-- SIDEBAR RINGKASAN PENGIRIMAN (1 COLUMN) -->
            <div class="space-y-6">
                <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Ringkasan Pengiriman</span>
                    <h3 class="text-xl font-black text-slate-900 mt-1">{{ $shipment->nomor_kontainer }}</h3>

                    <div class="divide-y divide-slate-100 text-xs mt-4">
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">No. Pengiriman</span>
                            <span class="font-bold text-slate-800">SHP-{{ date('Y') }}-{{ str_pad($shipment->id_pengiriman, 4, '0', STR_PAD_LEFT) }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Rute</span>
                            <span class="font-bold text-slate-800">Tj. Priok &rarr; {{ $shipment->po?->forecast?->distributor?->wilayah?->nama_wilayah ?? '-' }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Moda / Ukuran</span>
                            <span class="font-bold text-slate-800">Laut &middot; 40 ft FCL</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">ETA</span>
                            <span class="font-bold text-slate-800">{{ \Carbon\Carbon::parse($shipment->eta_terkini)->translatedFormat('D, d M Y') }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Distributor</span>
                            <span class="font-bold text-slate-800 truncate max-w-[150px]">{{ $shipment->po?->forecast?->distributor?->nama ?? '-' }}</span>
                        </div>
                        <div class="py-2.5 flex justify-between">
                            <span class="text-slate-500">Gudang Tujuan</span>
                            <span class="font-bold text-slate-800 truncate max-w-[150px]" title="{{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}">
                                {{ $shipment->po?->forecast?->distributor?->alamat_gudang ?? '-' }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Box Aturan Status (Dokumen A3) -->
                <div class="bg-blue-50/70 border border-blue-200/80 rounded-xl p-4 text-xs text-blue-900">
                    <div class="font-bold flex items-center gap-2 mb-1.5">
                        <i class="fa-solid fa-circle-info text-blue-600"></i>
                        <span>Alur Status</span>
                    </div>
                    <p class="leading-relaxed text-[11px] text-blue-800/90">
                        Status <strong>Selesai</strong> hanya dapat dicapai setelah status <strong>Barang Sudah Sampai</strong> (Tahap 6) tercatat, melalui <strong>Konfirmasi Penerimaan Barang</strong> oleh pihak Distributor di gudang.
                    </p>
                </div>
            </div>
        @endif

    </div>

</div>
@endsection
