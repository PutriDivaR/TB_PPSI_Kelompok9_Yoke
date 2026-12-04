@extends('layouts.app')
@section('title', 'Pelaporan & Stok')
@section('module_title', 'Pelaporan & Stok')

@section('content')
<div id="pelaporan-app" class="space-y-6" data-start="{{ $start }}" data-end="{{ $end }}">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Pelaporan Penjualan & Stok</h1>
            <p id="report-scope" class="mt-2 text-sm text-slate-500"></p>
        </div>
        <div id="report-actions" class="hidden flex-wrap gap-2">
            <a id="print-link" target="_blank" rel="noopener" class="rounded-lg border border-slate-300 bg-white px-5 py-3 text-xs font-bold text-slate-700 hover:bg-slate-50">Cetak / Simpan PDF</a>
            <a id="export-link" class="rounded-lg bg-red-600 px-5 py-3 text-xs font-bold text-white hover:bg-red-700">Ekspor CSV</a>
        </div>
    </div>

    <div id="notice" class="hidden rounded-xl border p-4 text-sm" role="status"></div>
    <div id="auth-warning" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
        Sesi login tidak tersedia untuk API Pelaporan. Silakan <a class="font-bold underline" href="{{ route('login') }}">login</a>, lalu buka kembali halaman ini.
    </div>

    <div id="report-content" class="hidden space-y-6">
        <form id="filter-form" novalidate class="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 md:grid-cols-2 xl:grid-cols-6">
            <div><label for="mulai" class="mb-2 block text-xs font-bold text-slate-600">Tanggal mulai</label><input id="mulai" name="mulai" type="date" value="{{ $start }}" required class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"></div>
            <div><label for="selesai" class="mb-2 block text-xs font-bold text-slate-600">Tanggal akhir</label><input id="selesai" name="selesai" type="date" value="{{ $end }}" required class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"></div>
            <div id="distributor-filter-wrap" class="hidden"><label for="filter-distributor" class="mb-2 block text-xs font-bold text-slate-600">Distributor</label><select id="filter-distributor" name="id_distributor" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"><option value="">Semua distributor</option></select></div>
            <div><label for="fiskal" class="mb-2 block text-xs font-bold text-slate-600">Tahun fiskal</label><select id="fiskal" name="id_tahun_fiskal" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"><option value="">Rentang tanggal</option></select></div>
            <div><label for="filter-product" class="mb-2 block text-xs font-bold text-slate-600">Produk</label><select id="filter-product" name="id_produk" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"><option value="">Semua produk</option></select></div>
            <div class="flex items-end"><button id="apply-filter" type="submit" class="w-full cursor-pointer rounded-lg bg-red-600 px-4 py-3 text-xs font-bold text-white disabled:cursor-wait disabled:opacity-60">Terapkan Filter</button></div>
            <p id="filter-status" role="status" aria-live="polite" class="col-span-full hidden text-sm"></p>
        </form>

        <div class="grid gap-4 md:grid-cols-3">
            <article class="rounded-xl border border-slate-200 bg-white p-6"><p class="text-xs font-bold text-slate-500">SELL-IN</p><p id="total-sell-in" class="mt-4 text-3xl font-bold">—</p><p class="mt-2 text-xs text-slate-500">Karton menurut catatan invoice penjualan</p></article>
            <article class="rounded-xl border border-slate-200 bg-white p-6"><p class="text-xs font-bold text-slate-500">SELL-OUT</p><p id="total-sell-out" class="mt-4 text-3xl font-bold">—</p><p class="mt-2 text-xs text-slate-500">Karton terjual distributor</p></article>
            <article class="rounded-xl border border-slate-200 bg-white p-6"><p class="text-xs font-bold text-slate-500">CAKUPAN</p><p id="total-coverage" class="mt-4 text-3xl font-bold">—</p><p class="mt-2 text-xs text-slate-500">Produk · distributor</p></article>
        </div>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="border-b border-slate-100 p-5"><h2 class="text-sm font-bold">Tren bulanan</h2><p class="mt-1 text-xs text-slate-500">Jumlah Sell-In dan Sell-Out berdasarkan rentang filter.</p></div>
            <div class="p-5">
                <svg id="trend-chart" viewBox="0 0 760 260" class="h-64 w-full" role="img" aria-label="Grafik tren bulanan Sell-In dan Sell-Out"></svg>
                <div class="mt-3 flex flex-wrap gap-5 text-xs text-slate-600"><span class="inline-flex items-center gap-2"><i class="h-3 w-3 rounded-sm bg-red-600"></i>Sell-In</span><span class="inline-flex items-center gap-2"><i class="h-3 w-3 rounded-sm bg-sky-600"></i>Sell-Out</span></div>
            </div>
            <div class="overflow-x-auto"><table class="w-full whitespace-nowrap text-left text-xs"><thead class="bg-slate-50 uppercase text-slate-500"><tr><th class="px-5 py-3">Bulan</th><th class="px-5 py-3">Sell-In (karton)</th><th class="px-5 py-3">Sell-Out (karton)</th></tr></thead><tbody id="trend-body" class="divide-y divide-slate-100"></tbody></table></div>
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="border-b border-slate-100 p-5">
                <h2 class="text-sm font-bold">Tren stok bulanan</h2>
                <p class="mt-1 text-xs text-slate-500">Total dari catatan stok terakhir tiap produk dan distributor dalam bulan dan rentang filter. Cakupan bisa berbeda tiap bulan.</p>
            </div>
            <div class="p-5">
                <svg id="stock-trend-chart" viewBox="0 0 760 260" class="h-64 w-full" role="img" aria-label="Grafik stok fisik dan stok layak jual bulanan"></svg>
                <div class="mt-3 flex flex-wrap gap-5 text-xs text-slate-600">
                    <span class="inline-flex items-center gap-2"><i class="h-3 w-3 rounded-sm bg-indigo-700"></i>Stok fisik</span>
                    <span class="inline-flex items-center gap-2"><i class="h-3 w-3 rounded-sm bg-emerald-600"></i>Stok layak jual</span>
                </div>
            </div>
            <div class="overflow-x-auto"><table class="w-full whitespace-nowrap text-left text-xs"><thead class="bg-slate-50 uppercase text-slate-500"><tr><th class="px-5 py-3">Bulan</th><th class="px-5 py-3">Stok fisik (karton)</th><th class="px-5 py-3">Stok layak jual (karton)</th><th class="px-5 py-3">Cakupan produk × distributor</th></tr></thead><tbody id="stock-trend-body" class="divide-y divide-slate-100"></tbody></table></div>
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="border-b border-slate-100 p-5"><h2 class="text-sm font-bold">Rekonsiliasi per Distributor & Produk</h2><p class="mt-1 text-xs text-slate-500">Jika stok hasil hitung negatif, periksa saldo awal, penerimaan baik, dan Sell-Out yang tercatat.</p></div>
            <div class="overflow-x-auto"><table class="w-full whitespace-nowrap text-left text-xs"><thead class="bg-slate-50 uppercase text-slate-500"><tr><th class="px-4 py-3">Distributor / SKU</th><th class="px-4 py-3">Sell-In</th><th class="px-4 py-3">Sell-Out</th><th class="px-4 py-3">Stok fisik</th><th class="px-4 py-3">Layak jual</th><th class="px-4 py-3">Tanggal stok</th><th class="px-4 py-3">Ekspektasi layak jual</th><th class="px-4 py-3">Selisih</th><th class="px-4 py-3">Status</th></tr></thead><tbody id="summary-body" class="divide-y divide-slate-100"></tbody></table></div>
        </section>

        <div id="entry-forms" class="hidden grid gap-6 xl:grid-cols-2">
            <form id="sell-out-form" class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
                <h2 class="font-bold">Catat Sell-Out</h2><p class="text-xs text-slate-500">Distributor diambil dari akun yang login.</p>
                <label class="block text-xs font-semibold" for="sale-product">Produk / SKU</label><select id="sale-product" name="id_produk" required class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"><option value="">Pilih produk</option></select>
                <div class="grid gap-4 md:grid-cols-2"><div><label class="mb-2 block text-xs font-semibold" for="sale-date">Tanggal penjualan</label><input id="sale-date" name="tanggal" type="date" required value="{{ now()->format('Y-m-d') }}" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"></div><div><label class="mb-2 block text-xs font-semibold" for="sale-qty">Jumlah (karton)</label><input id="sale-qty" name="jumlah" type="number" required min="1" step="1" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"></div></div>
                <label class="block text-xs font-semibold" for="sale-channel">Kanal</label><select id="sale-channel" name="kanal" required class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"><option>Retail</option><option>General Trade</option><option>Modern Trade</option></select>
                <button type="submit" class="w-full cursor-pointer rounded-lg bg-red-600 px-4 py-3 text-xs font-bold text-white disabled:cursor-wait disabled:opacity-60">Simpan Sell-Out</button>
                <p data-submit-status role="status" aria-live="polite" class="hidden text-sm"></p>
            </form>
            <form id="stock-form" class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
                <h2 class="font-bold">Catat Stok Gudang</h2><p class="text-xs text-slate-500">Masukkan hasil hitung gudang. Catatan produk pada tanggal yang sama akan diperbarui.</p>
                <label class="block text-xs font-semibold" for="stock-product">Produk / SKU</label><select id="stock-product" name="id_produk" required class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"><option value="">Pilih produk</option></select>
                <label class="block text-xs font-semibold" for="stock-date">Tanggal pengecekan stok</label><input id="stock-date" name="periode" type="date" required value="{{ now()->format('Y-m-d') }}" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm">
                <div class="grid gap-4 md:grid-cols-2"><div><label class="mb-2 block text-xs font-semibold" for="physical">Stok fisik (karton)</label><input id="physical" name="stok_fisik" type="number" required min="0" step="1" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"></div><div><label class="mb-2 block text-xs font-semibold" for="saleable">Stok layak jual (karton)</label><input id="saleable" name="stok_layak_jual" type="number" required min="0" step="1" class="w-full rounded-lg border border-slate-300 p-2.5 text-sm"></div></div>
                <p class="text-xs text-slate-500">Stok layak jual paling banyak sama dengan stok fisik. Sistem memakai jumlah barang baik yang diterima untuk menghitung ekspektasi stok.</p>
                <button type="submit" class="w-full cursor-pointer rounded-lg bg-slate-800 px-4 py-3 text-xs font-bold text-white disabled:cursor-wait disabled:opacity-60">Simpan Catatan Stok</button>
                <p data-submit-status role="status" aria-live="polite" class="hidden text-sm"></p>
            </form>
        </div>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="border-b border-slate-100 p-5"><h2 class="text-sm font-bold">Riwayat Sell-Out</h2></div>
            <div class="overflow-x-auto"><table class="w-full whitespace-nowrap text-left text-xs"><thead class="bg-slate-50 uppercase text-slate-500"><tr><th class="px-5 py-3">Tanggal</th><th class="px-5 py-3">Distributor</th><th class="px-5 py-3">Produk / SKU</th><th class="px-5 py-3">Kanal</th><th class="px-5 py-3">Karton</th></tr></thead><tbody id="sell-out-body" class="divide-y divide-slate-100"></tbody></table></div>
            <div class="flex items-center justify-between p-4 text-xs"><button id="sell-out-prev" class="rounded border px-3 py-2">Sebelumnya</button><span id="sell-out-page" class="text-slate-500"></span><button id="sell-out-next" class="rounded border px-3 py-2">Berikutnya</button></div>
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="border-b border-slate-100 p-5"><h2 class="text-sm font-bold">Riwayat Stok Gudang</h2></div>
            <div class="overflow-x-auto"><table class="w-full whitespace-nowrap text-left text-xs"><thead class="bg-slate-50 uppercase text-slate-500"><tr><th class="px-5 py-3">Tanggal</th><th class="px-5 py-3">Distributor</th><th class="px-5 py-3">Produk / SKU</th><th class="px-5 py-3">Stok fisik</th><th class="px-5 py-3">Stok layak jual</th></tr></thead><tbody id="stock-body" class="divide-y divide-slate-100"></tbody></table></div>
            <div class="flex items-center justify-between p-4 text-xs"><button id="stock-prev" class="rounded border px-3 py-2">Sebelumnya</button><span id="stock-page" class="text-slate-500"></span><button id="stock-next" class="rounded border px-3 py-2">Berikutnya</button></div>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('pelaporan-app');
    const content = document.getElementById('report-content');
    const warning = document.getElementById('auth-warning');
    const notice = document.getElementById('notice');
    const filterForm = document.getElementById('filter-form');
    const byId = (id) => document.getElementById(id);
    const state = { role: null, sellOutPage: 1, stockPage: 1, appliedFilters: null };
    let reportRequestId = 0;
    let pendingFilter = null;
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const number = (value) => value === null || value === undefined ? '—' : new Intl.NumberFormat('id-ID').format(value);
    const api = async (url, options = {}) => {
        const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', ...(options.headers || {}) } });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            const message = payload.message || (payload.errors ? Object.values(payload.errors).flat().join(' ') : `Permintaan gagal (${response.status}).`);
            const error = new Error(message); error.status = response.status; throw error;
        }
        return payload;
    };
    const loadReference = async (path) => {
        const items = [];
        let page = 1;
        let lastPage;
        do {
            const result = await api(`${path}?per_page=100&page=${page}`);
            items.push(...result.data);
            lastPage = result.meta.last_page;
            page++;
        } while (page <= lastPage);
        return items;
    };
    const showNotice = (message, ok = false) => {
        notice.textContent = message;
        notice.className = `rounded-xl border p-4 text-sm ${ok ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'}`;
        notice.classList.remove('hidden');
    };
    const filters = () => {
        const params = new URLSearchParams();
        for (const name of ['mulai', 'selesai', 'id_tahun_fiskal', 'id_distributor', 'id_produk']) {
            const value = filterForm.elements[name]?.value;
            if (value) params.set(name, value);
        }
        return params;
    };
    const fillSelect = (select, items, valueOf, labelOf, firstLabel) => {
        select.innerHTML = `<option value="">${esc(firstLabel)}</option>` + items.map((item) => `<option value="${esc(valueOf(item))}">${esc(labelOf(item))}</option>`).join('');
    };
    const setRows = (target, rows, emptyText, render) => {
        target.innerHTML = rows.length ? rows.map(render).join('') : `<tr><td colspan="9" class="p-8 text-center text-slate-500">${esc(emptyText)}</td></tr>`;
    };
    const renderSummary = (rows) => setRows(byId('summary-body'), rows, 'Belum ada data laporan untuk filter ini.', (row) => `<tr>
        <td class="px-4 py-4"><strong>${esc(row.distributor)}</strong><div class="mt-1 text-slate-500">${esc(row.sku)} · ${esc(row.produk)}</div></td>
        <td class="px-4 py-4">${number(row.sell_in)}</td><td class="px-4 py-4">${number(row.sell_out)}</td><td class="px-4 py-4">${number(row.stok_fisik)}</td><td class="px-4 py-4">${number(row.stok_layak_jual)}</td><td class="px-4 py-4">${esc(row.tanggal_stok || '—')}</td><td class="px-4 py-4">${number(row.ekspektasi_layak_jual)}</td><td class="px-4 py-4">${number(row.selisih)}</td><td class="px-4 py-4"><span class="rounded-full bg-slate-100 px-3 py-1 font-semibold">${esc(row.status)}</span></td></tr>`);
    const renderSellOut = (rows) => setRows(byId('sell-out-body'), rows, 'Belum ada transaksi Sell-Out pada filter ini.', (row) => `<tr><td class="px-5 py-4">${esc(row.tanggal)}</td><td class="px-5 py-4">${esc(row.distributor.nama)}</td><td class="px-5 py-4">${esc(row.produk.nama_produk)} <span class="text-slate-500">(${esc(row.produk.kode_sku)})</span></td><td class="px-5 py-4">${esc(row.kanal)}</td><td class="px-5 py-4">${number(row.jumlah)}</td></tr>`);
    const renderStock = (rows) => setRows(byId('stock-body'), rows, 'Belum ada snapshot stok pada filter ini.', (row) => `<tr><td class="px-5 py-4">${esc(row.periode)}</td><td class="px-5 py-4">${esc(row.distributor.nama)}</td><td class="px-5 py-4">${esc(row.produk.nama_produk)} <span class="text-slate-500">(${esc(row.produk.kode_sku)})</span></td><td class="px-5 py-4">${number(row.stok_fisik)}</td><td class="px-5 py-4">${number(row.stok_layak_jual)}</td></tr>`);
    const renderTrendChart = (chartId, items, series) => {
        const svg = byId(chartId);
        const ns = 'http://www.w3.org/2000/svg';
        svg.replaceChildren();
        const add = (tag, attrs, value = null) => {
            const element = document.createElementNS(ns, tag);
            Object.entries(attrs).forEach(([key, item]) => element.setAttribute(key, String(item)));
            if (value !== null) element.textContent = value;
            svg.appendChild(element);
            return element;
        };
        if (!items.some((item) => series.some(({ key }) => item[key] != null))) {
            add('text', { x: 380, y: 130, 'text-anchor': 'middle', fill: '#64748b', 'font-size': 14 }, 'Belum ada tren pada periode ini.');
            return;
        }

        const width = 760, height = 260, left = 58, right = 18, top = 18, bottom = 50;
        const plotWidth = width - left - right, plotHeight = height - top - bottom;
        const maxValue = items.reduce((max, item) => Math.max(max, ...series.map(({ key }) => Number(item[key]) || 0)), 4);
        const step = maxValue / 4;
        for (let tick = 0; tick <= 4; tick++) {
            const value = step * tick;
            const y = top + plotHeight - (value / maxValue) * plotHeight;
            add('line', { x1: left, y1: y, x2: width - right, y2: y, stroke: '#e2e8f0', 'stroke-width': 1 });
            add('text', { x: left - 10, y: y + 4, 'text-anchor': 'end', fill: '#64748b', 'font-size': 10 }, number(Math.round(value)));
        }
        const cellWidth = plotWidth / items.length;
        const barWidth = Math.min(24, cellWidth * 0.28);
        items.forEach((item, index) => {
            const center = left + cellWidth * (index + 0.5);
            series.forEach(({ key, color, label }, position) => {
                const value = item[key];
                if (value == null) return;
                const x = center + (position === 0 ? -barWidth - 2 : 2);
                const barHeight = Math.max(1, (value / maxValue) * plotHeight);
                const bar = add('rect', { x, y: top + plotHeight - barHeight, width: barWidth, height: Math.max(0, barHeight), rx: 3, fill: color });
                const title = document.createElementNS(ns, 'title');
                title.textContent = `${label} ${item.period}: ${number(value)} karton`;
                bar.appendChild(title);
            });
            add('text', { x: center, y: height - 18, 'text-anchor': 'middle', fill: '#475569', 'font-size': 10 }, item.period);
        });
    };
    const renderPage = (prefix, meta, current, setPage, load) => {
        byId(`${prefix}-page`).textContent = `Halaman ${meta.current_page} dari ${meta.last_page} · ${meta.total} data`;
        byId(`${prefix}-prev`).disabled = meta.current_page <= 1;
        byId(`${prefix}-next`).disabled = meta.current_page >= meta.last_page;
        const goToPage = (page) => {
            if (pendingFilter) return;
            setPage(page);
            load().catch((error) => showNotice(error.message));
        };
        byId(`${prefix}-prev`).onclick = () => goToPage(current - 1);
        byId(`${prefix}-next`).onclick = () => goToPage(current + 1);
    };
    const makeUrl = (path, filters, page) => {
        const params = new URLSearchParams(filters);
        if (page) { params.set('page', page); params.set('per_page', 10); }
        return `${path}?${params.toString()}`;
    };
    const loadReports = async (params = state.appliedFilters ?? filters()) => {
        const requestId = ++reportRequestId;
        const { sellOutPage, stockPage } = state;
        notice.classList.add('hidden');
        const results = await Promise.all([
            api(`/api/v1/reports/dashboard?${params}`),
            api(`/api/v1/reports/summary?${params}`),
            api(makeUrl('/api/v1/reports/sell-out', params, sellOutPage)),
            api(makeUrl('/api/v1/reports/stock', params, stockPage)),
        ]).catch((error) => {
            if (requestId === reportRequestId) throw error;
        });
        if (requestId !== reportRequestId) return;
        const [dashboard, summary, sellOut, stock] = results;
        byId('total-sell-in').textContent = `${number(dashboard.data.totals.sell_in)} karton`;
        byId('total-sell-out').textContent = `${number(dashboard.data.totals.sell_out)} karton`;
        byId('total-coverage').textContent = `${dashboard.data.totals.products} · ${dashboard.data.totals.distributors}`;
        renderTrendChart('trend-chart', dashboard.data.trend, [
            { key: 'sell_in', color: '#dc2626', label: 'Sell-In' },
            { key: 'sell_out', color: '#0284c7', label: 'Sell-Out' },
        ]);
        renderTrendChart('stock-trend-chart', dashboard.data.stock_trend, [
            { key: 'stok_fisik', color: '#4338ca', label: 'Stok fisik' },
            { key: 'stok_layak_jual', color: '#059669', label: 'Stok layak jual' },
        ]);
        setRows(byId('stock-trend-body'), dashboard.data.stock_trend, 'Belum ada catatan stok.', (item) => `<tr><td class="px-5 py-3">${esc(item.period)}</td><td class="px-5 py-3">${number(item.stok_fisik)}</td><td class="px-5 py-3">${number(item.stok_layak_jual)}</td><td class="px-5 py-3">${number(item.snapshot_count)}</td></tr>`);
        setRows(byId('trend-body'), dashboard.data.trend, 'Belum ada tren pada periode ini.', (item) => `<tr><td class="px-5 py-3">${esc(item.period)}</td><td class="px-5 py-3">${number(item.sell_in)}</td><td class="px-5 py-3">${number(item.sell_out)}</td></tr>`);
        renderSummary(summary.data);
        renderSellOut(sellOut.data);
        renderStock(stock.data);
        renderPage('sell-out', sellOut.meta, sellOutPage, (page) => state.sellOutPage = page, loadReports);
        renderPage('stock', stock.meta, stockPage, (page) => state.stockPage = page, loadReports);
        byId('export-link').href = `/api/v1/reports/export?${params}`;
        byId('print-link').href = `/api/v1/reports/print?${params}`;
        byId('report-actions').classList.replace('hidden', 'flex');
        history.replaceState({}, '', `${location.pathname}?${params}`);
        state.appliedFilters = params;
        return summary.data.length;
    };
    const submitJson = async (form, endpoint) => {
        const values = Object.fromEntries(new FormData(form).entries());
        for (const name of ['id_produk', 'jumlah', 'stok_fisik', 'stok_layak_jual']) if (values[name] !== undefined) values[name] = Number(values[name]);
        const csrf = await api('/api/v1/auth/csrf');
        await api(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf.csrf_token }, body: JSON.stringify(values) });
        return values;
    };
    filterForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = byId('apply-filter');
        if (button.disabled) return;

        const message = byId('filter-status');
        const showFilterStatus = (text, error = false) => {
            message.textContent = text;
            message.className = `col-span-full text-sm ${error ? 'text-red-700' : 'text-slate-700'}`;
        };
        const params = filters();
        const start = params.get('mulai');
        const end = params.get('selesai');
        if (!start || !end) {
            showFilterStatus('Isi tanggal mulai dan tanggal akhir.', true);
            byId(start ? 'selesai' : 'mulai').focus();
            return;
        }
        if (start > end) {
            showFilterStatus('Tanggal akhir harus sama atau setelah tanggal mulai.', true);
            byId('selesai').focus();
            return;
        }

        const previousPages = [state.sellOutPage, state.stockPage];
        state.sellOutPage = 1;
        state.stockPage = 1;
        button.disabled = true;
        showFilterStatus('Memuat laporan…');
        pendingFilter = loadReports(params);
        try {
            const count = await pendingFilter;
            showFilterStatus(`Filter diterapkan untuk ${start} sampai ${end}. ${count ? `${count} baris rekonsiliasi.` : 'Tidak ada data untuk filter ini.'}`);
        } catch (error) {
            [state.sellOutPage, state.stockPage] = previousPages;
            showFilterStatus(error.message, true);
        } finally {
            pendingFilter = null;
            button.disabled = false;
        }
    });
    byId('fiskal').addEventListener('change', (event) => {
        const option = event.target.selectedOptions[0];
        if (option.dataset.start) byId('mulai').value = option.dataset.start;
        if (option.dataset.end) byId('selesai').value = option.dataset.end;
    });
    const bindEntryForm = (formId, endpoint, successMessage) => {
        const form = byId(formId);
        const button = form.querySelector('button[type="submit"]');
        const status = form.querySelector('[data-submit-status]');
        const showStatus = (message, error = false) => {
            status.textContent = message;
            status.className = `text-sm ${error ? 'text-red-700' : 'text-slate-700'}`;
        };
        form.addEventListener('invalid', () => {
            showStatus('Lengkapi produk, tanggal, dan jumlah sesuai petunjuk pada kolom.', true);
        }, true);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (button.disabled) return;
            button.disabled = true;
            showStatus('Menyimpan…');
            try {
                const saved = await submitJson(form, endpoint);
                if (form.elements.jumlah) form.elements.jumlah.value = '';
                const active = state.appliedFilters ?? filters();
                const date = saved.tanggal ?? saved.periode;
                const selectedProduct = active.get('id_produk');
                const outsideFilters = date < active.get('mulai') || date > active.get('selesai')
                    || (selectedProduct && Number(selectedProduct) !== saved.id_produk);
                showStatus(outsideFilters
                    ? `${successMessage} Catatan tanggal ${date} berada di luar filter aktif. Sesuaikan tanggal dan produk untuk melihatnya.`
                    : successMessage);
                try {
                    if (pendingFilter) await pendingFilter.catch(() => {});
                    state.sellOutPage = 1;
                    state.stockPage = 1;
                    await loadReports();
                } catch {
                    showStatus(`${successMessage} Muat ulang halaman untuk memperbarui laporan.`);
                }
            } catch (error) {
                showStatus(error.message, true);
            } finally {
                button.disabled = false;
            }
        });
    };
    bindEntryForm('sell-out-form', '/api/v1/reports/sell-out', 'Sell-Out berhasil disimpan.');
    bindEntryForm('stock-form', '/api/v1/reports/stock', 'Catatan stok berhasil disimpan.');

    (async () => {
        try {
            const profile = (await api('/api/v1/auth/me')).data;
            state.role = profile.role;
            const canFilterDistributor = profile.role === 'SAM';
            byId('report-scope').textContent = canFilterDistributor
                ? 'Penjualan dan stok distributor wilayah Sumatera Barat.'
                : `Pencatatan dan laporan untuk ${profile.distributor?.name ?? 'distributor Anda'}.`;
            const [products, yearsPayload, distributors] = await Promise.all([
                loadReference('/api/v1/reference/products'),
                api('/api/v1/reference/fiscal-years'),
                canFilterDistributor ? loadReference('/api/v1/reference/distributors') : [],
            ]);
            const years = yearsPayload.data;
            fillSelect(byId('filter-product'), products, (item) => item.id, (item) => `${item.sku} — ${item.name}`, 'Semua produk');
            fillSelect(byId('sale-product'), products, (item) => item.id, (item) => `${item.sku} — ${item.name}`, 'Pilih produk');
            fillSelect(byId('stock-product'), products, (item) => item.id, (item) => `${item.sku} — ${item.name}`, 'Pilih produk');
            if (products.length === 1) {
                byId('sale-product').value = products[0].id;
                byId('stock-product').value = products[0].id;
            }
            byId('fiskal').innerHTML = '<option value="">Rentang tanggal</option>' + years.map((year) => `<option value="${year.id_tahun_fiskal}" data-start="${esc(String(year.tanggal_mulai).slice(0,10))}" data-end="${esc(String(year.tanggal_selesai).slice(0,10))}">${esc(String(year.tanggal_mulai).slice(0,4))}/${esc(String(year.tanggal_selesai).slice(0,4))}</option>`).join('');
            if (canFilterDistributor) {
                fillSelect(byId('filter-distributor'), distributors, (item) => item.id, (item) => item.name, 'Semua distributor');
                byId('distributor-filter-wrap').classList.remove('hidden');
            }
            if (profile.role === 'Distributor') byId('entry-forms').classList.remove('hidden');
            content.classList.remove('hidden');
            const initial = new URLSearchParams(location.search);
            for (const name of ['mulai', 'selesai', 'id_tahun_fiskal', 'id_distributor', 'id_produk']) {
                if (initial.has(name) && filterForm.elements[name]) filterForm.elements[name].value = initial.get(name);
            }
            const fiscalOption = byId('fiskal').selectedOptions[0];
            if (!initial.has('mulai')) byId('mulai').value = fiscalOption?.dataset.start ?? root.dataset.start;
            if (!initial.has('selesai')) byId('selesai').value = fiscalOption?.dataset.end ?? root.dataset.end;
            if (initial.has('page')) state.sellOutPage = Number(initial.get('page')) || 1;
            await loadReports();
        } catch (error) {
            if (error.status === 401) warning.classList.remove('hidden');
            else showNotice(error.message);
        }
    })();
});
</script>
@endpush
