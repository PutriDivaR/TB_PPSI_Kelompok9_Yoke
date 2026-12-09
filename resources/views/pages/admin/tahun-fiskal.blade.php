@extends('layouts.app')

@section('title', 'Periode Tahun Fiskal')
@section('module_title', 'Portal Admin')

@section('content')
<div x-data="{
    showForm: new URLSearchParams(window.location.search).get('openForm') === '1' || @json($errors->has('tahun_mulai') || ($errors->has('target_tahunan') && old('tahun_mulai') !== null)),
    inputTahunMulai: @js((int) old('tahun_mulai', now()->month >= 10 ? now()->year + 1 : now()->year)),
    get calculatedRentang() {
        const y = parseInt(this.inputTahunMulai) || 2028;
        return `1 Oktober ${y} – 30 September ${y + 1} (${y}/${y + 1})`;
    },
    get calculatedSemester1() {
        const y = parseInt(this.inputTahunMulai) || 2028;
        return `1 Okt ${y} – 31 Mar ${y + 1}`;
    },
    get calculatedSemester2() {
        const y = parseInt(this.inputTahunMulai) || 2028;
        return `1 Apr ${y + 1} – 30 Sep ${y + 1}`;
    },
    showActivateModal: false,
    activateTarget: {
        id: null,
        label: '',
        rentang: '',
        actionUrl: ''
    },
    confirmActivate(id, label, rentang, actionUrl) {
        this.activateTarget = { id, label, rentang, actionUrl };
        this.showActivateModal = true;
    },
    showTargetModal: false,
    targetForm: {
        label: '',
        actionUrl: '',
        target_tahunan: '',
        persen_seasonal: 85
    },
    openTargetModal(label, actionUrl, targetTahunan, persenSeasonal) {
        this.targetForm = {
            label,
            actionUrl,
            target_tahunan: targetTahunan || '',
            persen_seasonal: persenSeasonal || 85
        };
        this.showTargetModal = true;
    }
}" class="space-y-6">
    @include('layouts.partials.flash')

    {{-- Page Header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-widest">MASTER DATA &middot; PERENCANAAN SEMESTER &amp; LATEST ESTIMATE</div>
            <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight mt-1">Periode Tahun Fiskal</h1>
            <p class="text-sm text-slate-500 font-normal mt-1">
                Siklus 1 Oktober &ndash; 30 September dibagi menjadi <b>Semester 1 (Seasonal Time)</b> dan <b>Semester 2 (Reguler / Latest Estimate)</b> untuk memantau capaian target tahunan terhadap realisasi penjualan aktual.
            </p>
        </div>

        <button x-show="!showForm"
                @click="showForm = true"
                type="button"
                class="bg-red-600 hover:bg-red-700 text-white font-semibold px-4 py-2.5 rounded-xl text-xs shadow-xs transition flex items-center space-x-2 cursor-pointer">
            <i class="fa-solid fa-plus text-[11px]"></i>
            <span>Buat periode</span>
        </button>
    </div>

    {{-- Panduan Siklus Semester (Acuan Fleksibel) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="rounded-2xl border border-red-200 bg-red-50/60 p-4 flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl bg-red-600 text-white flex items-center justify-center shrink-0 text-xs font-bold">S1</div>
            <div class="text-xs">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-slate-900">Semester 1 &middot; Seasonal Time (Oktober &ndash; Maret)</span>
                    <span class="rounded bg-red-600 px-2 py-0.5 text-[10px] font-bold text-white">Acuan 80% &ndash; 90%</span>
                </div>
                <p class="text-slate-600 mt-1 leading-relaxed">
                    Momen hari besar (Natal, Tahun Baru, Imlek, hingga pra-Puasa). Persentase 80%&ndash;90% dipakai sebagai <b>acuan perencanaan</b>; bila target tahunan sudah terpenuhi pada fase ini, sisa target menjadi 0.
                </p>
            </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl bg-[#0B132B] text-white flex items-center justify-center shrink-0 text-xs font-bold">S2</div>
            <div class="text-xs">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-slate-900">Semester 2 &middot; Reguler / Latest Estimate (April &ndash; September)</span>
                    <span class="rounded bg-slate-800 px-2 py-0.5 text-[10px] font-bold text-white">Acuan 10% &ndash; 20% / Buffer</span>
                </div>
                <p class="text-slate-600 mt-1 leading-relaxed">
                    Sisa target (<code>Target Tahunan &minus; Realisasi S1</code>) didistribusikan ke bulan reguler dan diperbarui dinamis mengikuti realisasi bulanan. Bila target tahunan sudah tercapai, order dipertimbangkan untuk <b>buffer stock</b> (min. 1 kontainer = 2.000 karton).
                </p>
            </div>
        </div>
    </div>

    {{-- Form Periode Baru --}}
    <div x-cloak x-show="showForm"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="bg-white rounded-2xl p-6 border-2 border-red-500 shadow-sm">

        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-bold text-slate-900">Periode tahun fiskal baru (draf)</h2>
            <button type="button" @click="showForm = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form action="{{ route('admin.tahun-fiskal.store') }}" method="POST" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-start">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        TAHUN MULAI <span class="text-red-500">*</span>
                    </label>
                    <input type="number"
                           name="tahun_mulai"
                           x-model.number="inputTahunMulai"
                           min="2020"
                           max="2050"
                           required
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-red-500">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        Rentang otomatis
                    </label>
                    <div class="bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs font-semibold text-slate-800"
                         x-text="calculatedRentang">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        TARGET TAHUNAN (KARTON)
                    </label>
                    <input type="number"
                           name="target_tahunan"
                           value="{{ old('target_tahunan') }}"
                           min="1"
                           step="1"
                           placeholder="Contoh: 100000"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-red-500">
                    <p class="text-[10px] text-slate-400 mt-1">Opsional; dapat diisi/diubah nanti.</p>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        ACUAN SEASONAL S1 (%)
                    </label>
                    <input type="number"
                           name="persen_seasonal"
                           value="{{ old('persen_seasonal', 85) }}"
                           min="1"
                           max="99"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-red-500">
                    <p class="text-[10px] text-slate-400 mt-1">Acuan perencanaan 80%–90% (fleksibel).</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                <div class="rounded-xl bg-red-50/70 border border-red-100 px-4 py-2.5">
                    <span class="font-bold text-red-700">Semester 1 (Seasonal Time):</span>
                    <span class="text-slate-700 ml-1" x-text="calculatedSemester1"></span>
                </div>
                <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-2.5">
                    <span class="font-bold text-slate-800">Semester 2 (Reguler / Latest Estimate):</span>
                    <span class="text-slate-700 ml-1" x-text="calculatedSemester2"></span>
                </div>
            </div>

            <div class="pt-2 flex items-center space-x-2">
                <button type="submit"
                        class="bg-red-600 hover:bg-red-700 text-white font-semibold px-6 py-2 rounded-xl text-xs shadow-xs transition cursor-pointer">
                    Simpan sebagai draf
                </button>
                <button type="button"
                        @click="showForm = false"
                        class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold px-6 py-2 rounded-xl text-xs transition cursor-pointer">
                    Batal
                </button>
            </div>
        </form>
    </div>

    {{-- Top Card: Periode Berjalan --}}
    @php
        $activePeriod = $fiscalPeriods->firstWhere('status', 'Aktif');
        $focusPeriod = $fiscalPeriods->firstWhere('id_tahun_fiskal', request()->integer('fokus'))
            ?? $activePeriod
            ?? $fiscalPeriods->first();
        $focusRingkasan = $focusPeriod ? ($ringkasanPerFiskal[$focusPeriod->id_tahun_fiskal] ?? null) : null;
        $semesterAktif = $activePeriod ? $activePeriod->semesterUntukTanggal(now()) : null;
    @endphp
    <div class="bg-white rounded-2xl p-6 border border-slate-200/90 shadow-2xs space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">PERIODE BERJALAN</span>
                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $faseBerjalan['semester'] === 1 ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                        Fase Kalender Saat Ini: {{ $faseBerjalan['nama_singkat'] }}
                    </span>
                </div>
                <div class="text-3xl font-black text-slate-900 tracking-tight mt-1">
                    @if($activePeriod)
                        {{ $activePeriod->label }}
                    @else
                        Belum Ada Periode Aktif
                    @endif
                </div>
                <div class="text-xs text-slate-500 mt-0.5">
                    @if($activePeriod)
                        {{ $activePeriod->tanggal_mulai->translatedFormat('d F Y') }} &ndash; {{ $activePeriod->tanggal_selesai->translatedFormat('d F Y') }}
                        @if($semesterAktif)
                            &middot; Berada pada <b>Semester {{ $semesterAktif }}</b>
                        @endif
                    @else
                        Silakan buat atau pilih periode di bawah dan klik "Aktifkan periode" saat tanggal mulai telah tiba.
                    @endif
                </div>
            </div>

            @if($activePeriod)
                @php
                    $daysPassed = now()->startOfDay()->greaterThan($activePeriod->tanggal_mulai)
                        ? (int) $activePeriod->tanggal_mulai->diffInDays(now()->startOfDay())
                        : 0;
                    $totalDays = max(1, (int) $activePeriod->tanggal_mulai->diffInDays($activePeriod->tanggal_selesai));
                    $percentage = min(round(($daysPassed / $totalDays) * 100, 1), 100);
                @endphp
                <div class="sm:text-right">
                    <div class="text-3xl font-black text-slate-900">{{ $percentage }}%</div>
                    <div class="text-xs text-slate-500 mt-0.5">hari ke-{{ min($daysPassed, $totalDays) }} dari {{ $totalDays }}</div>
                </div>
            @endif
        </div>

        @if($activePeriod)
            <div>
                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden relative">
                    <div class="bg-red-600 h-2.5 rounded-full transition-all duration-500" style="width: {{ $percentage }}%;"></div>
                    <div class="absolute inset-y-0 left-1/2 w-0.5 bg-slate-900/40" title="Batas Semester 1 (31 Mar) & Semester 2 (1 Apr)"></div>
                </div>
                <div class="flex justify-between text-[10px] font-semibold text-slate-500 mt-1.5">
                    <span>Semester 1 &middot; Seasonal Time (Okt &ndash; Mar)</span>
                    <span>Semester 2 &middot; Reguler / Latest Estimate (Apr &ndash; Sep)</span>
                </div>
            </div>
        @endif
    </div>

    {{-- PERENCANAAN TARGET TAHUNAN & LATEST ESTIMATE SEMESTER 2 (DATA AKTUAL) --}}
    @if($focusPeriod && $focusRingkasan)
        @php
            $plan = $focusRingkasan['perencanaan'];
            $s1Sem = $focusRingkasan['semester_1'];
            $s2Sem = $focusRingkasan['semester_2'];
            $target = $plan['target_tahunan'];
        @endphp
        <div class="bg-white rounded-2xl p-6 border border-slate-200/90 shadow-2xs space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-red-600">
                        PERENCANAAN TARGET &amp; LATEST ESTIMATE &middot; FY {{ $focusPeriod->label }} ({{ $focusPeriod->status ?? 'Draf' }})
                    </div>
                    <h2 class="text-lg font-extrabold text-slate-900 mt-0.5">
                        Evaluasi Realisasi Semester 1 &amp; Distribusi Bulanan Semester 2
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Perhitungan menggunakan data aktual
                        <b>{{ $basisRealisasi === 'sell_in' ? 'Sell-In (pengiriman pabrik)' : 'Sell-Out (penjualan distributor)' }}</b>
                        dan terhubung langsung ke Forecast &amp; E-PO.
                    </p>
                </div>

                <div class="flex flex-wrap items-end gap-2">
                    <form method="GET" action="{{ route('admin.tahun-fiskal') }}" class="flex flex-wrap items-end gap-2 text-xs">
                        @if($fiscalPeriods->count() > 1)
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Periode Evaluasi</label>
                                <select name="fokus" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
                                    @foreach($fiscalPeriods as $fp)
                                        <option value="{{ $fp->id_tahun_fiskal }}" @selected($fp->id_tahun_fiskal === $focusPeriod->id_tahun_fiskal)>
                                            {{ $fp->label }} ({{ $fp->status ?? 'Draf' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Sumber Realisasi</label>
                            <select name="basis" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
                                <option value="sell_out" @selected($basisRealisasi === 'sell_out')>Sell-Out (Penjualan Cabang)</option>
                                <option value="sell_in" @selected($basisRealisasi === 'sell_in')>Sell-In (Pengiriman Pabrik)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Bulan Acuan Hitung LE</label>
                            <input type="month" name="acuan" value="{{ $acuanTanggal->format('Y-m') }}" onchange="this.form.submit()"
                                   class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
                        </div>
                    </form>

                    @if($focusPeriod->status !== 'Selesai')
                        <button type="button"
                                @click="openTargetModal('{{ $focusPeriod->label }}', '{{ route('admin.tahun-fiskal.update-target', $focusPeriod) }}', '{{ $focusPeriod->target_tahunan }}', '{{ $focusPeriod->acuanPersenSeasonal() }}')"
                                class="rounded-lg bg-[#0B132B] hover:bg-slate-900 text-white font-semibold px-3 py-1.5 text-xs transition cursor-pointer">
                            <i class="fa-solid fa-bullseye mr-1"></i>
                            {{ $target ? 'Ubah Target Tahunan' : 'Tetapkan Target Tahunan' }}
                        </button>
                    @endif
                </div>
            </div>

            {{-- 4 KPI Target vs Realisasi --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Target Penjualan Tahunan</p>
                    <p class="text-2xl font-black text-slate-900 mt-1">
                        {{ $target !== null ? number_format($target, 0, ',', '.') : 'Belum Diatur' }}
                        @if($target !== null)<span class="text-xs font-semibold text-slate-500">krt</span>@endif
                    </p>
                    <p class="text-[11px] text-slate-500 mt-1">
                        @if($target !== null)
                            Acuan: S1 {{ $plan['persen_seasonal_acuan'] }}% ({{ number_format($plan['target_acuan_seasonal'], 0, ',', '.') }}) &middot; S2 {{ $plan['persen_reguler_acuan'] }}%
                        @else
                            Klik "Tetapkan Target Tahunan" untuk menghitung Latest Estimate.
                        @endif
                    </p>
                </div>

                <div class="rounded-xl border border-red-200/80 bg-red-50/40 p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-red-700">Realisasi Semester 1 (Okt–Mar)</p>
                    <p class="text-2xl font-black text-slate-900 mt-1">
                        {{ number_format($plan['realisasi_s1'], 0, ',', '.') }}
                        <span class="text-xs font-semibold text-slate-500">krt</span>
                    </p>
                    <p class="text-[11px] text-slate-600 mt-1">
                        @if($plan['persen_capaian_s1'] !== null)
                            Capaian <b>{{ $plan['persen_capaian_s1'] }}%</b> dari target tahunan
                        @else
                            Forecast disetujui S1: {{ number_format($s1Sem['forecast_disetujui'], 0, ',', '.') }} krt
                        @endif
                    </p>
                </div>

                <div class="rounded-xl border p-4 {{ $plan['target_tahunan_tercapai'] ? 'border-emerald-300 bg-emerald-50/70' : 'border-slate-200 bg-white' }}">
                    <p class="text-[10px] font-bold uppercase tracking-wider {{ $plan['target_tahunan_tercapai'] ? 'text-emerald-700' : 'text-slate-500' }}">
                        Sisa Target Saat Ini
                    </p>
                    <p class="text-2xl font-black {{ $plan['target_tahunan_tercapai'] ? 'text-emerald-700' : 'text-slate-900' }} mt-1">
                        @if($target === null)
                            &mdash;
                        @elseif($plan['target_tahunan_tercapai'])
                            0 <span class="text-xs font-bold">krt (Tercapai)</span>
                        @else
                            {{ number_format($plan['sisa_target_terkini'], 0, ',', '.') }}
                            <span class="text-xs font-semibold text-slate-500">krt</span>
                        @endif
                    </p>
                    <p class="text-[11px] text-slate-600 mt-1">
                        @if($target === null)
                            Menunggu penetapan target tahunan
                        @elseif($plan['target_tahunan_tercapai'])
                            Target tahunan 100% terpenuhi!
                        @else
                            Sisa masuk S2: {{ number_format($plan['sisa_target_setelah_s1'], 0, ',', '.') }} &middot; Aktual S2: {{ number_format($plan['realisasi_s2'], 0, ',', '.') }} krt
                        @endif
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Latest Estimate / Bln Tersisa</p>
                    <p class="text-2xl font-black text-slate-900 mt-1">
                        @if($target === null)
                            &mdash;
                        @elseif($plan['target_tahunan_tercapai'])
                            Buffer
                        @else
                            {{ number_format($plan['rata_le_per_bulan_tersisa'], 0, ',', '.') }}
                            <span class="text-xs font-semibold text-slate-500">krt/bln</span>
                        @endif
                    </p>
                    <p class="text-[11px] text-slate-500 mt-1">
                        @if($plan['target_tahunan_tercapai'])
                            Saran: min. 1 kontainer ({{ number_format($plan['buffer_kontainer_karton'], 0, ',', '.') }} krt) untuk buffer stock
                        @else
                            Terdistribusi ke {{ $plan['jumlah_bulan_tersisa_s2'] }} bulan tersisa di S2
                        @endif
                    </p>
                </div>
            </div>

            {{-- Banner Status Pencapaian Target di Seasonal Time / Buffer Stock --}}
            @if($target !== null && $plan['target_tahunan_tercapai'])
                <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-4 flex items-start gap-3 text-xs text-emerald-950">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-base mt-0.5"></i>
                    <div>
                        <p class="font-bold text-emerald-900">
                            {{ $plan['target_tercapai_s1'] ? 'Target Penjualan Tahunan Sudah Tercapai pada Semester 1 (Seasonal Time)!' : 'Target Penjualan Tahunan Sudah Tercapai!' }}
                        </p>
                        <p class="mt-0.5 leading-relaxed">
                            Total realisasi aktual telah mencapai <b>{{ number_format($plan['total_realisasi'], 0, ',', '.') }} karton</b> ({{ $plan['persen_capaian_tahunan'] }}% dari target {{ number_format($target, 0, ',', '.') }} karton).
                            Tidak ada lagi sisa target penjualan yang perlu dikejar pada Semester 2. Pemesanan Forecast/E-PO pada bulan-bulan berikutnya dapat dipertimbangkan khusus untuk kebutuhan <b>buffer stock</b> (misalnya 1 kontainer = {{ number_format($plan['buffer_kontainer_karton'], 0, ',', '.') }} karton sesuai kebijakan perusahaan).
                        </p>
                    </div>
                </div>
            @endif

            {{-- Tabel Distribusi Bulanan Latest Estimate (Semester 2: April - September) --}}
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <div class="bg-slate-50 px-4 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">
                        Distribusi &amp; Pembaruan Latest Estimate Bulanan (Semester 2: April &ndash; September)
                    </h3>
                    <span class="text-[11px] text-slate-500">
                        Acuan evaluasi: <b>{{ $acuanTanggal->translatedFormat('F Y') }}</b> &middot; Otomatis terbarui saat data Sell-Out / Sell-In / E-PO bertambah
                    </span>
                </div>
                <table class="w-full min-w-[820px] text-left text-xs">
                    <thead class="bg-white border-b border-slate-100 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-4 py-3">Bulan (Semester 2)</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Realisasi Aktual</th>
                            <th class="px-4 py-3 text-right">Forecast (E-PO)</th>
                            <th class="px-4 py-3 text-right">E-PO Disetujui</th>
                            <th class="px-4 py-3 text-right">Estimasi Bulanan (LE)</th>
                            <th class="px-4 py-3">Arah Perencanaan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($plan['bulan_semester_2'] as $row)
                            <tr class="{{ $row['status'] === 'berjalan' ? 'bg-blue-50/40' : ($row['status'] === 'selesai' ? 'bg-slate-50/50 text-slate-500' : 'hover:bg-slate-50/70') }}">
                                <td class="px-4 py-3 font-bold text-slate-900">{{ $row['label'] }}</td>
                                <td class="px-4 py-3">
                                    @if($row['status'] === 'selesai')
                                        <span class="rounded bg-slate-200 px-2 py-0.5 text-[10px] font-bold text-slate-700">Selesai</span>
                                    @elseif($row['status'] === 'berjalan')
                                        <span class="rounded bg-blue-600 px-2 py-0.5 text-[10px] font-bold text-white">Berjalan</span>
                                    @else
                                        <span class="rounded bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-800">Mendatang</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-slate-900">
                                    {{ number_format($row['realisasi_aktual'], 0, ',', '.') }} krt
                                    @if($row['sell_in'] > 0 && $basisRealisasi === 'sell_out')
                                        <span class="block text-[10px] font-normal text-slate-400">Sell-In: {{ number_format($row['sell_in'], 0, ',', '.') }}</span>
                                    @elseif($row['sell_out'] > 0 && $basisRealisasi === 'sell_in')
                                        <span class="block text-[10px] font-normal text-slate-400">Sell-Out: {{ number_format($row['sell_out'], 0, ',', '.') }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{ number_format($row['forecast_disetujui'] ?: $row['forecast_usulan'], 0, ',', '.') }} krt
                                    @if($row['forecast_disetujui'] === 0 && $row['forecast_usulan'] > 0)
                                        <span class="block text-[10px] text-amber-600">Usulan</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-medium">
                                    {{ number_format($row['po_disetujui'], 0, ',', '.') }} krt
                                </td>
                                <td class="px-4 py-3 text-right font-extrabold {{ $row['perlu_buffer_saja'] ? 'text-emerald-700' : 'text-red-700' }}">
                                    @if($target === null)
                                        &mdash;
                                    @elseif($row['status'] === 'selesai')
                                        &mdash;
                                    @elseif($row['perlu_buffer_saja'])
                                        0 krt <span class="block text-[10px] font-semibold">Buffer Stock</span>
                                    @else
                                        {{ number_format($row['estimasi_le'], 0, ',', '.') }} krt
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-600">
                                    {{ $row['rekomendasi'] }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Ringkasan Semester 1 vs Semester 2 (Actual Comparison) --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-1">
                @foreach (['semester_1' => 'S1', 'semester_2' => 'S2'] as $key => $short)
                    @php $sem = $focusRingkasan[$key]; @endphp
                    <div class="rounded-xl border p-4 {{ $key === 'semester_1' ? 'border-red-200/80 bg-red-50/40' : 'border-slate-200 bg-slate-50/70' }}">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-bold text-slate-900">{{ $sem['nama'] }}</p>
                                <p class="text-[11px] text-slate-500">{{ $sem['rentang_label'] }} &middot; {{ $sem['target_acuan'] }}</p>
                            </div>
                            <span class="rounded-lg px-2 py-1 text-[11px] font-extrabold {{ $key === 'semester_1' ? 'bg-red-600 text-white' : 'bg-[#0B132B] text-white' }}">
                                {{ $sem['porsi_sell_out'] > 0 || $sem['porsi_sell_in'] > 0 ? ($basisRealisasi === 'sell_in' ? $sem['porsi_sell_in'] : $sem['porsi_sell_out']).'% Penjualan' : $sem['porsi_forecast'].'% Forecast' }}
                            </span>
                        </div>
                        <div class="grid grid-cols-4 gap-2 mt-3 text-xs">
                            <div class="rounded-lg bg-white p-2 border border-slate-200/70">
                                <p class="text-[9px] text-slate-400 uppercase font-bold">Sell-Out</p>
                                <p class="font-extrabold text-slate-900 mt-0.5">{{ number_format($sem['sell_out'], 0, ',', '.') }}</p>
                            </div>
                            <div class="rounded-lg bg-white p-2 border border-slate-200/70">
                                <p class="text-[9px] text-slate-400 uppercase font-bold">Sell-In</p>
                                <p class="font-extrabold text-slate-900 mt-0.5">{{ number_format($sem['sell_in'], 0, ',', '.') }}</p>
                            </div>
                            <div class="rounded-lg bg-white p-2 border border-slate-200/70">
                                <p class="text-[9px] text-slate-400 uppercase font-bold">Kuota FC</p>
                                <p class="font-extrabold text-slate-900 mt-0.5">{{ number_format($sem['forecast_disetujui'] ?: $sem['forecast_usulan'], 0, ',', '.') }}</p>
                            </div>
                            <div class="rounded-lg bg-white p-2 border border-slate-200/70">
                                <p class="text-[9px] text-slate-400 uppercase font-bold">E-PO</p>
                                <p class="font-extrabold text-slate-900 mt-0.5">{{ number_format($sem['po_disetujui'], 0, ',', '.') }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Grid Kartu Periode Tahun Fiskal --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse($fiscalPeriods as $p)
            @php
                $tahunLabel = $p->label;
                $rentangLabel = $p->tanggal_mulai->translatedFormat('d F Y') . ' – ' . $p->tanggal_selesai->translatedFormat('d F Y');
                $s1 = $p->semesterSatuRentang();
                $s2 = $p->semesterDuaRentang();
                $ringkasan = $ringkasanPerFiskal[$p->id_tahun_fiskal] ?? null;
                $sudahMulai = $p->tanggal_mulai->startOfDay()->lessThanOrEqualTo(now()->startOfDay());
                $terpakaiForecast = (int) ($ringkasan['jumlah_forecast'] ?? 0);
            @endphp
            <div class="bg-white rounded-2xl p-6 border {{ $p->status === 'Aktif' ? 'border-emerald-300 ring-1 ring-emerald-200' : 'border-slate-200/90' }} shadow-2xs flex flex-col justify-between hover:border-slate-300 transition">
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="text-xl font-black text-slate-900 tracking-tight">
                            {{ $tahunLabel }}
                        </div>
                        @php
                            $statusClass = match($p->status) {
                                'Aktif' => 'bg-emerald-600',
                                'Draf' => 'bg-[#0B132B]',
                                default => 'bg-slate-600',
                            };
                        @endphp
                        <span class="px-2.5 py-0.5 rounded text-[11px] font-bold text-white uppercase tracking-wider {{ $statusClass }}">
                            {{ $p->status ?? 'Draf' }}
                        </span>
                    </div>

                    <div class="text-xs text-slate-500 leading-relaxed">
                        {{ $rentangLabel }}
                    </div>

                    <div class="space-y-1.5 rounded-xl bg-slate-50 p-3 text-[11px] border border-slate-100">
                        <div class="flex justify-between gap-2">
                            <span class="font-semibold text-red-700">S1 Seasonal</span>
                            <span class="text-slate-600">{{ $s1['mulai']->translatedFormat('M Y') }} &ndash; {{ $s1['selesai']->translatedFormat('M Y') }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="font-semibold text-slate-700">S2 Reguler (LE)</span>
                            <span class="text-slate-600">{{ $s2['mulai']->translatedFormat('M Y') }} &ndash; {{ $s2['selesai']->translatedFormat('M Y') }}</span>
                        </div>
                        <div class="flex justify-between gap-2 pt-1 border-t border-slate-200/70">
                            <span class="text-slate-500">Target tahunan</span>
                            <span class="font-bold text-slate-800">
                                {{ $p->target_tahunan ? number_format($p->target_tahunan, 0, ',', '.').' krt' : 'Belum diatur' }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-slate-500">Forecast terikat</span>
                            <span class="font-bold text-slate-800">{{ $terpakaiForecast }} dokumen</span>
                        </div>
                    </div>
                </div>

                <div class="mt-5 space-y-2">
                    @if($p->status !== 'Selesai')
                        <button type="button"
                                @click="openTargetModal('{{ $tahunLabel }}', '{{ route('admin.tahun-fiskal.update-target', $p) }}', '{{ $p->target_tahunan }}', '{{ $p->acuanPersenSeasonal() }}')"
                                class="w-full border border-slate-300 text-slate-700 hover:bg-slate-50 font-semibold py-2 rounded-xl text-xs transition cursor-pointer">
                            <i class="fa-solid fa-bullseye mr-1 text-red-600"></i>
                            {{ $p->target_tahunan ? 'Ubah Target Tahunan' : 'Tetapkan Target Tahunan' }}
                        </button>
                    @endif

                    @if($p->status === 'Aktif')
                        <div class="text-emerald-700 text-xs font-bold py-1 flex items-center space-x-1.5">
                            <i class="fa-solid fa-circle-check text-xs"></i>
                            <span>Sedang berjalan sebagai acuan aktif</span>
                        </div>
                    @elseif($p->status === 'Draf' || $p->status === null)
                        @if($sudahMulai)
                            <button type="button"
                                    @click="confirmActivate('{{ $p->id_tahun_fiskal }}', '{{ $tahunLabel }}', '{{ $rentangLabel }}', '{{ route('admin.tahun-fiskal.activate', $p) }}')"
                                    class="w-full bg-emerald-700 hover:bg-emerald-800 text-white font-semibold py-2.5 rounded-xl text-xs text-center transition shadow-2xs cursor-pointer flex items-center justify-center space-x-1.5">
                                <i class="fa-solid fa-calendar-check text-[11px]"></i>
                                <span>Aktifkan periode</span>
                            </button>
                        @else
                            <div class="w-full rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800">
                                <i class="fa-solid fa-clock mr-1"></i>
                                Dapat diaktifkan mulai {{ $p->tanggal_mulai->translatedFormat('d F Y') }}
                            </div>
                        @endif

                        @if($terpakaiForecast === 0)
                            <form action="{{ route('admin.tahun-fiskal.delete', $p) }}" method="POST"
                                  onsubmit="return confirm('Hapus draf tahun fiskal {{ $tahunLabel }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="w-full border border-red-200 text-red-600 hover:bg-red-50 font-semibold py-2 rounded-xl text-xs transition cursor-pointer">
                                    Hapus draf
                                </button>
                            </form>
                        @endif
                    @elseif($p->status === 'Selesai')
                        <div class="text-slate-400 text-xs py-2 font-medium flex items-center gap-1.5">
                            <i class="fa-solid fa-box-archive"></i>
                            <span>Tutup buku &amp; diarsipkan (transaksi lama tetap utuh)</span>
                        </div>
                    @else
                        <div class="text-slate-400 text-xs py-2 font-medium">{{ $p->status }}</div>
                    @endif
                </div>
            </div>
        @empty
            <div class="col-span-full bg-white rounded-2xl p-8 border border-slate-200/90 shadow-2xs text-center text-slate-400 text-xs">
                Belum ada data periode tahun fiskal di basis data. Klik tombol "Buat periode" di atas.
            </div>
        @endforelse
    </div>

    {{-- Catatan Keterhubungan Lintas Modul --}}
    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-xs text-slate-600 leading-relaxed">
        <p class="font-bold text-slate-800 mb-1"><i class="fa-solid fa-link mr-1.5 text-red-600"></i>Fungsi Tahun Fiskal di Sistem WAYPOINT</p>
        <p>
            Target tahunan pada Tahun Fiskal membandingkan pencapaian realisasi aktual <b>Semester 1 (Seasonal Time)</b> untuk menghitung sisa target dan <b>Latest Estimate bulanan pada Semester 2</b> di modul <b>E-PO / Forecasting</b>.
            Setiap transaksi tetap terikat pada periode pembuatannya, dan pergantian periode aktif tidak otomatis menyelesaikan <b>PO, Pengiriman, maupun Klaim</b> yang masih berjalan.
        </p>
    </div>

    {{-- Modal Tetapkan / Ubah Target Tahunan --}}
    <div x-cloak
         x-show="showTargetModal"
         @keydown.escape.window="showTargetModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
         style="display: none;">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-100" @click.away="showTargetModal = false">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900">
                    Target Penjualan Tahunan <span x-text="targetForm.label" class="text-red-600"></span>
                </h3>
                <button type="button" @click="showTargetModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form :action="targetForm.actionUrl" method="POST" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        TARGET PENJUALAN TAHUNAN (KARTON) <span class="text-red-500">*</span>
                    </label>
                    <input type="number"
                           name="target_tahunan"
                           x-model="targetForm.target_tahunan"
                           min="1"
                           step="1"
                           required
                           placeholder="Contoh: 100000"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-red-500">
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        ACUAN PORSI SEASONAL TIME S1 (%)
                    </label>
                    <input type="number"
                           name="persen_seasonal"
                           x-model="targetForm.persen_seasonal"
                           min="1"
                           max="99"
                           class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-red-500">
                    <p class="text-[11px] text-slate-500 mt-1">
                        Acuan perencanaan perusahaan adalah <b>80%–90%</b> untuk Semester 1 (Seasonal Time) dan <b>10%–20%</b> untuk Semester 2 (Reguler), namun tetap fleksibel sesuai kondisi pasar.
                    </p>
                </div>

                <div class="flex space-x-3 pt-2">
                    <button type="button" @click="showTargetModal = false"
                            class="flex-1 px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 font-semibold text-xs hover:bg-slate-50 transition cursor-pointer">
                        Batal
                    </button>
                    <button type="submit"
                            class="flex-1 px-4 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-semibold text-xs shadow-sm transition cursor-pointer">
                        Simpan Target &amp; Hitung LE
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Notifikasi Konfirmasi Aktivasi Periode Tahun Fiskal --}}
    <div x-cloak
         x-show="showActivateModal"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="showActivateModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
         style="display: none;">

        <div class="bg-white rounded-2xl max-w-sm w-full p-6 shadow-2xl border border-slate-100 transform transition-all text-center"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             @click.away="showActivateModal = false">

            <div class="w-14 h-14 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-2xl mb-4 mx-auto shadow-xs">
                <i class="fa-solid fa-calendar-check"></i>
            </div>

            <h3 class="text-base font-bold text-slate-900">
                Aktifkan Periode <span x-text="activateTarget.label" class="text-emerald-700 font-black"></span>?
            </h3>

            <div class="mt-3 bg-amber-50 border border-amber-200/80 rounded-xl p-3 text-left space-y-1.5">
                <div class="flex items-start space-x-2 text-amber-800 text-xs font-semibold">
                    <i class="fa-solid fa-triangle-exclamation text-amber-500 mt-0.5 flex-shrink-0"></i>
                    <span>Periode berjalan saat ini akan otomatis ditutup buku (Selesai).</span>
                </div>
                <div class="text-[11px] text-amber-700 pl-5 leading-relaxed">
                    Rentang: <span x-text="activateTarget.rentang" class="font-medium text-slate-700"></span>
                </div>
            </div>

            <p class="text-xs text-slate-500 mt-3 leading-relaxed">
                Transaksi lama (Forecast, PO, Pengiriman, Klaim) tetap terikat pada periode pembuatannya dan tidak otomatis berubah status.
            </p>

            <div class="mt-6 flex space-x-3">
                <button @click="showActivateModal = false"
                        type="button"
                        class="flex-1 px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 font-semibold text-xs hover:bg-slate-50 transition cursor-pointer">
                    Batal
                </button>

                <form :action="activateTarget.actionUrl" method="POST" class="flex-1">
                    @csrf
                    <button type="submit"
                            class="w-full px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs shadow-md hover:shadow-lg transition cursor-pointer flex items-center justify-center space-x-1.5">
                        <i class="fa-solid fa-check text-[11px]"></i>
                        <span>Ya, Aktifkan</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

</div>
@endsection
