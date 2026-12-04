{{-- Good Return Advance: daftar barang yang dikembalikan (diklaim) per produk, mengacu ke Stock Take Form. --}}
@extends('pages.klaim.partials.dokumen')

@section('judul', 'Good Return Advance')

@section('isi')
    <p class="mt-5 text-sm text-slate-700 leading-relaxed">Bersama ini distributor mengajukan pengembalian barang berikut, sesuai hasil Stock Take Form {{ $bak->nomor_bak }} tanggal {{ $tanggalEpo($bak->tanggal_pengesahan, 'd F Y') }}:</p>

    <table class="mt-3 w-full text-sm border border-slate-200">
        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
            <tr>
                <th class="px-3 py-2 text-left">No</th>
                <th class="px-3 py-2 text-left">Kode SKU</th>
                <th class="px-3 py-2 text-left">Produk</th>
                <th class="px-3 py-2 text-left">Alasan</th>
                <th class="px-3 py-2 text-right">Jumlah (Karton)</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($baris->where('terverifikasi', '>', 0) as $b)
                <tr>
                    <td class="px-3 py-2">{{ $loop->iteration }}</td>
                    <td class="px-3 py-2 font-mono text-xs">{{ $b['kode'] }}</td>
                    <td class="px-3 py-2 font-semibold text-slate-900">{{ $b['produk'] }}</td>
                    <td class="px-3 py-2">{{ $b['jenis'] }}</td>
                    <td class="px-3 py-2 text-right font-semibold">{{ number_format($b['terverifikasi'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="mt-4 flex justify-between border-b border-dashed border-slate-200 py-1 text-sm"><span>Total barang dikembalikan</span><span class="font-bold">{{ number_format($baris->sum('terverifikasi'), 0, ',', '.') }} karton</span></p>
@endsection
