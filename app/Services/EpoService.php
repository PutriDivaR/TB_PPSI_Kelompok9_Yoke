<?php

namespace App\Services;

use App\Models\DetailForecast;
use App\Models\DetailPenerimaan;
use App\Models\DetailPo;
use App\Models\Forecast;
use App\Models\Pengiriman;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\SellOut;
use App\Models\StokGudang;
use App\Models\TahunFiskal;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class EpoService
{
    public const KARTON_PER_KONTAINER = 2000;

    public const MINIMUM_ORDER_KARTON = 2000;

    public const LEAD_TIME_MIN_MONTHS = 2;

    public const LEAD_TIME_MAX_MONTHS = 3;

    public const ROLLING_PLANNING_MAX_MONTHS = 7;

    public const BULAN_RIWAYAT_PENJUALAN = 3;

    /**
     * Predict one target month from the same completed calendar month in up to three prior fiscal years.
     *
     * @return array{tahun_historis: list<array{label: string, bulan_label: string}>, produk: array<int, array{histori_bulan: list<?int>, prediksi: ?int, sumber: string}>}
     */
    public static function hitungPrediksiBulanan(
        int $distributorId,
        TahunFiskal $tahunFiskal,
        CarbonInterface $periode
    ): array {
        $target = CarbonImmutable::instance($periode)->startOfMonth();
        $asOf = CarbonImmutable::now();
        $bulanHistorisUntuk = static function (TahunFiskal $tahun) use ($target): CarbonImmutable {
            $bulanHistoris = CarbonImmutable::createFromDate(
                $tahun->tanggal_mulai->year,
                $target->month,
                1,
            );
            if ($bulanHistoris->lessThan($tahun->tanggal_mulai)) {
                $bulanHistoris = $bulanHistoris->addYearNoOverflow();
            }

            return $bulanHistoris;
        };
        $tahunHistoris = TahunFiskal::query()
            ->whereDate('tanggal_selesai', '<', $tahunFiskal->tanggal_mulai->toDateString())
            ->orderByDesc('tanggal_selesai')
            ->limit(3)
            ->get()
            ->filter(function (TahunFiskal $tahun) use ($bulanHistorisUntuk, $asOf): bool {
                $bulanHistoris = $bulanHistorisUntuk($tahun);

                return $bulanHistoris->betweenIncluded($tahun->tanggal_mulai, $tahun->tanggal_selesai)
                    && $bulanHistoris->endOfMonth()->lessThanOrEqualTo($asOf);
            })
            ->values();
        $periodeExpression = match (DB::connection()->getDriverName()) {
            'mysql' => "DATE_FORMAT(tanggal, '%Y-%m')",
            'sqlite' => "strftime('%Y-%m', tanggal)",
            default => throw new LogicException('Driver database tidak didukung untuk agregasi prediksi sell-out.'),
        };
        $penjualan = SellOut::query()
            ->where('id_distributor', $distributorId)
            ->whereBetween('tanggal', [
                $target->subYearsNoOverflow(3)->startOfMonth()->toDateString(),
                $asOf->toDateString(),
            ])
            ->select('id_produk')
            ->selectRaw($periodeExpression.' AS periode_bulan')
            ->selectRaw('SUM(jumlah) AS jumlah')
            ->groupBy('id_produk')
            ->groupByRaw($periodeExpression)
            ->get()
            ->groupBy('id_produk');
        $produks = Produk::query()->orderBy('kode_sku')->get();
        $tahunHistorisTampilan = $tahunHistoris->map(fn (TahunFiskal $tahun) => [
            'label' => 'FY '.$tahun->tanggal_mulai->year.'/'.$tahun->tanggal_selesai->year,
            'bulan_label' => $bulanHistorisUntuk($tahun)->locale('id')->translatedFormat('F Y'),
        ])->values()->all();
        $prediksiProduk = $produks->mapWithKeys(function (Produk $produk) use ($penjualan, $tahunHistoris, $bulanHistorisUntuk) {
            $riwayatProduk = $penjualan->get($produk->id_produk, collect())
                ->mapWithKeys(fn (SellOut $sellOut) => [$sellOut->periode_bulan => (int) $sellOut->jumlah]);
            $historiBulan = [];
            $nilaiMusiman = [];
            foreach ($tahunHistoris as $index => $tahun) {
                $bulanHistoris = $bulanHistorisUntuk($tahun);
                $jumlah = (int) $riwayatProduk->get($bulanHistoris->format('Y-m'), 0);
                $historiBulan[] = $jumlah > 0 ? $jumlah : null;
                if ($jumlah > 0) {
                    $nilaiMusiman[] = [
                        'jumlah' => $jumlah,
                        'bobot' => 3 - $index,
                    ];
                }
            }

            if ($nilaiMusiman !== []) {
                $bobotTotal = array_sum(array_column($nilaiMusiman, 'bobot'));
                $nilai = array_sum(array_map(fn (array $row) => $row['jumlah'] * $row['bobot'], $nilaiMusiman)) / $bobotTotal;
                $sumber = 'Rata-rata berbobot bulan yang sama pada FY sebelumnya (bobot 3:2:1)';
            } else {
                $bulanTercatat = $riwayatProduk
                    ->sortKeys()
                    ->slice(-self::BULAN_RIWAYAT_PENJUALAN)
                    ->values();
                if ($bulanTercatat->isEmpty()) {
                    return [$produk->id_produk => [
                        'histori_bulan' => $historiBulan,
                        'prediksi' => null,
                        'sumber' => 'Belum ada histori; isi perkiraan manual',
                    ]];
                }

                $totalBobot = 0;
                $totalTertimbang = 0.0;
                foreach ($bulanTercatat as $index => $jumlah) {
                    $bobot = $index + 1;
                    $totalTertimbang += $jumlah * $bobot;
                    $totalBobot += $bobot;
                }
                $nilai = $totalTertimbang / $totalBobot;
                $sumber = 'Rata-rata berbobot 3 bulan histori terbaru';
            }

            return [$produk->id_produk => [
                'histori_bulan' => $historiBulan,
                'prediksi' => (int) ceil(max(0, $nilai)),
                'sumber' => $sumber,
            ]];
        })->all();

        return [
            'tahun_historis' => $tahunHistorisTampilan,
            'produk' => $prediksiProduk,
        ];
    }

    public static function isFullContainerOrder(int $jumlahKarton): bool
    {
        return $jumlahKarton >= self::MINIMUM_ORDER_KARTON
            && $jumlahKarton % self::KARTON_PER_KONTAINER === 0;
    }

    public static function periodeRevisiForecast(?CarbonInterface $acuan = null): CarbonImmutable
    {
        return CarbonImmutable::instance($acuan ?? now())
            ->startOfMonth()
            ->addMonthsNoOverflow(3);
    }

    public static function revisiForecastDiizinkan(CarbonInterface $periode, ?CarbonInterface $acuan = null): bool
    {
        return CarbonImmutable::instance($periode)->startOfMonth()
            ->equalTo(self::periodeRevisiForecast($acuan));
    }

    public static function kodeForecast(Forecast $forecast): string
    {
        return 'FC-'.$forecast->id_forecast.'-'.Carbon::parse($forecast->periode)->format('Ym');
    }

    public static function periodeMinimumForecast(?CarbonInterface $acuan = null): CarbonImmutable
    {
        return CarbonImmutable::instance($acuan ?? now())
            ->startOfMonth()
            ->addMonthsNoOverflow(self::LEAD_TIME_MIN_MONTHS);
    }

    public static function periodeMaximumForecast(?CarbonInterface $acuan = null): CarbonImmutable
    {
        return CarbonImmutable::instance($acuan ?? now())
            ->startOfMonth()
            ->addMonthsNoOverflow(self::ROLLING_PLANNING_MAX_MONTHS);
    }

    public static function periodeMaximumEpo(?CarbonInterface $acuan = null): CarbonImmutable
    {
        return CarbonImmutable::instance($acuan ?? now())
            ->startOfMonth()
            ->addMonthsNoOverflow(self::LEAD_TIME_MAX_MONTHS);
    }

    public static function periodeForecastDiizinkan(CarbonInterface $periode, ?CarbonInterface $acuan = null): bool
    {
        $target = CarbonImmutable::instance($periode)->startOfMonth();

        return $target->betweenIncluded(
            self::periodeMinimumForecast($acuan),
            self::periodeMaximumForecast($acuan)
        );
    }

    public static function periodeEpoDiizinkan(CarbonInterface $periode, ?CarbonInterface $acuan = null): bool
    {
        $target = CarbonImmutable::instance($periode)->startOfMonth();

        return $target->betweenIncluded(
            self::periodeMinimumForecast($acuan),
            self::periodeMaximumEpo($acuan)
        );
    }

    public static function lockForecastsForPeriod(CarbonInterface $periode): void
    {
        Forecast::query()
            ->whereDate('periode', CarbonImmutable::instance($periode)->startOfMonth()->toDateString())
            ->orderBy('id_forecast')
            ->lockForUpdate()
            ->pluck('id_forecast');
    }

    /**
     * Approved SKU quota accumulates through the selected arrival month within one fiscal year.
     * Committed orders in the fiscal year consume the oldest available quota first; drafts do not.
     *
     * @return Collection<int, int> product ID => remaining cartons
     */
    public static function sisaKuota(Forecast $forecast, ?int $kecualiPo = null): Collection
    {
        $forecast->loadMissing('tahunFiskal');

        $batasPeriode = CarbonImmutable::instance($forecast->periode)->startOfMonth()->toDateString();
        $forecastSampaiTarget = fn ($query) => $query
            ->where('id_distributor', $forecast->id_distributor)
            ->where('id_tahun_fiskal', $forecast->id_tahun_fiskal)
            ->whereDate('periode', '<=', $batasPeriode);
        $forecastDalamTahun = fn ($query) => $query
            ->where('id_distributor', $forecast->id_distributor)
            ->where('id_tahun_fiskal', $forecast->id_tahun_fiskal);

        $kuota = DetailForecast::query()
            ->whereHas('forecast', fn ($query) => $forecastSampaiTarget($query->where('status', 'Disetujui')))
            ->selectRaw('id_produk, SUM(jumlah_disetujui) AS jumlah')
            ->groupBy('id_produk')
            ->pluck('jumlah', 'id_produk');

        $terpakai = DetailPo::query()
            ->whereHas('po', fn ($query) => $query
                ->whereIn('status', ['Diajukan', 'Diproses', 'Disetujui', 'Selesai'])
                ->when($kecualiPo, fn ($poQuery) => $poQuery->where('id_po', '!=', $kecualiPo))
                ->whereHas('forecast', fn ($forecastQuery) => $forecastDalamTahun($forecastQuery)
                    ->whereDate('periode', '<=', $batasPeriode)))
            ->selectRaw('id_produk, SUM(jumlah_karton) AS jumlah')
            ->groupBy('id_produk')
            ->pluck('jumlah', 'id_produk');

        return $kuota->map(fn ($jumlah, $idProduk) => max(
            0,
            (int) $jumlah - (int) ($terpakai[$idProduk] ?? 0)
        ));
    }

    /**
     * Return PO IDs whose every ordered SKU quantity has been received in full.
     *
     * @return Collection<int, int>
     */
    public static function purchaseOrderSelesaiIds(?int $distributorId = null): Collection
    {
        $jumlahPerDetailPo = DB::table('detail_pengiriman as dp')
            ->leftJoin('detail_penerimaan as penerimaan', 'penerimaan.id_detail_pengiriman', '=', 'dp.id_detail_pengiriman')
            ->select('dp.id_detail_po')
            ->selectRaw('SUM(dp.jumlah_dikirim) AS jumlah_dikirim')
            ->selectRaw('SUM(COALESCE(penerimaan.jumlah_diterima, 0)) AS jumlah_diterima')
            ->groupBy('dp.id_detail_po');

        return DB::table('detail_po as detail_po')
            ->join('purchase_order as po', 'po.id_po', '=', 'detail_po.id_po')
            ->leftJoinSub($jumlahPerDetailPo, 'jumlah_pengiriman', function ($join): void {
                $join->on('jumlah_pengiriman.id_detail_po', '=', 'detail_po.id_detail_po');
            })
            ->when($distributorId, fn ($query) => $query
                ->join('forecast as forecast', 'forecast.id_forecast', '=', 'po.id_forecast')
                ->where('forecast.id_distributor', $distributorId))
            ->where('po.status', '!=', 'Draft')
            ->groupBy('detail_po.id_po')
            ->havingRaw(
                'COUNT(*) = SUM(CASE WHEN COALESCE(jumlah_pengiriman.jumlah_dikirim, 0) >= detail_po.jumlah_karton'
                    .' AND COALESCE(jumlah_pengiriman.jumlah_diterima, 0) >= detail_po.jumlah_karton THEN 1 ELSE 0 END)'
            )
            ->orderBy('detail_po.id_po')
            ->pluck('detail_po.id_po');
    }

    /**
     * @return array{selesai: bool, status: string, jumlah_dipesan: int, jumlah_dikirim: int, jumlah_diterima: int}
     */
    public static function ringkasanPenerimaanPo(PurchaseOrder $po): array
    {
        $po->loadMissing('detailPoRecordsAsPo.detailPengirimanRecords.detailPenerimaanRecords');
        $details = $po->detailPoRecordsAsPo;
        $jumlahDipesan = (int) $details->sum('jumlah_karton');
        $jumlahDikirim = (int) $details->sum(
            fn (DetailPo $detail) => $detail->detailPengirimanRecords->sum('jumlah_dikirim')
        );
        $jumlahDiterima = (int) $details->sum(
            fn (DetailPo $detail) => $detail->detailPengirimanRecords
                ->sum(fn ($shipmentDetail) => $shipmentDetail->detailPenerimaanRecords->sum('jumlah_diterima'))
        );
        $selesai = $details->isNotEmpty() && $details->every(function (DetailPo $detail): bool {
            $dikirim = (int) $detail->detailPengirimanRecords->sum('jumlah_dikirim');
            $diterima = (int) $detail->detailPengirimanRecords
                ->sum(fn ($shipmentDetail) => $shipmentDetail->detailPenerimaanRecords->sum('jumlah_diterima'));

            return $dikirim >= (int) $detail->jumlah_karton
                && $diterima >= (int) $detail->jumlah_karton;
        });
        $adaPenerimaan = $details->contains(fn (DetailPo $detail) => $detail->detailPengirimanRecords
            ->contains(fn ($shipmentDetail) => $shipmentDetail->detailPenerimaanRecords->isNotEmpty()));
        $status = match (true) {
            $po->status !== 'Disetujui' => 'Menunggu persetujuan',
            $selesai => 'Selesai diterima',
            $adaPenerimaan => 'Penerimaan sebagian',
            $jumlahDikirim > 0 => 'Dalam pengiriman',
            default => 'Menunggu pengiriman',
        };

        return [
            'selesai' => $selesai,
            'status' => $status,
            'jumlah_dipesan' => $jumlahDipesan,
            'jumlah_dikirim' => $jumlahDikirim,
            'jumlah_diterima' => $jumlahDiterima,
        ];
    }

    public static function pengirimanSelesai(Pengiriman $pengiriman): bool
    {
        $pengiriman->loadMissing('detailPengirimanRecords.detailPenerimaanRecords');
        $details = $pengiriman->detailPengirimanRecords;

        return $details->isNotEmpty() && $details->every(fn ($detail) => (int) $detail->detailPenerimaanRecords
            ->sum('jumlah_diterima') >= (int) $detail->jumlah_dikirim);
    }

    public static function generateNomorPo(): string
    {
        $tahun = date('Y');
        $count = PurchaseOrder::whereYear('tanggal_pengajuan', $tahun)->count() + 1;

        return 'PO-YFI-'.$tahun.'-'.str_pad($count, 4, '0', STR_PAD_LEFT);
    }

    public static function hitungRekomendasi(int $distributorId, string $periode): array
    {
        $target = CarbonImmutable::parse($periode)->startOfMonth();
        $asOf = CarbonImmutable::now();
        $startDate = $target->subYearsNoOverflow(3)->startOfMonth();
        $tahunFiskal = TahunFiskal::query()
            ->whereDate('tanggal_mulai', '<=', $target->endOfMonth()->toDateString())
            ->whereDate('tanggal_selesai', '>=', $target->toDateString())
            ->orderByDesc('tanggal_mulai')
            ->first();
        $tahunHistoris = $tahunFiskal
            ? TahunFiskal::query()
                ->whereDate('tanggal_selesai', '<', $tahunFiskal->tanggal_mulai->toDateString())
                ->whereDate('tanggal_selesai', '<', $asOf->toDateString())
                ->orderByDesc('tanggal_selesai')
                ->first()
            : null;
        $salesByProduct = SellOut::query()
            ->where('id_distributor', $distributorId)
            ->whereBetween('tanggal', [$startDate->toDateString(), $asOf->toDateString()])
            ->get(['id_distributor', 'id_produk', 'tanggal', 'jumlah'])
            ->groupBy('id_produk')
            ->map(fn ($productRows) => $productRows
                ->groupBy(fn ($row) => CarbonImmutable::parse($row->tanggal)->format('Y-m'))
                ->map(fn ($monthRows) => (float) $monthRows->sum('jumlah')));
        $targetForecast = $tahunFiskal
            ? self::hitungPrediksiBulanan($distributorId, $tahunFiskal, $target)['produk']
            : [];
        $stockByProduct = StokGudang::query()->where('id_distributor', $distributorId)
            ->whereDate('periode', '<=', $asOf->toDateString())
            ->orderByDesc('periode')->orderByDesc('id_stok')->get()->unique('id_produk')->keyBy('id_produk');
        $earliestStockDate = $stockByProduct->min(fn (StokGudang $stock) => $stock->periode->toDateString());
        $receiptHistoryByProduct = collect();
        $sellOutSinceSnapshotByProduct = collect();
        if ($earliestStockDate !== null) {
            $receiptHistoryByProduct = DetailPenerimaan::query()
                ->whereHas('penerimaan', fn ($query) => $query
                    ->whereDate('tanggal_terima', '>', $earliestStockDate)
                    ->whereDate('tanggal_terima', '<=', $asOf->toDateString()))
                ->whereHas('detailPengiriman.detailPo.po.forecast', fn ($query) => $query
                    ->where('id_distributor', $distributorId))
                ->with([
                    'penerimaan:id_penerimaan,tanggal_terima',
                    'detailPengiriman.detailPo:id_detail_po,id_produk',
                ])
                ->get()
                ->map(fn (DetailPenerimaan $receipt) => [
                    'id_produk' => (int) $receipt->detailPengiriman->detailPo->id_produk,
                    'tanggal' => $receipt->penerimaan->tanggal_terima->toDateString(),
                    'jumlah' => (int) $receipt->jumlah_baik,
                ])
                ->groupBy('id_produk');
            $sellOutSinceSnapshotByProduct = SellOut::query()
                ->where('id_distributor', $distributorId)
                ->whereDate('tanggal', '>', $earliestStockDate)
                ->whereDate('tanggal', '<=', $asOf->toDateString())
                ->get(['id_produk', 'tanggal', 'jumlah'])
                ->groupBy('id_produk');
        }
        $annualSalesByProduct = $tahunHistoris
            ? SellOut::query()->where('id_distributor', $distributorId)
                ->whereBetween('tanggal', [$tahunHistoris->tanggal_mulai->toDateString(), $tahunHistoris->tanggal_selesai->toDateString()])
                ->get(['id_produk', 'jumlah', 'tanggal'])
                ->groupBy('id_produk')
                ->map(fn (Collection $rows) => (object) [
                    'jumlah' => (int) $rows->sum('jumlah'),
                    'bulan_tercatat' => $rows->map(fn (SellOut $row) => $row->tanggal->format('Y-m'))->unique()->count(),
                ])
            : collect();
        $incomingOrders = collect();
        if ($tahunFiskal) {
            $incomingOrders = PurchaseOrder::query()
                ->whereIn('status', ['Diproses', 'Disetujui'])
                ->whereHas('forecast', fn ($query) => $query
                    ->where('id_distributor', $distributorId)
                    ->where('id_tahun_fiskal', $tahunFiskal->id_tahun_fiskal)
                    ->whereDate('periode', '<', $target->toDateString()))
                ->with([
                    'forecast:id_forecast,periode',
                    'detailPoRecordsAsPo:id_detail_po,id_po,id_produk,jumlah_karton',
                    'detailPoRecordsAsPo.detailPengirimanRecords.detailPenerimaanRecords',
                ])
                ->get()
                ->flatMap(fn (PurchaseOrder $order) => $order->detailPoRecordsAsPo->map(function (DetailPo $detail) use ($order) {
                    $jumlahDiterima = $detail->detailPengirimanRecords
                        ->flatMap(fn ($shipmentDetail) => $shipmentDetail->detailPenerimaanRecords)
                        ->sum('jumlah_diterima');

                    return [
                        'id_produk' => (int) $detail->id_produk,
                        'periode' => CarbonImmutable::instance($order->forecast->periode)->startOfMonth(),
                        'jumlah' => max(0, (int) $detail->jumlah_karton - (int) $jumlahDiterima),
                    ];
                }))
                ->groupBy('id_produk');
        }
        $produks = Produk::query()->orderBy('kode_sku')->get();
        $rekomendasi = [];

        foreach ($produks as $produk) {
            $ownSales = $salesByProduct->get($produk->id_produk, collect());
            $forecast = $targetForecast[$produk->id_produk] ?? null;
            $rataRataSellOut = $forecast['prediksi'] ?? null;
            $sumberForecast = $forecast['sumber'] ?? 'Belum ada histori; isi perkiraan manual';

            $stok = $stockByProduct->get($produk->id_produk);
            $stokSnapshotLayak = $stok ? (int) $stok->stok_layak_jual : null;
            $penerimaanSejakSnapshot = $stok
                ? $receiptHistoryByProduct->get($produk->id_produk, collect())
                    ->filter(fn (array $receipt) => $receipt['tanggal'] > $stok->periode->toDateString())
                    ->sum('jumlah')
                : null;
            $sellOutSejakSnapshot = $stok
                ? $sellOutSinceSnapshotByProduct->get($produk->id_produk, collect())
                    ->filter(fn (SellOut $sale) => $sale->tanggal->toDateString() > $stok->periode->toDateString())
                    ->sum('jumlah')
                : null;
            $stokLayak = $stok
                ? max(0, $stokSnapshotLayak + (int) $penerimaanSejakSnapshot - (int) $sellOutSejakSnapshot)
                : null;
            $stokProyeksi = $stokLayak;
            $sellOutSebelumTarget = 0;
            $barangAkanTiba = $stok && $tahunFiskal
                ? (int) $incomingOrders->get($produk->id_produk, collect())
                    ->filter(fn (array $order) => $order['jumlah'] > 0
                        && $order['periode']->lessThan($target))
                    ->sum('jumlah')
                : null;
            if ($stok && $tahunFiskal) {
                $bulanBerikutnya = $asOf->startOfMonth();
                $prediksiBulanBerjalan = self::prediksiSellOutBulanan($ownSales, $bulanBerikutnya)['nilai'] ?? null;
                if ($prediksiBulanBerjalan !== null && $bulanBerikutnya->lessThan($target)) {
                    $sellOutAktualBulanBerjalan = (float) $ownSales->get($bulanBerikutnya->format('Y-m'), 0);
                    $sellOutSebelumTarget += (int) ceil(max(0, $prediksiBulanBerjalan - $sellOutAktualBulanBerjalan));
                    $bulanBerikutnya = $bulanBerikutnya->addMonthNoOverflow();
                }
                while ($bulanBerikutnya->lessThan($target)) {
                    $permintaan = self::prediksiSellOutBulanan($ownSales, $bulanBerikutnya)['nilai'] ?? null;
                    if ($permintaan !== null) {
                        $sellOutSebelumTarget += (int) ceil(max(0, $permintaan));
                    }
                    $bulanBerikutnya = $bulanBerikutnya->addMonthNoOverflow();
                }
                $stokProyeksi = max(0, $stokLayak + (int) $barangAkanTiba - $sellOutSebelumTarget);
            } else {
                $stokProyeksi = null;
                $sellOutSebelumTarget = null;
            }
            $rekomendasiKarton = $rataRataSellOut === null || $stokProyeksi === null
                ? null
                : (int) ceil(max(0, $rataRataSellOut - $stokProyeksi));
            $historisTahunan = $annualSalesByProduct->get($produk->id_produk);

            $rekomendasi[] = [
                'id_produk' => $produk->id_produk,
                'kode_sku' => $produk->kode_sku,
                'nama_produk' => $produk->nama_produk,
                'karton_per_kontainer' => $produk->karton_per_kontainer,
                'sell_out_tahunan' => $historisTahunan ? (int) $historisTahunan->jumlah : null,
                'bulan_sell_out_tercatat' => $historisTahunan ? (int) $historisTahunan->bulan_tercatat : null,
                'periode_sell_out_tahunan' => $tahunHistoris
                    ? $tahunHistoris->tanggal_mulai->format('d/m/Y').' s.d. '.$tahunHistoris->tanggal_selesai->format('d/m/Y')
                    : null,
                'stok_layak_jual' => $stokLayak,
                'stok_snapshot_layak_jual' => $stokSnapshotLayak,
                'penerimaan_sejak_snapshot' => $penerimaanSejakSnapshot,
                'sell_out_sejak_snapshot' => $sellOutSejakSnapshot,
                'periode_stok' => $stok?->periode,
                'barang_akan_tiba' => $barangAkanTiba,
                'sell_out_sebelum_target' => $sellOutSebelumTarget,
                'stok_proyeksi' => $stokProyeksi,
                'rata_rata_sell_out' => $rataRataSellOut === null ? null : round($rataRataSellOut, 1),
                'rekomendasi' => $rekomendasiKarton,
                'sumber_forecast' => $sumberForecast,
                'status_stok' => $stok
                    ? 'Snapshot '.$stokSnapshotLayak.' per '.$stok->periode->format('d/m/Y')
                        .' + '.$penerimaanSejakSnapshot.' diterima - '.$sellOutSejakSnapshot.' sell-out'
                    : 'Belum ada laporan stok',
            ];
        }

        return $rekomendasi;
    }

    /**
     * Prefer same-month seasonal history, then the latest observed monthly sales.
     *
     * @return array{nilai: float, sumber: string}|null
     */
    private static function prediksiSellOutBulanan(Collection $monthlySales, CarbonImmutable $target): ?array
    {
        $weightedSales = [];
        for ($yearsBack = 1; $yearsBack <= 3; $yearsBack++) {
            $month = $target->subYearsNoOverflow($yearsBack)->format('Y-m');
            if ($monthlySales->has($month)) {
                $weightedSales[] = [(float) $monthlySales->get($month), 4 - $yearsBack];
            }
        }

        if ($weightedSales !== []) {
            $weightTotal = array_sum(array_column($weightedSales, 1));
            $weightedTotal = array_sum(array_map(fn (array $sale) => $sale[0] * $sale[1], $weightedSales));

            return ['nilai' => $weightedTotal / $weightTotal, 'sumber' => 'Histori cabang pada bulan musiman'];
        }

        $recentSales = $monthlySales
            ->filter(fn ($sale, $month) => $month < $target->format('Y-m'))
            ->sortKeys()
            ->values();
        $recentSales = $recentSales->slice(max(0, $recentSales->count() - self::BULAN_RIWAYAT_PENJUALAN))->values();
        if ($recentSales->isEmpty()) {
            return null;
        }

        $weightedTotal = 0.0;
        $weightTotal = 0;
        foreach ($recentSales as $index => $sales) {
            $weight = $index + 1;
            $weightedTotal += (float) $sales * $weight;
            $weightTotal += $weight;
        }

        return [
            'nilai' => $weightedTotal / $weightTotal,
            'sumber' => 'Rata-rata berbobot histori terbaru',
        ];
    }
}
