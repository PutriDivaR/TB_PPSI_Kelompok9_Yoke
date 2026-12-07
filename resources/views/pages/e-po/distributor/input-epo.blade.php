@extends('layouts.app')

@section('title', 'Input E-PO')

@section('content')
<div class="space-y-6">

    {{-- HEADER + STEPPER --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm px-5 py-4 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="w-11 h-11 rounded-lg bg-red-50 text-red-600 flex items-center justify-center text-lg"><i class="fa-solid fa-store"></i></div>
            <div>
                <p class="text-[10px] font-bold tracking-wider uppercase text-slate-500">Distributor Regional &middot; DST-{{ str_pad($distributor->id_distributor, 3, '0', STR_PAD_LEFT) }}</p>
                <h1 class="text-lg font-bold text-slate-900 leading-tight">{{ $distributor->nama }} ({{ $distributor->wilayah->nama_wilayah }})</h1>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            @php $langkah = ['Usulan Forecast', 'Input E-PO', 'Dokumen PO Selesai']; $aktif = 2; @endphp
            <ol class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                @foreach ($langkah as $i => $label)
                    @php $n = $i + 1; @endphp
                    <li class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold {{ $n < $aktif ? 'bg-emerald-500 text-white' : ($n == $aktif ? 'bg-red-600 text-white ring-4 ring-red-100' : 'bg-slate-200 text-slate-500') }}">
                            @if ($n < $aktif) <i class="fa-solid fa-check text-[10px]"></i> @else {{ $n }} @endif
                        </span>
                        <span class="{{ $n == $aktif ? 'font-bold text-slate-900' : 'text-slate-500' }}">{{ $label }}</span>
                        @if (! $loop->last) <span class="w-8 h-px bg-slate-300"></span> @endif
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    @include('layouts.partials.flash')

    @if (! $forecast)
        <div class="rounded-xl border border-slate-200 bg-white p-10 text-center shadow-sm">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-xl text-slate-500"><i class="fa-solid fa-hourglass-half"></i></div>
            <h2 class="mt-4 text-lg font-bold text-slate-900">Belum ada forecast yang disetujui</h2>
            <p class="mt-1 text-sm text-slate-500">E-PO tersedia setelah Logistik menetapkan kuota untuk target kedatangan yang masih berada dalam jendela pengajuan.</p>
            <a href="{{ route('e-po.distributor.hitung-forecast') }}" class="mt-5 inline-block rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold hover:bg-slate-50"><i class="fa-solid fa-arrow-left mr-1"></i> Kembali ke Hitung Forecast</a>
        </div>
    @else
    <div class="space-y-6" x-data="epoInput(@js($katalog), @js($keranjang), {{ $minimumOrder }}, {{ $kartonPerKontainer }}, @js($errors->messages()))">

        @if ($daftarForecastEpo->count() > 1)
            <form method="GET" action="{{ route('e-po.distributor.input-epo') }}" class="flex flex-wrap items-end justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div>
                    <label for="forecast-epo" class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Periode Forecast untuk E-PO</label>
                    <p class="mt-1 text-[11px] text-slate-500">Pilih target kedatangan 2–3 bulan ke depan. E-PO dapat diajukan setelah kuota disetujui dan saldo tersedia.</p>
                </div>
                <select id="forecast-epo" name="forecast" onchange="this.form.submit()" class="min-w-60 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach ($daftarForecastEpo as $forecastPilihan)
                        <option value="{{ $forecastPilihan->id_forecast }}" @selected($forecastPilihan->id_forecast === $forecast->id_forecast)>
                            {{ $tanggalEpo($forecastPilihan->periode, 'F Y') }} · saldo {{ number_format($forecastPilihan->saldo_tersedia, 0, ',', '.') }} karton
                        </option>
                    @endforeach
                </select>
            </form>
        @endif

        <div class="grid gap-2 rounded-xl border border-blue-200 bg-blue-50 p-4 text-xs text-blue-900">
            <p><b>Saldo kuota bukan stok gudang.</b> Saldo sampai target {{ $tanggalEpo($forecast->periode, 'F Y') }} menjumlahkan kuota yang disetujui per SKU pada tahun fiskal ini, lalu mengurangi semua E-PO yang sudah diajukan, diproses, atau disetujui. E-PO memakai saldo paling awal terlebih dahulu; draft belum mengurangi saldo.</p>
            <p><b>Sisa tetap terbawa:</b> saldo yang belum dipesan tetap tersedia untuk target berikutnya dalam tahun fiskal yang sama. Saldo lama tidak dihitung dua kali pada target yang lebih awal.</p>
            <p><b>Kontainer harus penuh:</b> total satu E-PO harus kelipatan {{ number_format($kartonPerKontainer, 0, ',', '.') }} karton. Gabungkan beberapa SKU; saldo yang belum mencapai satu kontainer penuh tetap tersimpan dan dapat digabung dengan kuota berikutnya.</p>
        </div>

        {{-- RINGKASAN KUOTA & VALIDASI --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div class="rounded-xl border bg-white p-5 shadow-sm lg:col-span-2" :class="(overCount || kurangMin) ? 'border-red-300' : 'border-slate-200'">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <h3 class="text-sm font-bold text-slate-900"><i class="fa-solid fa-gauge-high mr-2 text-red-600"></i>Saldo Tersedia untuk {{ $tanggalEpo($forecast->periode, 'F Y') }}</h3>
                    <span class="rounded px-2 py-1 text-[10px] font-bold" :class="overCount > 0 ? 'bg-red-50 text-red-700' : (kurangMin ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700')"
                          x-text="overCount > 0 ? 'Melebihi saldo SKU' : (kurangMin ? 'Belum cukup kontainer penuh' : 'Jumlah kontainer penuh')"></span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-4">
                    <div class="rounded-lg bg-slate-50 p-3">
                        <p class="text-[10px] font-bold uppercase text-slate-500">Saldo tersedia</p>
                        <p class="text-2xl font-extrabold" x-text="fmt(sisaTotal)"></p>
                        <p class="text-[10px] text-slate-500">karton lintas periode, semua SKU</p>
                    </div>
                    <div class="rounded-lg p-3" :class="overCount > 0 ? 'bg-red-50' : 'bg-slate-50'">
                        <p class="text-[10px] font-bold uppercase" :class="overCount > 0 ? 'text-red-600' : 'text-slate-500'">Total Pesanan</p>
                        <p class="text-2xl font-extrabold" :class="overCount > 0 ? 'text-red-600' : ''" x-text="fmt(total)"></p>
                        <p class="text-[10px] text-slate-500">karton</p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3">
                        <p class="text-[10px] font-bold uppercase text-slate-500">Kontainer penuh</p>
                        <p class="text-2xl font-extrabold" x-text="fmt(kontainerPenuh)"></p>
                        <p class="text-[10px] text-slate-500"><span x-text="fmt(sisaKontainer)"></span> karton menuju kontainer berikutnya</p>
                    </div>
                    <div class="rounded-lg p-3" :class="kurangMin ? 'bg-amber-50' : 'bg-emerald-50'">
                        <p class="text-[10px] font-bold uppercase text-slate-500">Syarat kirim</p>
                        <p class="text-2xl font-extrabold" :class="kurangMin ? 'text-amber-600' : 'text-emerald-600'" x-text="fmt(minimum)"></p>
                        <p class="text-[10px]" :class="kurangMin ? 'text-amber-700' : 'text-emerald-600'" x-text="kurangMin ? (total < minimum ? ('kurang ' + fmt(minimum - total) + ' karton') : 'tambah atau kurangi agar pas kelipatan') : 'terpenuhi'"></p>
                    </div>
                </div>
                <div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full transition-all" :class="overCount > 0 ? 'bg-red-500' : 'bg-emerald-500'" :style="`width:${pct}%`"></div></div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Ringkasan Nilai E-PO</p>
                <p class="mt-2 text-3xl font-extrabold text-slate-900">Rp <span x-text="fmt(nilai)"></span></p>
                <dl class="mt-4 space-y-2 text-xs">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Distributor</dt><dd class="text-right font-semibold">{{ $distributor->nama }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Jumlah SKU di daftar</dt><dd class="font-semibold"><span x-text="items.length"></span> item</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Draft tersimpan</dt><dd class="font-semibold">{{ $draft ? $draft->nomor_po : '-' }}</dd></div>
                </dl>
            </div>
        </div>

        <form method="POST" action="{{ route('e-po.distributor.submit-epo') }}" class="space-y-6">
            @csrf
            <input type="hidden" name="id_forecast" value="{{ $forecast->id_forecast }}">

            {{-- CARI SKU --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900"><i class="fa-solid fa-magnifying-glass-plus mr-2 text-red-600"></i>Cari &amp; Tambah Produk ke Daftar Pesanan</h3>
                        <p class="text-[11px] text-slate-500">Hanya SKU yang masih punya sisa kuota &gt; 0 yang dapat dipilih.</p>
                    </div>
                    <button type="button" @click="modal = true" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-bold hover:bg-slate-50"><i class="fa-solid fa-book-open mr-1 text-red-600"></i> Katalog Produk</button>
                </div>
                <div class="relative mt-4" @click.outside="buka = false">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400"></i>
                    <input type="text" x-model="cari" @focus="buka = true" @input="buka = true" placeholder="Ketik kode SKU / nama produk..." autocomplete="off"
                           class="w-full rounded-lg border border-slate-300 py-2 pl-8 pr-3 text-sm focus:border-red-500 focus:ring-red-500">
                    <div x-show="buka" style="display:none" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                        <template x-for="p in hasilCari" :key="p.id">
                            <button type="button" @click="tambah(p)" class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-xs hover:bg-red-50">
                                <span class="flex items-center gap-2.5">
                                    <template x-if="p.gambar">
                                        <img :src="p.gambar" :alt="p.nama" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0">
                                    </template>
                                    <template x-if="!p.gambar">
                                        <div class="w-8 h-8 rounded bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 shrink-0">
                                            <i class="fa-solid fa-box text-xs"></i>
                                        </div>
                                    </template>
                                    <span>
                                        <span class="font-mono font-bold text-red-600" x-text="p.kode"></span>
                                        <span class="font-semibold text-slate-800" x-text="p.nama"></span>
                                        <span class="block text-[10px] text-slate-500"><span x-text="p.kategori || '-'"></span> &middot; Rp <span x-text="fmt(p.harga)"></span>/karton</span>
                                    </span>
                                </span>
                                <span class="shrink-0 rounded bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">sisa <span x-text="fmt(p.sisa)"></span></span>
                            </button>
                        </template>
                        <p x-show="hasilCari.length === 0" class="px-3 py-3 text-xs text-slate-500">Tidak ada produk tersedia yang cocok (atau semuanya sudah ada di daftar).</p>
                    </div>
                </div>
            </div>

            {{-- KERANJANG --}}
            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
                    <h3 class="text-sm font-bold text-slate-900"><i class="fa-solid fa-cart-shopping mr-2 text-red-600"></i>Daftar Pesanan <span class="ml-2 rounded bg-slate-100 px-2 py-0.5 text-[10px]"><span x-text="items.length"></span> SKU</span></h3>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="isiSemuaSaldo()" :disabled="sisaTotal < 1" class="rounded-lg border border-slate-300 px-3 py-1.5 text-[10px] font-bold hover:bg-slate-50 disabled:opacity-40">
                            <i class="fa-solid fa-list-check mr-1"></i>Isi semua saldo
                        </button>
                        <button type="button" @click="sesuaikanKontainer()" :disabled="total < minimum || overCount > 0" class="rounded-lg bg-blue-600 px-3 py-1.5 text-[10px] font-bold text-white hover:bg-blue-700 disabled:opacity-40">
                            <i class="fa-solid fa-wand-magic-sparkles mr-1"></i>Sesuaikan ke kontainer penuh
                        </button>
                    </div>
                </div>
                <table class="w-full min-w-[900px] text-sm">
                    <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Produk &amp; SKU</th>
                            <th class="px-4 py-3 text-right">Sisa Kuota</th>
                            <th class="px-4 py-3 text-center">Pesanan (Karton)</th>
                            <th class="px-4 py-3 text-right">Harga / Karton</th>
                            <th class="px-4 py-3 text-right">Subtotal</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3 text-center">Hapus</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="it in items" :key="it.id">
                            <tr class="border-t border-slate-100" :class="statusBaris(it) !== 'ok' ? 'bg-red-50 ring-1 ring-inset ring-red-300' : 'hover:bg-slate-50'">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <template x-if="produk(it).gambar">
                                            <img :src="produk(it).gambar" :alt="produk(it).nama" class="w-9 h-9 rounded-lg object-cover border border-slate-200 shrink-0">
                                        </template>
                                        <template x-if="!produk(it).gambar">
                                            <div class="w-9 h-9 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 shrink-0">
                                                <i class="fa-solid fa-box text-xs"></i>
                                            </div>
                                        </template>
                                        <div>
                                            <p class="font-semibold text-slate-900" x-text="produk(it).nama"></p>
                                            <p class="text-[10px] text-slate-500"><span class="font-mono text-red-600" x-text="produk(it).kode"></span> &middot; <span x-text="produk(it).kategori || '-'"></span></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right"><span x-text="fmt(produk(it).sisa)"></span> krt</td>
                                <td class="px-4 py-3 text-center">
                                    <input type="number" min="1" step="1" x-model.number="it.qty" :name="`qty[${it.id}]`"
                                           class="w-28 rounded border py-1.5 text-center text-sm font-bold focus:ring-red-500"
                                           :class="statusBaris(it) !== 'ok' ? 'border-red-500 text-red-600 focus:border-red-500' : 'border-slate-200 focus:border-red-500'">
                                    <p x-show="statusBaris(it) === 'over'" style="display:none" class="mt-1 text-[10px] font-bold text-red-600">Lebih <span x-text="fmt(it.qty - produk(it).sisa)"></span> krt dari sisa kuota</p>
                                    <p x-show="statusBaris(it) === 'kosong'" style="display:none" class="mt-1 text-[10px] font-bold text-red-600">Isi minimal 1 karton</p>
                                    <p x-show="galat['qty.' + it.id]" style="display:none" class="mt-1 max-w-[16rem] text-[10px] font-bold text-red-600" x-text="(galat['qty.' + it.id] || [])[0]"></p>
                                </td>
                                <td class="px-4 py-3 text-right text-slate-600" x-text="'Rp ' + fmt(produk(it).harga)"></td>
                                <td class="px-4 py-3 text-right font-semibold" x-text="'Rp ' + fmt(Number(it.qty || 0) * produk(it).harga)"></td>
                                <td class="px-4 py-3 text-center">
                                    <span x-show="statusBaris(it) === 'ok'" class="rounded bg-emerald-50 px-2 py-1 text-[10px] font-bold text-emerald-700">&#9679; Sesuai Kuota</span>
                                    <span x-show="statusBaris(it) !== 'ok'" style="display:none" class="rounded bg-red-600 px-2 py-1 text-[10px] font-bold text-white"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Terkunci</span>
                                </td>
                                <td class="px-4 py-3 text-center"><button type="button" @click="hapus(it)" class="text-slate-400 hover:text-red-600" title="Hapus dari daftar"><i class="fa-regular fa-trash-can"></i></button></td>
                            </tr>
                        </template>
                        <tr x-show="items.length === 0">
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">
                                Daftar pesanan masih kosong. Cari produk di atas atau buka <button type="button" @click="modal = true" class="font-bold text-red-600 hover:underline">Katalog Produk</button>.
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="bg-slate-50 font-bold">
                        <tr class="border-t border-slate-200">
                            <td class="px-4 py-3 text-xs uppercase">Total Akumulasi Pesanan E-PO</td>
                            <td class="px-4 py-3 text-right"><span x-text="fmt(sisaTotal)"></span> krt</td>
                            <td class="px-4 py-3 text-center" :class="overCount > 0 ? 'text-red-600' : ''"><span x-text="fmt(total)"></span> krt</td>
                            <td class="px-4 py-3 text-right text-[10px] font-normal text-slate-500"><span x-text="fmt(kontainerPenuh)"></span> kontainer penuh</td>
                            <td class="px-4 py-3 text-right">Rp <span x-text="fmt(nilai)"></span></td>
                            <td colspan="2" class="px-4 py-3 text-center text-[10px]" :class="bisaKirim ? 'text-emerald-600' : 'text-red-600'" x-text="bisaKirim ? 'VALIDASI LOLOS' : 'BELUM VALID'"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- BANNER VALIDASI --}}
            <div class="flex gap-3 rounded-xl border p-4" :class="bisaKirim ? 'border-emerald-200 bg-emerald-50' : 'border-red-300 bg-red-50'">
                <i class="mt-0.5" :class="bisaKirim ? 'fa-solid fa-circle-check text-emerald-600' : 'fa-solid fa-circle-exclamation text-red-600'"></i>
                <div class="text-xs">
                    <p class="font-bold" :class="bisaKirim ? 'text-emerald-700' : 'text-red-700'" x-text="bisaKirim ? 'Validasi Kuota & Minimum Order Terpenuhi' : 'E-PO Belum Dapat Dikirim'"></p>
                    <ul class="mt-0.5 list-disc space-y-0.5 pl-4 text-slate-600">
                        <li x-show="bisaKirim">Seluruh kuantitas berada dalam sisa kuota dan total memenuhi minimum order. E-PO siap dikirim ke Logistik Pusat.</li>
                        <li x-show="items.length === 0">Tambahkan minimal satu produk ke daftar pesanan.</li>
                        <li x-show="overCount > 0"><span x-text="overCount"></span> SKU melebihi sisa kuota. Turunkan kuantitas (auto-lock aktif).</li>
                        <li x-show="items.length > 0 && kurangMin">Pesanan harus kelipatan <span x-text="fmt(kpk)"></span> karton. Total saat ini <span x-text="fmt(total)"></span> karton; sesuaikan jumlah SKU agar pas.</li>
                    </ul>
                </div>
            </div>

            {{-- WAKTU PENGAJUAN DAN ETA --}}
            <div class="grid gap-2 rounded-xl border border-blue-200 bg-blue-50 p-4 text-xs text-blue-900">
                <p><b>Waktu pengajuan:</b> E-PO dapat diajukan kapan saja setelah kuota Forecast disetujui, selama target kedatangan 2–3 bulan ke depan dan saldo kuota mencukupi.</p>
                @if ($forecast)
                    <p><b>Target kedatangan:</b> {{ $tanggalEpo($forecast->periode, 'F Y') }}, mengikuti periode Forecast yang dipilih.</p>
                @endif
                <p>Logistik menetapkan jadwal perkiraan tiba saat membuat pengiriman. Tanggal perkiraan awal mengikuti bulan target Forecast; perkembangan terbaru dapat dipantau di Monitoring Pengiriman.</p>
            </div>

            <div class="flex flex-wrap justify-end gap-3">
                <button type="submit" name="aksi" value="draft" :disabled="overCount > 0 || adaKosong"
                        class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"><i class="fa-regular fa-floppy-disk mr-1"></i> Simpan Draft</button>
                <button type="submit" name="aksi" value="kirim" :disabled="!bisaKirim"
                        class="rounded-lg bg-red-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500"><i class="fa-solid fa-paper-plane mr-1"></i> Kirim E-PO</button>
            </div>
        </form>

        @if ($draft)
            <form method="POST" action="{{ route('e-po.distributor.hapus-epo', $draft) }}" class="flex justify-end" onsubmit="return confirm('Hapus draft E-PO {{ $draft->nomor_po }}?')">
                @csrf @method('DELETE')
                <button type="submit" class="rounded-lg border border-red-300 px-4 py-2.5 text-sm font-bold text-red-600 hover:bg-red-50"><i class="fa-regular fa-trash-can mr-1"></i> Hapus Draft E-PO</button>
            </form>
        @endif

        {{-- MODAL KATALOG --}}
        <div x-show="modal" style="display:none" class="print-area fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 sm:p-8" @keydown.escape.window="modal = false">
            <div class="katalog-sheet relative w-full max-w-4xl rounded-lg bg-white shadow-2xl" @click.outside="modal = false">
                <div class="print-hidden flex items-center justify-between rounded-t-lg border-b border-slate-200 bg-slate-100 px-5 py-2.5">
                    <p class="text-xs font-bold text-slate-600"><i class="fa-regular fa-file-lines mr-2 text-red-600"></i>Katalog_Produk_YFI.pdf</p>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="window.print()" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold hover:bg-slate-50"><i class="fa-solid fa-print mr-1"></i> Cetak</button>
                        <button type="button" @click="modal = false" class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-900">Tutup</button>
                    </div>
                </div>
                <div class="p-8">
                    <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-slate-800 pb-4">
                        <div class="flex items-center gap-3">
                            <div class="flex h-12 w-12 items-center justify-center rounded bg-red-600 text-2xl font-extrabold text-white">Y</div>
                            <div>
                                <p class="text-base font-extrabold uppercase">{{ $pabrik['nama'] }}</p>
                                <p class="max-w-sm text-[10px] text-slate-500">{{ $pabrik['alamat'] }}</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="text-lg font-extrabold tracking-wider text-red-600">KATALOG PRODUK</p>
                            <p class="text-[10px] text-slate-500">Forecast periode {{ $tanggalEpo($forecast->periode, 'F Y') }}</p>
                            <p class="text-[10px] text-slate-500">Distributor: {{ $distributor->nama }}</p>
                        </div>
                    </div>
                    <table class="mt-5 w-full border border-slate-300 text-xs">
                        <thead class="bg-slate-100 text-[10px] uppercase tracking-wider">
                            <tr>
                                <th class="px-3 py-2 text-left">No</th>
                                <th class="px-3 py-2 text-center w-12">Gambar</th>
                                <th class="px-3 py-2 text-left">Kode SKU</th>
                                <th class="px-3 py-2 text-left">Nama Produk</th>
                                <th class="px-3 py-2 text-left">Kategori</th>
                                <th class="px-3 py-2 text-right">Harga / Karton</th>
                                <th class="px-3 py-2 text-right">Kuota target ini</th>
                                <th class="px-3 py-2 text-right">Saldo sampai target</th>
                                <th class="print-hidden px-3 py-2 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <template x-for="(p, i) in katalog" :key="p.id">
                                <tr :class="p.sisa > 0 ? '' : 'text-slate-400'">
                                    <td class="px-3 py-2" x-text="i + 1"></td>
                                    <td class="px-3 py-2 text-center">
                                        <template x-if="p.gambar">
                                            <img :src="p.gambar" :alt="p.nama" class="w-8 h-8 rounded object-cover border border-slate-200 inline-block">
                                        </template>
                                        <template x-if="!p.gambar">
                                            <div class="w-8 h-8 rounded bg-slate-100 border border-slate-200 inline-flex items-center justify-center text-slate-400">
                                                <i class="fa-solid fa-box text-xs"></i>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="px-3 py-2 font-mono font-bold" :class="p.sisa > 0 ? 'text-red-600' : ''" x-text="p.kode"></td>
                                    <td class="px-3 py-2 font-semibold" x-text="p.nama"></td>
                                    <td class="px-3 py-2" x-text="p.kategori || '-'"></td>
                                    <td class="px-3 py-2 text-right">Rp <span x-text="fmt(p.harga)"></span></td>
                                    <td class="px-3 py-2 text-right" x-text="p.kuota > 0 ? fmt(p.kuota) : '-'"></td>
                                    <td class="px-3 py-2 text-right font-semibold" x-text="p.sisa > 0 ? fmt(p.sisa) : '-'"></td>
                                    <td class="print-hidden px-3 py-2 text-center">
                                        <span x-show="p.sisa <= 0" class="text-[10px]">tidak ada kuota</span>
                                        <span x-show="p.sisa > 0 && sudahAda(p)" style="display:none" class="text-[10px] font-bold text-emerald-600">&#10003; di daftar</span>
                                        <button type="button" x-show="p.sisa > 0 && !sudahAda(p)" style="display:none" @click="tambah(p)" class="rounded bg-red-600 px-2.5 py-1 text-[10px] font-bold text-white hover:bg-red-700">+ Tambah</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="mt-3 text-[10px] text-slate-500">
                        Harga dalam rupiah per karton. Minimum order <span x-text="fmt(minimum)"></span> karton (1 kontainer = <span x-text="fmt(kpk)"></span> karton). Hanya SKU dengan sisa kuota yang dapat dipesan.
                    </p>
                    <p class="mt-4 border-t border-slate-200 pt-2 text-[10px] text-slate-400">Dokumen dihasilkan otomatis oleh E-PO &amp; Forecasting Portal Waypoint &middot; {{ $tanggalEpo(now(), 'd/m/Y H:i') }}</p>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

<style>
    @media print {
        @page { size: A4; margin: 10mm; }
        body * { visibility: hidden; }
        .katalog-sheet, .katalog-sheet * { visibility: visible; }
        .print-area { position: absolute !important; inset: 0 !important; background: #fff !important; padding: 0 !important; overflow: visible !important; }
        .katalog-sheet { box-shadow: none !important; max-width: none !important; }
        .print-hidden { display: none !important; }
    }
</style>

@push('scripts')
<script>
    function epoInput(katalog, keranjang, minimum, kpk, galat) {
        return {
            katalog, items: keranjang, minimum, kpk, galat: galat || {}, modal: false, buka: false, cari: '',
            fmt(n) { return new Intl.NumberFormat('id-ID').format(Math.round(Number(n) || 0)); },
            produk(it) { return this.katalog.find(p => p.id === it.id) || { nama: '-', kode: '-', kategori: '', harga: 0, sisa: 0, gambar: null }; },
            sudahAda(p) { return this.items.some(it => it.id === p.id); },
            tambah(p) { if (!this.sudahAda(p) && p.sisa > 0) { this.items.push({ id: p.id, qty: p.sisa }); } this.cari = ''; this.buka = false; },
            hapus(it) { this.items = this.items.filter(x => x.id !== it.id); delete this.galat['qty.' + it.id]; },
            statusBaris(it) { const q = Number(it.qty || 0); if (q < 1) return 'kosong'; return q > this.produk(it).sisa ? 'over' : 'ok'; },
            get hasilCari() { const k = this.cari.trim().toLowerCase(); return this.katalog.filter(p => p.sisa > 0 && !this.sudahAda(p) && (k === '' || (p.kode + ' ' + p.nama + ' ' + (p.kategori || '')).toLowerCase().includes(k))); },
            get sisaTotal() { return this.katalog.reduce((a, p) => a + p.sisa, 0); },
            get total() { return this.items.reduce((a, it) => a + Number(it.qty || 0), 0); },
            get nilai() { return this.items.reduce((a, it) => a + Number(it.qty || 0) * this.produk(it).harga, 0); },
            get kontainer() { return this.total / this.kpk; },
            get kontainerPenuh() { return Math.floor(this.total / this.kpk); },
            get sisaKontainer() { const sisa = this.total % this.kpk; return sisa === 0 ? 0 : this.kpk - sisa; },
            get overCount() { return this.items.filter(it => this.statusBaris(it) === 'over').length; },
            get adaKosong() { return this.items.some(it => this.statusBaris(it) === 'kosong'); },
            get kurangMin() { return this.items.length > 0 && (this.total < this.minimum || this.total % this.kpk !== 0); },
            get bisaKirim() { return this.items.length > 0 && this.overCount === 0 && !this.adaKosong && this.total >= this.minimum && this.total % this.kpk === 0; },
            get pct() { return this.sisaTotal > 0 ? Math.min(100, Math.round(this.total / this.sisaTotal * 100)) : 0; },
            isiSemuaSaldo() {
                this.items = this.katalog.filter(p => p.sisa > 0).map(p => ({ id: p.id, qty: p.sisa }));
            },
            sesuaikanKontainer() {
                const target = this.kontainerPenuh * this.kpk;
                let tersisa = target;
                this.items = [...this.items]
                    .sort((a, b) => this.produk(b).prioritas - this.produk(a).prioritas)
                    .map(it => {
                        const qty = Math.min(this.produk(it).sisa, tersisa);
                        tersisa -= qty;
                        return { id: it.id, qty };
                    })
                    .filter(it => it.qty > 0);
            },
        };
    }
</script>
@endpush
@endsection