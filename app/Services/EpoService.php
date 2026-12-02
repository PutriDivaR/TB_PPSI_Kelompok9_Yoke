<?php

namespace App\Services;

use App\Models\DetailForecast;
use App\Models\Forecast;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\SellOut;
use App\Models\StokGudang;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class EpoService
{
    public const KARTON_PER_KONTAINER = 2000;

    public const MINIMUM_ORDER_KARTON = 2000;

    public const KAPASITAS_BULANAN_KARTON = 30000;

    public const LEAD_TIME_MIN_MONTHS = 2;

    public const LEAD_TIME_MAX_MONTHS = 3;

    public const ROLLING_PLANNING_MAX_MONTHS = 7;

    public const BULAN_RIWAYAT_PENJUALAN = 3;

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

    public static function kapasitasTerpakai(CarbonInterface $periode, ?int $kecualiForecast = null): int
    {
        return (int) DetailForecast::query()->whereHas('forecast', function ($query) use ($periode, $kecualiForecast) {
            $query->whereDate('periode', CarbonImmutable::instance($periode)->startOfMonth()->toDateString())
                ->where('status', 'Disetujui')
                ->when($kecualiForecast, fn ($q) => $q->where('id_forecast', '!=', $kecualiForecast));
        })->sum('jumlah_disetujui');
    }

    public static function sisaKapasitasForecast(Forecast $forecast): int
    {
        return max(0, self::KAPASITAS_BULANAN_KARTON - self::kapasitasTerpakai($forecast->periode, $forecast->id_forecast));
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
        $salesByDistributor = SellOut::query()
            ->whereHas('distributor', fn ($query) => $query->where('status_aktif', true))
            ->whereBetween('tanggal', [$startDate->toDateString(), $asOf->toDateString()])
            ->get(['id_distributor', 'id_produk', 'tanggal', 'jumlah'])
            ->groupBy('id_distributor')
            ->map(fn ($distributorRows) => $distributorRows->groupBy('id_produk')
                ->map(fn ($productRows) => $productRows->groupBy(fn ($row) => CarbonImmutable::parse($row->tanggal)->format('Y-m'))
                    ->map(fn ($monthRows) => (float) $monthRows->sum('jumlah'))));
        $stockByProduct = StokGudang::query()->where('id_distributor', $distributorId)
            ->whereDate('periode', '<=', $asOf->toDateString())
            ->orderByDesc('periode')->orderByDesc('id_stok')->get()->unique('id_produk')->keyBy('id_produk');
        $produks = Produk::query()->orderBy('kode_sku')->get();
        $rekomendasi = [];

        foreach ($produks as $produk) {
            $ownSales = $salesByDistributor->get($distributorId, collect())->get($produk->id_produk, collect());
            $forecast = self::prediksiSellOutBulanan($ownSales, $target);
            $sumberForecast = $forecast['sumber'] ?? null;

            if ($forecast === null) {
                $peerForecasts = $salesByDistributor
                    ->reject(fn ($sales, $id) => (int) $id === $distributorId)
                    ->map(fn ($sales) => self::prediksiSellOutBulanan($sales->get($produk->id_produk, collect()), $target)['nilai'] ?? null)
                    ->filter(fn ($value) => $value !== null)
                    ->sort()
                    ->values();

                if ($peerForecasts->isNotEmpty()) {
                    $middle = intdiv($peerForecasts->count(), 2);
                    $rataRataSellOut = $peerForecasts->count() % 2 === 1
                        ? (float) $peerForecasts[$middle]
                        : ((float) $peerForecasts[$middle - 1] + (float) $peerForecasts[$middle]) / 2;
                    $sumberForecast = 'Median histori SKU distributor pembanding';
                } else {
                    $rataRataSellOut = null;
                    $sumberForecast = 'Belum ada histori; perlu input manual';
                }
            } else {
                $rataRataSellOut = $forecast['nilai'];
            }

            $stok = $stockByProduct->get($produk->id_produk);
            $stokLayak = $stok ? (int) $stok->stok_layak_jual : null;
            $rekomendasiKarton = $rataRataSellOut === null
                ? null
                : (int) ceil(max(0, $rataRataSellOut));

            $rekomendasi[] = [
                'id_produk' => $produk->id_produk,
                'kode_sku' => $produk->kode_sku,
                'nama_produk' => $produk->nama_produk,
                'karton_per_kontainer' => $produk->karton_per_kontainer,
                'stok_layak_jual' => $stokLayak,
                'rata_rata_sell_out' => $rataRataSellOut === null ? null : round($rataRataSellOut, 1),
                'rekomendasi' => $rekomendasiKarton,
                'sumber_forecast' => $sumberForecast,
                'status_stok' => $stok
                    ? 'Snapshot '.$stok->periode->format('d/m/Y')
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
