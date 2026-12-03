@extends('layouts.app')

@section('title', 'Proses Klaim')

@section('module_title', 'Modul Manajemen Klaim & Retur')

@section('content')

<div class="p-6 space-y-6" x-data="{ pilih: 0 }">

    @include('layouts.partials.flash')

    <div>
        <h1 class="text-xl font-bold text-slate-900">Pemrosesan & Penyelesaian Klaim</h1>
        <p class="text-sm text-slate-500">Stock Take Form yang sudah ditandatangani SAM dan distributor, dan barangnya sudah dimusnahkan</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex justify-between"><p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Dokumen Belum Diproses</p><i class="fa-solid fa-inbox text-red-500"></i></div>
            <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ number_format($stats['belum_diproses'], 0, ',', '.') }} <span class="text-xs text-slate-500">Klaim</span></p>
            <p class="text-[10px] text-slate-500">Menunggu penyelesaian Logistik</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex justify-between"><p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Klaim Selesai Bulan Ini</p><i class="fa-solid fa-circle-check text-emerald-500"></i></div>
            <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ number_format($stats['selesai_bulan_ini'], 0, ',', '.') }} <span class="text-xs text-slate-500">Klaim</span></p>
            <p class="text-[10px] text-slate-500">Diselesaikan pada {{ $tanggalEpo(now(), 'F Y') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex justify-between"><p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Karton Diklaim {{ $tahunFiskal ? 'FY-'.$tahunFiskal->tanggal_mulai->year : '' }}</p><i class="fa-solid fa-boxes-stacked text-blue-500"></i></div>
            <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ number_format($stats['karton_tahun_fiskal'], 0, ',', '.') }} <span class="text-xs text-slate-500">Karton</span></p>
            <p class="text-[10px] text-slate-500">Akumulasi tahun fiskal berjalan</p>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">

        {{-- Kotak masuk --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
            <div class="px-5 pt-4 pb-3 border-b border-slate-100">
                <p class="text-sm font-bold text-slate-900">Kotak Masuk Klaim <span class="ml-1 text-[10px] bg-red-600 text-white rounded-full px-1.5">{{ $kotakMasuk->count() }}</span></p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($kotakMasuk as $i => $dok)
                    <button type="button" @click="pilih = {{ $i }}" :aria-pressed="pilih === {{ $i }}"
                            class="w-full text-left px-5 py-3 border-l-4 transition"
                            :class="pilih === {{ $i }} ? 'bg-slate-100 border-red-500' : 'border-transparent hover:bg-slate-50'">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-[10px] font-bold text-red-600">{{ $dok['kode_bak'] }}</span>
                            <span class="text-[11px] text-slate-500">{{ $tanggalEpo($dok['tanggal_disahkan'], 'd M Y') }}</span>
                        </div>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $dok['distributor'] }}</p>
                        <p class="text-[11px] text-slate-500">{{ $dok['nomor_kontainer'] }} &middot; {{ number_format($dok['total_karton'], 0, ',', '.') }} karton</p>
                    </button>
                @empty
                    <div class="px-5 py-10 text-center">
                        <i class="fa-solid fa-inbox text-3xl text-slate-300"></i>
                        <p class="mt-3 text-sm font-bold text-slate-700">Kotak masuk kosong</p>
                        <p class="mt-1 text-xs text-slate-500">Klaim yang sudah ditandatangani dan dimusnahkan akan tampil di sini.</p>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Rincian dokumen terpilih --}}
        <div class="lg:col-span-2">
            @forelse ($kotakMasuk as $i => $dok)
                <div x-show="pilih === {{ $i }}" @if ($i > 0) style="display:none" @endif class="space-y-6">

                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Identitas Klaim</p>
                        <dl class="mt-4 grid grid-cols-2 md:grid-cols-3 gap-4 text-sm">
                            <div><dt class="text-[11px] text-slate-500">Kode Klaim</dt><dd class="mt-0.5 font-mono text-xs font-bold text-red-600">{{ $dok['kode_klaim'] }}</dd></div>
                            <div class="md:col-span-2"><dt class="text-[11px] text-slate-500">Distributor</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $dok['distributor'] }}, {{ $dok['kota'] }}</dd></div>
                            <div><dt class="text-[11px] text-slate-500">Nomor PO</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $dok['nomor_po'] }}</dd></div>
                            <div><dt class="text-[11px] text-slate-500">Nomor Kontainer</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $dok['nomor_kontainer'] }}</dd></div>
                            <div><dt class="text-[11px] text-slate-500">Tanggal Tiba</dt><dd class="mt-0.5 font-semibold text-slate-900">{{ $tanggalEpo($dok['tanggal_tiba'], 'd M Y') }}</dd></div>
                        </dl>
                    </div>

                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
                        <div class="px-5 pt-4 pb-3 border-b border-slate-100">
                            <p class="text-sm font-bold text-slate-900">Baris Kerusakan Terverifikasi</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm min-w-[560px]">
                                <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
                                    <tr>
                                        <th class="px-5 py-3 text-left">Produk</th>
                                        <th class="px-5 py-3 text-left">Jenis</th>
                                        <th class="px-5 py-3 text-right">Diajukan</th>
                                        <th class="px-5 py-3 text-right">Terverifikasi</th>
                                        <th class="px-5 py-3 text-left">Penanggung</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($dok['baris'] as $baris)
                                        <tr class="hover:bg-slate-50">
                                            <td class="px-5 py-3 font-semibold text-slate-900">{{ $baris['produk'] }}</td>
                                            <td class="px-5 py-3">{{ $baris['jenis'] }}</td>
                                            <td class="px-5 py-3 text-right text-slate-500">{{ number_format($baris['diajukan'], 0, ',', '.') }}</td>
                                            <td class="px-5 py-3 text-right font-semibold {{ $baris['terverifikasi'] !== $baris['diajukan'] ? 'text-red-600' : '' }}">{{ number_format($baris['terverifikasi'], 0, ',', '.') }}</td>
                                            <td class="px-5 py-3">{{ $baris['penanggung'] }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bg-slate-50">
                                        <td colspan="3" class="px-5 py-3 text-right text-[10px] font-bold uppercase tracking-wider text-slate-500">Total Terverifikasi</td>
                                        <td class="px-5 py-3 text-right font-bold text-slate-900">{{ number_format($dok['total_karton'], 0, ',', '.') }} karton</td>
                                        <td></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @include('pages.klaim.partials.kartu-dokumen', [
                        'kode' => $dok['kode_bak'],
                        'tanggal' => $dok['tanggal_disahkan'],
                        'pengesah' => $dok['pengesah'],
                        'penandatanganDistributor' => $dok['penandatangan_distributor'],
                        'dokumen' => $dok['dokumen'],
                        'nilaiPotongan' => $dok['nilai_potongan'],
                    ])

                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Foto Pemusnahan</p>
                        <div class="mt-3 flex flex-wrap gap-3">
                            @forelse ($dok['foto_pemusnahan'] as $url)
                                <a href="{{ $url }}" target="_blank" class="block w-24 h-24"><img src="{{ $url }}" alt="Foto pemusnahan {{ $dok['kode_klaim'] }}" class="w-24 h-24 object-cover rounded-lg border border-slate-200"></a>
                            @empty
                                <p class="text-xs text-slate-400">Belum ada foto pemusnahan.</p>
                            @endforelse
                        </div>
                    </div>

                    {{-- Tindakan penyelesaian: satu form, tombol Kembalikan memakai formaction ke route lain. --}}
                    <form method="POST" action="{{ route('klaim.logistik.selesaikan', $dok['id']) }}" class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4" x-data="{ catatan: '' }">
                        @csrf
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tindakan Penyelesaian</p>
                        {{-- Penyelesaian klaim hanya satu bentuk: dipotongkan dari piutang distributor. --}}
                        <input type="hidden" name="bentuk_penyelesaian" value="{{ $bentukPenyelesaian[0] }}">
                        <div class="rounded-lg border-2 border-red-500 bg-red-50 text-red-700 px-4 py-3 text-sm">
                            <p class="font-bold">{{ $bentukPenyelesaian[0] }}</p>
                            <p class="text-xs">Nilai write-off Rp {{ number_format($dok['nilai_potongan'], 0, ',', '.') }} dipotongkan dari piutang {{ $dok['distributor'] }}.</p>
                        </div>
                        <label class="block">
                            <span class="text-sm font-semibold text-slate-700">Catatan</span>
                            <textarea name="catatan" maxlength="1000" x-model="catatan" rows="3" placeholder="Catatan penyelesaian atau alasan pengembalian ke SAM" class="mt-1 w-full px-3 py-2 text-sm border border-slate-200 rounded-lg"></textarea>
                        </label>
                        <div class="flex flex-wrap justify-end gap-3">
                            <button type="submit" formaction="{{ route('klaim.logistik.kembalikan', $dok['id']) }}" :disabled="!catatan.trim()" class="px-5 py-2.5 rounded-lg border-2 border-red-600 bg-white text-sm font-bold text-red-600 hover:bg-red-50 disabled:opacity-50 disabled:cursor-not-allowed">
                                <i class="fa-solid fa-rotate-left mr-1"></i>Kembalikan ke SAM
                            </button>
                            <button type="submit" class="px-5 py-2.5 rounded-lg bg-emerald-600 text-sm font-bold text-white hover:bg-emerald-700">
                                <i class="fa-solid fa-circle-check mr-1"></i>Potong Piutang & Selesaikan
                            </button>
                        </div>
                    </form>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm px-5 py-12 text-center">
                    <i class="fa-solid fa-file-circle-check text-3xl text-slate-300"></i>
                    <p class="mt-3 font-bold text-slate-700">Tidak ada dokumen untuk diproses</p>
                </div>
            @endforelse
        </div>
    </div>
</div>
@endsection
