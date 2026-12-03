{{-- Kartu tiga dokumen klaim: Stock Take Form, Good Return Advance, Stock Disposal Write-off. --}}
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
    <div class="flex items-start gap-3">
        <span class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center"><i class="fa-solid fa-file-signature"></i></span>
        <div>
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Dokumen Klaim</p>
            <p class="mt-1 font-mono text-[10px] font-bold text-red-600">{{ $kode }}</p>
            <p class="text-sm text-slate-700">Ditandatangani {{ $tanggal ? $tanggalEpo($tanggal, 'd M Y') : '-' }} oleh <span class="font-semibold text-slate-900">{{ $pengesah }}</span> (Sales Area Manager)@if ($penandatanganDistributor) dan <span class="font-semibold text-slate-900">{{ $penandatanganDistributor }}</span> (Distributor)@endif</p>
            @if ($nilaiPotongan !== null)
                <p class="mt-1 text-sm text-slate-700">Nilai write-off: <span class="font-bold text-slate-900">Rp {{ number_format($nilaiPotongan, 0, ',', '.') }}</span></p>
            @endif
        </div>
    </div>
    <div class="divide-y divide-slate-100 rounded-lg border border-slate-200">
        @foreach ($dokumen as $nama => $url)
            <div class="px-4 py-2 flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-slate-900">{{ $nama }}</p>
                <div class="flex gap-2">
                    <a href="{{ $url }}" target="_blank" class="text-[11px] font-semibold text-slate-600 border border-slate-200 px-3 py-1.5 rounded hover:bg-slate-50"><i class="fa-regular fa-eye mr-1"></i>Pratinjau</a>
                    <a href="{{ $url }}?cetak=1" target="_blank" class="text-[11px] font-bold text-white bg-red-600 hover:bg-red-700 px-3 py-1.5 rounded"><i class="fa-solid fa-download mr-1"></i>Unduh</a>
                </div>
            </div>
        @endforeach
    </div>
</div>
