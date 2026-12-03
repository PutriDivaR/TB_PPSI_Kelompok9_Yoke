{{-- Kerangka cetak dokumen klaim: kop, identitas kedatangan, isi (@yield('isi')), dan tanda tangan SAM + distributor. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $bak->nomor_bak }} - @yield('judul')</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-100/80 font-sans antialiased text-slate-800 print:bg-white" @if ($cetak) onload="window.print()" @endif>
<div class="max-w-3xl mx-auto p-6 print:p-0 space-y-4">

    <div class="flex justify-end gap-2 print:hidden">
        <button type="button" onclick="window.print()" class="px-4 py-2 text-sm font-bold text-white bg-red-600 rounded-lg hover:bg-red-700">Cetak / Simpan PDF</button>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-8 print:border-0 print:shadow-none">
        <div class="text-center border-b border-slate-200 pb-4">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">PT Yoke Food Industries Indonesia</p>
            <h1 class="mt-1 text-xl font-extrabold uppercase tracking-wide text-slate-900">@yield('judul')</h1>
            <p class="mt-1 font-mono text-sm font-bold text-red-600">{{ $bak->nomor_bak }}</p>
            @if ($bak->status !== \App\Services\KlaimService::BAK_DISAHKAN)
                <p class="mt-2 inline-flex text-xs font-bold px-2 py-1 rounded bg-red-50 text-red-700">{{ $bak->status }} — menunggu penghitungan ulang SAM</p>
            @endif
        </div>

        <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div class="col-span-2"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Distributor</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $distributor->nama }}, {{ $distributor->wilayah?->nama_wilayah }}</dd></div>
            <div class="col-span-2"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Alamat Gudang</dt><dd class="mt-0.5 text-slate-700">{{ $distributor->alamat_gudang ?? '-' }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Kode Klaim</dt><dd class="mt-0.5 font-mono font-bold text-red-600">{{ $kodeKlaim }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Nomor PO</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $klaim->penerimaan->pengiriman->po->nomor_po }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Nomor Kontainer</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $klaim->penerimaan->pengiriman->nomor_kontainer }}</dd></div>
            <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tanggal Tiba</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $tanggalEpo($klaim->penerimaan->tanggal_terima, 'd F Y') }}</dd></div>
        </dl>

        @yield('isi')

        <div class="mt-10 grid grid-cols-2 gap-6 text-center text-sm">
            <div>
                <p class="text-slate-500">Perwakilan Distributor,</p>
                @if ($adaTandaTanganDistributor)
                    <img src="{{ route('klaim.tanda-tangan', [$klaim, 'pihak' => 'distributor']) }}" alt="Tanda tangan {{ $bak->nama_penandatangan_distributor }}" class="mx-auto my-2 h-20">
                @else
                    <p class="my-2 h-20 flex items-center justify-center text-xs text-slate-400">(tanda tangan tidak tersedia)</p>
                @endif
                <p class="font-bold text-slate-900">{{ $bak->nama_penandatangan_distributor ?? '(....................)' }}</p>
                <p class="text-xs text-slate-500">{{ $distributor->nama }}</p>
            </div>
            <div>
                <p class="text-slate-500">Sales Area Manager,</p>
                @if ($adaTandaTangan)
                    <img src="{{ route('klaim.tanda-tangan', $klaim) }}" alt="Tanda tangan {{ $bak->pengesah->nama }}" class="mx-auto my-2 h-20">
                @else
                    <p class="my-2 h-20 flex items-center justify-center text-xs text-slate-400">(tanda tangan tidak tersedia)</p>
                @endif
                <p class="font-bold text-slate-900">{{ $bak->pengesah->nama }}</p>
                <p class="text-xs text-slate-500">PT Yoke Food Industries Indonesia</p>
            </div>
        </div>
    </div>
</div>
</body>
</html>
