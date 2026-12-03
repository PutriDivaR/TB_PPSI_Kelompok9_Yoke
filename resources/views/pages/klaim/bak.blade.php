{{-- Stock Take Form (tabelnya tetap berita_acara_kerusakan): hasil hitung bersama setelah sortir. --}}
@extends('pages.klaim.partials.dokumen')

@section('judul', 'Stock Take Form')

@section('isi')
    <p class="mt-5 text-sm text-slate-700 leading-relaxed">Pada tanggal {{ $tanggalEpo($bak->tanggal_pengesahan, 'd F Y') }} telah dilakukan penghitungan stok setelah sortir di gudang distributor, disaksikan Sales Area Manager, dengan hasil sebagai berikut:</p>

    <table class="mt-3 w-full text-sm border border-slate-200">
        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
            <tr>
                <th class="px-3 py-2 text-left">No</th>
                <th class="px-3 py-2 text-left">Produk</th>
                <th class="px-3 py-2 text-right">Rusak saat Bongkar</th>
                <th class="px-3 py-2 text-right">Layak Jual (Dikemas Ulang)</th>
                <th class="px-3 py-2 text-right">Tidak Layak Jual</th>
                <th class="px-3 py-2 text-right">Kurang dari Invoice</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($hasilSortir as $s)
                <tr>
                    <td class="px-3 py-2">{{ $loop->iteration }}</td>
                    <td class="px-3 py-2 font-semibold text-slate-900">{{ $s['produk'] }}</td>
                    <td class="px-3 py-2 text-right">{{ number_format($s['rusak'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 text-right">{{ number_format($s['layak_jual'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 text-right font-semibold">{{ number_format($s['tidak_layak'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 text-right font-semibold">{{ number_format($s['kurang'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="mt-5 text-[10px] font-bold uppercase tracking-wider text-slate-500">Rincian per Jenis Kerusakan</p>
    <table class="mt-2 w-full text-sm border border-slate-200">
        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
            <tr>
                <th class="px-3 py-2 text-left">Produk</th>
                <th class="px-3 py-2 text-left">Jenis</th>
                <th class="px-3 py-2 text-right">Diajukan</th>
                <th class="px-3 py-2 text-right">Hasil Hitung Bersama</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($baris as $b)
                <tr>
                    <td class="px-3 py-2 font-semibold text-slate-900">{{ $b['produk'] }}@if ($b['catatan'])<p class="text-xs font-normal text-slate-500">{{ $b['catatan'] }}</p>@endif</td>
                    <td class="px-3 py-2">{{ $b['jenis'] }}</td>
                    <td class="px-3 py-2 text-right">{{ number_format($b['diajukan'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 text-right font-semibold">{{ number_format($b['terverifikasi'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="mt-4 flex justify-between border-b border-dashed border-slate-200 py-1 text-sm"><span>Total diklaim ke perusahaan</span><span class="font-bold">{{ number_format($baris->sum('terverifikasi'), 0, ',', '.') }} karton</span></p>
@endsection
