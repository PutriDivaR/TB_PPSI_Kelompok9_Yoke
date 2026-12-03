{{-- Stock Disposal Write-off: nilai barang yang dimusnahkan dan dipotongkan dari piutang distributor. --}}
@extends('pages.klaim.partials.dokumen')

@section('judul', 'Stock Disposal Write-off')

@section('isi')
    <p class="mt-5 text-sm text-slate-700 leading-relaxed">Barang rusak berikut telah dimusnahkan disaksikan Sales Area Manager. Nilainya, bersama barang yang kurang terhadap invoice, diajukan untuk dihapusbukukan sebagai potongan piutang distributor:</p>

    <table class="mt-3 w-full text-sm border border-slate-200">
        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
            <tr>
                <th class="px-3 py-2 text-left">No</th>
                <th class="px-3 py-2 text-left">Produk</th>
                <th class="px-3 py-2 text-left">Alasan</th>
                <th class="px-3 py-2 text-right">Karton</th>
                <th class="px-3 py-2 text-right">Harga / Karton</th>
                <th class="px-3 py-2 text-right">Nilai</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($baris->where('terverifikasi', '>', 0) as $b)
                <tr>
                    <td class="px-3 py-2">{{ $loop->iteration }}</td>
                    <td class="px-3 py-2 font-semibold text-slate-900">{{ $b['produk'] }}</td>
                    <td class="px-3 py-2">{{ $b['jenis'] }}</td>
                    <td class="px-3 py-2 text-right">{{ number_format($b['terverifikasi'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 text-right">Rp {{ number_format($b['harga'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 text-right font-semibold">Rp {{ number_format($b['terverifikasi'] * $b['harga'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot class="bg-slate-50">
            <tr>
                <td colspan="5" class="px-3 py-2 text-right text-[10px] font-bold uppercase tracking-wider text-slate-500">Total Write-off</td>
                <td class="px-3 py-2 text-right font-bold text-slate-900">Rp {{ number_format($nilaiTotal, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <p class="mt-5 text-[10px] font-bold uppercase tracking-wider text-slate-500">Dokumentasi Pemusnahan</p>
    <div class="mt-2 grid grid-cols-4 gap-2">
        @forelse ($fotoPemusnahan as $url)
            <img src="{{ $url }}" alt="Foto pemusnahan {{ $kodeKlaim }}" class="w-full aspect-square object-cover rounded border border-slate-200">
        @empty
            <p class="col-span-4 text-xs text-slate-400">Belum ada foto pemusnahan.</p>
        @endforelse
    </div>
@endsection
