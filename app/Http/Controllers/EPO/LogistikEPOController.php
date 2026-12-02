<?php

namespace App\Http\Controllers\EPO;

use App\Http\Controllers\Controller;
use App\Models\DetailForecast;
use App\Models\Forecast;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\PurchaseOrder;
use App\Services\EpoService;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * E-PO sisi Logistik Pusat.
 *
 * SATUAN: karton (lihat catatan di DistributorEPOController). Kolom jumlah_karton /
 * jumlah_disetujui menyimpan jumlah KARTON.
 */
class LogistikEPOController extends Controller
{
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_DIAJUKAN = 'Diajukan';

    public const STATUS_DIPROSES = 'Diproses';

    public const STATUS_DISETUJUI = 'Disetujui';

    private const KARTON_PER_KONTAINER = EpoService::KARTON_PER_KONTAINER;

    private const MINIMUM_ORDER_KARTON = EpoService::MINIMUM_ORDER_KARTON;

    private const PABRIK = [
        'nama' => 'PT Yoke Food Industries Indonesia',
        'alamat' => 'Kawasan Industri Jababeka Blok F-12, Cikarang, Bekasi, Jawa Barat 17530',
        'plant' => 'Plant Cikarang #02',
        'termin' => '30 Hari Kalender - Bank Transfer',
    ];

    // ------------------------------------------------------------------
    // LAYAR 3 - Antrean forecast & E-PO
    // ------------------------------------------------------------------
    public function antrean(): View
    {
        $urut = "CASE status WHEN 'Diajukan' THEN 0 WHEN 'Diproses' THEN 1 ELSE 2 END";
        $forecasts = Forecast::query()->where('status', '!=', self::STATUS_DRAFT)
            ->with(['distributor.wilayah', 'detailForecastRecords.produk'])
            ->orderByRaw($urut)->orderByDesc('periode')->orderByDesc('tanggal_pengajuan')->limit(50)->get()
            ->each(fn (Forecast $f) => $f->setAttribute('totals', [
                'usulan' => (int) $f->detailForecastRecords->sum('jumlah_karton'),
                'disetujui' => (int) $f->detailForecastRecords->sum('jumlah_disetujui'),
                'nilai_usulan' => $f->detailForecastRecords->sum(fn (DetailForecast $d) => $d->jumlah_karton * (float) $d->produk->harga),
            ]));
        $poSelesaiIds = EpoService::purchaseOrderSelesaiIds();
        $relasiPo = [
            'forecast.distributor.wilayah',
            'detailPoRecordsAsPo.produk',
            'detailPoRecordsAsPo.detailPengirimanRecords.detailPenerimaanRecords',
        ];
        $poNonDraft = PurchaseOrder::query()->where('status', '!=', self::STATUS_DRAFT);
        $ringkasPo = function (PurchaseOrder $po): void {
            $po->setAttribute('total_karton', (int) $po->detailPoRecordsAsPo->sum('jumlah_karton'));
            $po->setAttribute('total_nilai', $po->detailPoRecordsAsPo->sum(
                fn ($detail) => $detail->jumlah_karton * (float) $detail->produk->harga
            ));
            $po->setAttribute('penerimaan', EpoService::ringkasanPenerimaanPo($po));
        };
        $pos = (clone $poNonDraft)->whereNotIn('id_po', $poSelesaiIds)
            ->with($relasiPo)->orderByRaw($urut)->orderByDesc('tanggal_pengajuan')->limit(50)->get()
            ->each($ringkasPo);
        $posSelesai = (clone $poNonDraft)->whereIn('id_po', $poSelesaiIds)
            ->with($relasiPo)->orderByDesc('tanggal_pengajuan')->limit(50)->get()
            ->each($ringkasPo);
        $statusForecastMenunggu = [self::STATUS_DIAJUKAN, self::STATUS_DIPROSES];
        $statusPoMenunggu = [self::STATUS_DIAJUKAN, self::STATUS_DIPROSES];

        return view('pages.e-po.logistik.antrean', $this->helperTampilan() + [
            'forecasts' => $forecasts,
            'pos' => $pos,
            'posSelesai' => $posSelesai,
            'kartonPerKontainer' => self::KARTON_PER_KONTAINER,
            'stats' => [
                'forecast_pending' => Forecast::query()->whereIn('status', $statusForecastMenunggu)->count(),
                'volume_antrean' => DetailForecast::query()
                    ->whereHas('forecast', fn ($query) => $query->whereIn('status', $statusForecastMenunggu))
                    ->sum('jumlah_karton'),
                'po_verifikasi' => PurchaseOrder::query()->whereIn('status', $statusPoMenunggu)->count(),
            ],
        ]);
    }

    // ------------------------------------------------------------------
    // LAYAR 4 - Detail forecast & penetapan kuota
    // ------------------------------------------------------------------
    public function detailForecast(Forecast $forecast): View
    {
        abort_if($forecast->status === self::STATUS_DRAFT, 404);
        $forecast->load(['distributor.wilayah', 'detailForecastRecords.produk', 'penyetuju']);

        $baris = $forecast->detailForecastRecords->sortBy(fn ($d) => $d->produk->kode_sku)->map(fn ($d) => [
            'id' => $d->id_detail_forecast, 'kode' => $d->produk->kode_sku, 'nama' => $d->produk->nama_produk,
            'harga' => (float) $d->produk->harga, 'usulan' => (int) $d->jumlah_karton,
            'kuota' => (int) old('kuota.'.$d->id_detail_forecast, $d->jumlah_disetujui ?? $d->jumlah_karton),
            'gambar' => $d->produk->url_gambar,
        ])->values();

        return view('pages.e-po.logistik.penetapan-kuota', $this->helperTampilan() + [
            'forecast' => $forecast, 'baris' => $baris,
            'editable' => in_array($forecast->status, [self::STATUS_DIAJUKAN, self::STATUS_DIPROSES], true),
            'catatan' => old('catatan', $forecast->catatan_penyesuaian ?? ''),
            'kartonPerKontainer' => self::KARTON_PER_KONTAINER,
        ]);
    }

    public function mulaiForecast(Request $request, Forecast $forecast): RedirectResponse
    {
        $pengguna = $this->penggunaLogistik($request);
        abort_unless($pengguna, 422, 'Akun Logistik Pusat tidak valid.');

        DB::transaction(function () use ($forecast, $pengguna) {
            $locked = Forecast::query()->whereKey($forecast->id_forecast)->lockForUpdate()->firstOrFail();
            if ($locked->status !== self::STATUS_DIAJUKAN) {
                throw ValidationException::withMessages(['status' => 'Forecast ini tidak sedang menunggu diproses.']);
            }
            $locked->update(['status' => self::STATUS_DIPROSES]);
            $this->catat($pengguna, 'Mulai proses forecast FC #'.$locked->id_forecast);
        });

        return redirect()->route('e-po.logistik.detail-forecast', $forecast)->with('success', 'Forecast ditandai sedang diproses.');
    }

    /** Simpan nilai kuota sebagai draft atau tetapkan nilai yang tampil pada formulir. */
    public function tetapkanKuota(Request $request, Forecast $forecast): RedirectResponse
    {
        $nilai = $request->validate([
            'aksi' => ['required', 'in:draft,setujui'],
            'kuota' => ['nullable', 'array'],
            'kuota.*' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], ['kuota.*.integer' => 'Kuota harus berupa bilangan bulat (karton).', 'catatan.max' => 'Catatan maksimal 255 karakter.']);
        $pengguna = $this->penggunaLogistik($request);
        abort_unless($pengguna, 422, 'Akun Logistik Pusat tidak valid.');
        $catatan = trim((string) ($nilai['catatan'] ?? ''));

        DB::transaction(function () use ($nilai, $forecast, $pengguna, $catatan) {
            EpoService::lockForecastsForPeriod($forecast->periode);
            $forecast = Forecast::query()->whereKey($forecast->id_forecast)->lockForUpdate()->with('detailForecastRecords.produk')->firstOrFail();
            if (! in_array($forecast->status, [self::STATUS_DIAJUKAN, self::STATUS_DIPROSES], true)) {
                throw ValidationException::withMessages(['kuota' => 'Forecast ini tidak lagi menunggu penetapan kuota.']);
            }
            $final = $nilai['aksi'] !== 'draft';

            // Tentukan kuota tiap SKU.
            $galat = [];
            $kuota = [];
            foreach ($forecast->detailForecastRecords as $detail) {
                $kuota[$detail->id_detail_forecast] = (int) ($nilai['kuota'][$detail->id_detail_forecast] ?? 0);
                if ($kuota[$detail->id_detail_forecast] > $detail->jumlah_karton) {
                    $galat['kuota.'.$detail->id_detail_forecast] = $detail->produk->kode_sku.': kuota tidak boleh melebihi usulan ('.number_format($detail->jumlah_karton, 0, ',', '.').' karton).';
                }
            }
            $total = array_sum($kuota);
            $dikurangi = $forecast->detailForecastRecords->contains(fn ($d) => $kuota[$d->id_detail_forecast] < $d->jumlah_karton);

            if ($final && $total < 1) {
                $galat['kuota'] = 'Total kuota harus lebih dari 0 karton.';
            }
            if ($final && $dikurangi && mb_strlen($catatan) < 5) {
                $galat['catatan'] = 'Isi catatan penyesuaian (minimal 5 karakter) karena ada kuota SKU yang dikurangi dari usulan.';
            }
            if ($galat) {
                throw ValidationException::withMessages($galat);
            }

            foreach ($forecast->detailForecastRecords as $detail) {
                $detail->update(['jumlah_disetujui' => $kuota[$detail->id_detail_forecast]]);
            }
            // Kolom catatan belum ada di ERD; bila ditambahkan (forecast.catatan_penyesuaian) otomatis ikut tersimpan.
            if (Schema::hasColumn('forecast', 'catatan_penyesuaian')) {
                $forecast->catatan_penyesuaian = $catatan !== '' ? $catatan : null;
                $forecast->save();
            }
            if ($final) {
                $forecast->update(['status' => self::STATUS_DISETUJUI, 'tanggal_disetujui' => now(), 'id_penyetuju' => $pengguna->id_pengguna]);
            }
            $this->catat($pengguna, ($final ? ($dikurangi ? 'Setujui kuota (disesuaikan) FC #' : 'Setujui kuota sesuai usulan FC #') : 'Simpan draft kuota FC #').$forecast->id_forecast);
            if ($catatan !== '') {
                $this->catat($pengguna, 'Catatan FC #'.$forecast->id_forecast.': '.$catatan);
            }
        });

        if ($nilai['aksi'] !== 'draft') {
            return redirect()->route('e-po.logistik.antrean')->with('success', 'Kuota ditetapkan. Distributor kini dapat membuat E-PO.');
        }

        return redirect()->route('e-po.logistik.detail-forecast', $forecast)->with('success', 'Draft penetapan kuota tersimpan.');
    }

    // ------------------------------------------------------------------
    // LAYAR 6 - Verifikasi E-PO + pratinjau dokumen PO resmi (siap cetak)
    // ------------------------------------------------------------------
    public function verifikasiEpo(PurchaseOrder $po): View
    {
        abort_if($po->status === self::STATUS_DRAFT, 404);
        $po->load(['forecast.distributor.wilayah', 'forecast.distributor.penggunaRecord', 'forecast.detailForecastRecords', 'forecast.purchaseOrderRecords.detailPoRecordsAsPo', 'detailPoRecordsAsPo.produk', 'penyetuju', 'pengirimanRecordsAsPo']);
        $pemeriksaan = $this->pemeriksaan($po);

        return view('pages.e-po.logistik.verifikasi-epo', $this->helperTampilan() + [
            'po' => $po, 'dok' => $this->dokumenPo($po), 'pemeriksaan' => $pemeriksaan,
            'semuaLolos' => collect($pemeriksaan)->every(fn ($p) => $p['lolos']),
            'pabrik' => self::PABRIK,
            'bisaDisetujui' => in_array($po->status, [self::STATUS_DIAJUKAN, self::STATUS_DIPROSES], true),
        ]);
    }

    public function mulaiEpo(Request $request, PurchaseOrder $po): RedirectResponse
    {
        $pengguna = $this->penggunaLogistik($request);
        abort_unless($pengguna, 422, 'Akun Logistik Pusat tidak valid.');

        DB::transaction(function () use ($po, $pengguna) {
            $locked = PurchaseOrder::query()->whereKey($po->id_po)->lockForUpdate()->firstOrFail();
            if ($locked->status !== self::STATUS_DIAJUKAN) {
                throw ValidationException::withMessages(['status' => 'E-PO ini tidak sedang menunggu diproses.']);
            }
            $locked->update(['status' => self::STATUS_DIPROSES]);
            $this->catat($pengguna, 'Mulai proses E-PO '.$locked->nomor_po);
        });

        return redirect()->route('e-po.logistik.verifikasi-epo', $po)->with('success', 'E-PO ditandai sedang diproses.');
    }

    public function setujuiEpo(Request $request, PurchaseOrder $po): RedirectResponse
    {
        $request->validate(['konfirmasi' => ['required', 'accepted']], [
            'konfirmasi.accepted' => 'Centang konfirmasi stok dan jadwal sebelum menyetujui.',
            'konfirmasi.required' => 'Centang konfirmasi stok dan jadwal sebelum menyetujui.',
        ]);
        $pengguna = $this->penggunaLogistik($request);
        abort_unless($pengguna, 422, 'Akun Logistik Pusat tidak valid.');

        $po->loadMissing('forecast');
        DB::transaction(function () use ($po, $pengguna) {
            EpoService::lockForecastsForPeriod($po->forecast->periode);
            $po = PurchaseOrder::query()->whereKey($po->id_po)->lockForUpdate()
                ->with(['forecast.distributor', 'forecast.detailForecastRecords', 'forecast.purchaseOrderRecords.detailPoRecordsAsPo', 'detailPoRecordsAsPo.produk'])->firstOrFail();
            if (! in_array($po->status, [self::STATUS_DIAJUKAN, self::STATUS_DIPROSES], true)) {
                throw ValidationException::withMessages(['konfirmasi' => 'E-PO ini tidak sedang menunggu verifikasi.']);
            }
            // Verifikasi ulang di server agar PO yang tidak valid tidak bisa disetujui.
            $gagal = collect($this->pemeriksaan($po))->where('lolos', false)->pluck('label');
            if ($gagal->isNotEmpty()) {
                throw ValidationException::withMessages(['konfirmasi' => 'E-PO belum lolos pemeriksaan: '.$gagal->implode('; ').'.']);
            }
            $po->update(['status' => self::STATUS_DISETUJUI, 'tanggal_disetujui' => now(), 'id_penyetuju' => $pengguna->id_pengguna]);
            $this->catat($pengguna, 'Setujui E-PO '.$po->nomor_po);
        });

        return redirect()->route('e-po.logistik.verifikasi-epo', $po)->with('success', 'E-PO '.$po->nomor_po.' disetujui. Dokumen PO resmi siap dicetak.');
    }

    // ------------------------------------------------------------------
    // Helper privat
    // ------------------------------------------------------------------
    private function helperTampilan(): array
    {
        return ['badge' => $this->badge(...)];
    }

    private function penggunaLogistik(Request $request): ?Pengguna
    {
        $pengguna = $request->user();

        return $pengguna instanceof Pengguna && $pengguna->status_aktif ? $pengguna : null;
    }

    /** @return list<array{label: string, lolos: bool}> */
    private function pemeriksaan(PurchaseOrder $po): array
    {
        $forecast = $po->forecast;
        $sisaKuota = EpoService::sisaKuota($forecast, $po->id_po);
        $total = (int) $po->detailPoRecordsAsPo->sum('jumlah_karton');

        return [
            ['label' => 'Kuantitas tiap SKU tidak melebihi saldo kuota kumulatif yang disetujui',
                'lolos' => $po->detailPoRecordsAsPo->every(fn ($d) => $d->jumlah_karton <= (int) ($sisaKuota[$d->id_produk] ?? 0))],
            ['label' => 'Setiap SKU memiliki kuota disetujui yang masih tersedia',
                'lolos' => $po->detailPoRecordsAsPo->every(fn ($d) => (int) ($sisaKuota[$d->id_produk] ?? 0) > 0)],
            ['label' => 'Total pesanan berupa kontainer penuh (kelipatan '.number_format(self::KARTON_PER_KONTAINER, 0, ',', '.').' karton)',
                'lolos' => EpoService::isFullContainerOrder($total)],
            ['label' => 'Forecast induk berstatus Disetujui', 'lolos' => $forecast->status === self::STATUS_DISETUJUI],
            ['label' => 'Distributor aktif dan memiliki nomor MoU', 'lolos' => (bool) $forecast->distributor->status_aktif && filled($forecast->distributor->nomor_mou)],
        ];
    }

    /** @return array{rows: list<array<string, mixed>>, total_karton: int, total_kontainer: float, total_nilai: float, kode_verifikasi: ?string} */
    private function dokumenPo(PurchaseOrder $po): array
    {
        $rows = $po->detailPoRecordsAsPo->sortBy(fn ($d) => $d->produk->kode_sku)->values()->map(fn ($detail, $i) => [
            'no' => $i + 1, 'kode' => $detail->produk->kode_sku, 'nama' => $detail->produk->nama_produk,
            'kategori' => $detail->produk->kategori, 'karton' => (int) $detail->jumlah_karton,
            'harga' => (float) $detail->produk->harga, 'subtotal' => $detail->jumlah_karton * (float) $detail->produk->harga,
            'gambar' => $detail->produk->url_gambar,
        ]);
        $totalKarton = (int) $rows->sum('karton');

        return [
            'rows' => $rows->all(), 'total_karton' => $totalKarton,
            'total_kontainer' => $totalKarton / self::KARTON_PER_KONTAINER, 'total_nilai' => (float) $rows->sum('subtotal'),
            'kode_verifikasi' => $po->status === self::STATUS_DISETUJUI
                ? implode('-', str_split(strtoupper(substr(hash('sha256', $po->nomor_po.'|'.$po->id_po.'|'.$po->tanggal_disetujui), 0, 12)), 4))
                : null,
        ];
    }

    private function catat(Pengguna $pengguna, string $aksi): void
    {
        LogAktivitas::query()->create(['id_pengguna' => $pengguna->id_pengguna, 'modul' => 'E-PO',
            'aksi' => Str::limit($aksi, 60, ''), 'waktu' => now()]);
    }

    private function tanggal(?CarbonInterface $tanggal, string $format = 'd F Y'): string
    {
        return $tanggal ? $tanggal->copy()->locale('id')->translatedFormat($format) : '-';
    }

    /** @return array{label: string, class: string} */
    private function badge(string $status, string $jenis = 'forecast'): array
    {
        $po = $jenis === 'po';

        return match ($status) {
            self::STATUS_DRAFT => ['label' => 'Draft', 'class' => 'bg-slate-100 text-slate-600'],
            self::STATUS_DIAJUKAN => ['label' => $po ? 'Menunggu Verifikasi' : 'Menunggu Penetapan Kuota', 'class' => 'bg-amber-50 text-amber-700'],
            self::STATUS_DIPROSES => ['label' => 'Sedang Diproses', 'class' => 'bg-blue-50 text-blue-700'],
            self::STATUS_DISETUJUI => ['label' => $po ? 'PO Terbit' : 'Kuota Ditetapkan', 'class' => 'bg-emerald-50 text-emerald-700'],
            default => ['label' => $status, 'class' => 'bg-slate-100 text-slate-600'],
        };
    }
}
