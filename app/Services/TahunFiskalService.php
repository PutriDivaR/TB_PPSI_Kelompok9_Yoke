<?php

namespace App\Services;

use App\Models\DetailForecast;
use App\Models\DetailPo;
use App\Models\Forecast;
use App\Models\SellOut;
use App\Models\TahunFiskal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TahunFiskalService
{
    public const BASIS_SELL_OUT = 'sell_out';

    public const BASIS_SELL_IN = 'sell_in';

    /**
     * Ringkas kinerja operasional per semester (Semester 1 Seasonal Time vs Semester 2 Reguler / Latest Estimate)
     * beserta perhitungan Target Tahunan, Realisasi Semester 1, Sisa Target, dan Distribusi Latest Estimate bulanan.
     *
     * @return array<string, mixed>
     */
    public function ringkasanSemester(
        TahunFiskal $tahunFiskal,
        ?int $idDistributor = null,
        ?CarbonInterface $acuanTanggal = null,
        string $basisRealisasi = self::BASIS_SELL_OUT
    ): array {
        $basis = $basisRealisasi === self::BASIS_SELL_IN ? self::BASIS_SELL_IN : self::BASIS_SELL_OUT;
        $acuan = CarbonImmutable::instance($acuanTanggal ?? now())->startOfMonth();

        $s1 = $tahunFiskal->semesterSatuRentang();
        $s2 = $tahunFiskal->semesterDuaRentang();

        $s1Forecast = $this->agregasiForecast($tahunFiskal->id_tahun_fiskal, $s1['mulai'], $s1['selesai'], $idDistributor);
        $s2Forecast = $this->agregasiForecast($tahunFiskal->id_tahun_fiskal, $s2['mulai'], $s2['selesai'], $idDistributor);

        $s1Po = $this->agregasiPo($tahunFiskal->id_tahun_fiskal, $s1['mulai'], $s1['selesai'], $idDistributor);
        $s2Po = $this->agregasiPo($tahunFiskal->id_tahun_fiskal, $s2['mulai'], $s2['selesai'], $idDistributor);

        $s1SellOut = $this->agregasiSellOut($s1['mulai'], $s1['selesai'], $idDistributor);
        $s2SellOut = $this->agregasiSellOut($s2['mulai'], $s2['selesai'], $idDistributor);

        $s1SellIn = $this->agregasiSellIn($tahunFiskal->id_tahun_fiskal, $s1['mulai'], $s1['selesai'], $idDistributor);
        $s2SellIn = $this->agregasiSellIn($tahunFiskal->id_tahun_fiskal, $s2['mulai'], $s2['selesai'], $idDistributor);

        $totalForecastUsulan = $s1Forecast['usulan'] + $s2Forecast['usulan'];
        $totalForecastDisetujui = $s1Forecast['disetujui'] + $s2Forecast['disetujui'];
        $totalPo = $s1Po + $s2Po;
        $totalSellOut = $s1SellOut + $s2SellOut;
        $totalSellIn = $s1SellIn + $s2SellIn;

        $basisProporsi = $totalForecastDisetujui > 0 ? $totalForecastDisetujui : $totalForecastUsulan;
        $s1NilaiForecast = $s1Forecast['disetujui'] > 0 ? $s1Forecast['disetujui'] : $s1Forecast['usulan'];
        $s2NilaiForecast = $s2Forecast['disetujui'] > 0 ? $s2Forecast['disetujui'] : $s2Forecast['usulan'];

        $porsiS1Forecast = $basisProporsi > 0 ? round(($s1NilaiForecast / $basisProporsi) * 100, 1) : 0.0;
        $porsiS2Forecast = $basisProporsi > 0 ? round(($s2NilaiForecast / $basisProporsi) * 100, 1) : 0.0;

        $porsiS1Po = $totalPo > 0 ? round(($s1Po / $totalPo) * 100, 1) : 0.0;
        $porsiS2Po = $totalPo > 0 ? round(($s2Po / $totalPo) * 100, 1) : 0.0;

        $porsiS1SellOut = $totalSellOut > 0 ? round(($s1SellOut / $totalSellOut) * 100, 1) : 0.0;
        $porsiS2SellOut = $totalSellOut > 0 ? round(($s2SellOut / $totalSellOut) * 100, 1) : 0.0;

        $porsiS1SellIn = $totalSellIn > 0 ? round(($s1SellIn / $totalSellIn) * 100, 1) : 0.0;
        $porsiS2SellIn = $totalSellIn > 0 ? round(($s2SellIn / $totalSellIn) * 100, 1) : 0.0;

        $jumlahForecast = Forecast::query()
            ->where('id_tahun_fiskal', $tahunFiskal->id_tahun_fiskal)
            ->when($idDistributor, fn ($q) => $q->where('id_distributor', $idDistributor))
            ->count();

        $perencanaan = $this->hitungPerencanaanLatestEstimate(
            $tahunFiskal,
            $s1SellOut,
            $s1SellIn,
            $idDistributor,
            $acuan,
            $basis
        );

        return [
            'jumlah_forecast' => $jumlahForecast,
            'basis_realisasi' => $basis,
            'acuan_tanggal' => $acuan->format('Y-m'),
            'semester_1' => [
                'nama' => 'Semester 1 · Seasonal Time',
                'rentang_label' => $s1['mulai']->translatedFormat('d M Y').' – '.$s1['selesai']->translatedFormat('d M Y'),
                'bulan_label' => 'Oktober – Maret',
                'target_acuan' => $tahunFiskal->acuanPersenSeasonal().'% (Acuan 80%–90%)',
                'forecast_usulan' => $s1Forecast['usulan'],
                'forecast_disetujui' => $s1Forecast['disetujui'],
                'po_disetujui' => $s1Po,
                'sell_out' => $s1SellOut,
                'sell_in' => $s1SellIn,
                'porsi_forecast' => $porsiS1Forecast,
                'porsi_po' => $porsiS1Po,
                'porsi_sell_out' => $porsiS1SellOut,
                'porsi_sell_in' => $porsiS1SellIn,
            ],
            'semester_2' => [
                'nama' => 'Semester 2 · Reguler (Latest Estimate)',
                'rentang_label' => $s2['mulai']->translatedFormat('d M Y').' – '.$s2['selesai']->translatedFormat('d M Y'),
                'bulan_label' => 'April – September',
                'target_acuan' => (100 - $tahunFiskal->acuanPersenSeasonal()).'% (Acuan 10%–20% / Buffer)',
                'forecast_usulan' => $s2Forecast['usulan'],
                'forecast_disetujui' => $s2Forecast['disetujui'],
                'po_disetujui' => $s2Po,
                'sell_out' => $s2SellOut,
                'sell_in' => $s2SellIn,
                'porsi_forecast' => $porsiS2Forecast,
                'porsi_po' => $porsiS2Po,
                'porsi_sell_out' => $porsiS2SellOut,
                'porsi_sell_in' => $porsiS2SellIn,
            ],
            'total' => [
                'forecast_usulan' => $totalForecastUsulan,
                'forecast_disetujui' => $totalForecastDisetujui,
                'po_disetujui' => $totalPo,
                'sell_out' => $totalSellOut,
                'sell_in' => $totalSellIn,
            ],
            'perencanaan' => $perencanaan,
        ];
    }

    /**
     * Hitung panduan Latest Estimate untuk bulan target tertentu milik distributor pada suatu tahun fiskal.
     * Menggunakan target tahunan perusahaan & realisasi aktual dari database.
     *
     * @return array<string, mixed>
     */
    public function panduanLatestEstimate(
        TahunFiskal $tahunFiskal,
        int $idDistributor,
        CarbonInterface $periodeTarget,
        string $basisRealisasi = self::BASIS_SELL_OUT
    ): array {
        $fase = TahunFiskal::faseUntukTanggal($periodeTarget);
        $ringkasanDistributor = $this->ringkasanSemester($tahunFiskal, $idDistributor, $periodeTarget, $basisRealisasi);
        $ringkasanNasional = $this->ringkasanSemester($tahunFiskal, null, $periodeTarget, $basisRealisasi);

        $targetKey = CarbonImmutable::instance($periodeTarget)->format('Y-m');
        $jadwalNasional = collect($ringkasanNasional['perencanaan']['bulan_semester_2'])
            ->firstWhere('periode', $targetKey);

        $serapanS1Distributor = $ringkasanDistributor['basis_realisasi'] === self::BASIS_SELL_IN
            ? $ringkasanDistributor['semester_1']['sell_in']
            : $ringkasanDistributor['semester_1']['sell_out'];

        // Fallback referensi komitmen order distributor bila realisasi penjualan cabang belum diinput
        $orderS1Distributor = $ringkasanDistributor['semester_1']['po_disetujui'] > 0
            ? $ringkasanDistributor['semester_1']['po_disetujui']
            : ($ringkasanDistributor['semester_1']['forecast_disetujui'] ?: $ringkasanDistributor['semester_1']['forecast_usulan']);

        $serapanS2Distributor = $ringkasanDistributor['basis_realisasi'] === self::BASIS_SELL_IN
            ? $ringkasanDistributor['semester_2']['sell_in']
            : $ringkasanDistributor['semester_2']['sell_out'];

        $perencanaanNasional = $ringkasanNasional['perencanaan'];

        return [
            'fase' => $fase,
            'ringkasan' => $ringkasanDistributor,
            'nasional' => $perencanaanNasional,
            'bulan_target_le' => $jadwalNasional,
            'serapan_s1' => $serapanS1Distributor > 0 ? $serapanS1Distributor : $orderS1Distributor,
            'realisasi_s1_aktual' => $serapanS1Distributor,
            'order_s1' => $orderS1Distributor,
            'serapan_s2' => $serapanS2Distributor,
            'sisa_target_nasional' => $perencanaanNasional['sisa_target_terkini'],
            'target_tahunan_nasional' => $perencanaanNasional['target_tahunan'],
            'target_tercapai_s1' => $perencanaanNasional['target_tercapai_s1'],
            'target_tahunan_tercapai' => $perencanaanNasional['target_tahunan_tercapai'],
            'sisa_bulan_s2' => $perencanaanNasional['jumlah_bulan_tersisa_s2'],
            'saran_le_per_bulan' => $jadwalNasional['estimasi_le'] ?? $perencanaanNasional['rata_le_per_bulan_tersisa'],
            'buffer_kontainer_karton' => EpoService::KARTON_PER_KONTAINER,
        ];
    }

    /**
     * Hitung target tahunan vs realisasi aktual Semester 1 dan distribusi Latest Estimate (LE)
     * bulanan pada Semester 2 yang dinamis mengikuti realisasi aktual bulanan.
     *
     * @return array<string, mixed>
     */
    private function hitungPerencanaanLatestEstimate(
        TahunFiskal $tahunFiskal,
        int $s1SellOut,
        int $s1SellIn,
        ?int $idDistributor,
        CarbonImmutable $acuanBulan,
        string $basis
    ): array {
        $targetTahunan = $tahunFiskal->target_tahunan;
        $persenSeasonal = $tahunFiskal->acuanPersenSeasonal();
        $acuanSeasonalKarton = $tahunFiskal->targetAcuanSeasonal();
        $acuanRegulerKarton = $tahunFiskal->targetAcuanReguler();

        $s2 = $tahunFiskal->semesterDuaRentang();
        $s2SellOutBulanan = $this->agregasiSellOutBulanan($s2['mulai'], $s2['selesai'], $idDistributor);
        $s2SellInBulanan = $this->agregasiSellInBulanan($tahunFiskal->id_tahun_fiskal, $s2['mulai'], $s2['selesai'], $idDistributor);
        $s2ForecastBulanan = $this->agregasiForecastBulanan($tahunFiskal->id_tahun_fiskal, $s2['mulai'], $s2['selesai'], $idDistributor);
        $s2PoBulanan = $this->agregasiPoBulanan($tahunFiskal->id_tahun_fiskal, $s2['mulai'], $s2['selesai'], $idDistributor);

        $realisasiS1 = $basis === self::BASIS_SELL_IN ? $s1SellIn : $s1SellOut;
        $realisasiBulananS2 = $basis === self::BASIS_SELL_IN ? $s2SellInBulanan : $s2SellOutBulanan;

        // Susun daftar 6 bulan Semester 2 (April - September)
        $daftarBulanS2 = collect();
        $cursor = $s2['mulai']->startOfMonth();
        $batasAkhirS2 = $s2['selesai']->startOfMonth();
        while ($cursor->lessThanOrEqualTo($batasAkhirS2)) {
            $daftarBulanS2->push($cursor);
            $cursor = $cursor->addMonthNoOverflow();
        }

        $totalRealisasiS2 = (int) $daftarBulanS2->sum(fn (CarbonImmutable $b) => (int) ($realisasiBulananS2[$b->format('Y-m')] ?? 0));
        $totalRealisasiTahunan = $realisasiS1 + $totalRealisasiS2;

        // Realisasi bulan S2 yang sudah lewat (< bulan acuan)
        $realisasiS2SebelumAcuan = (int) $daftarBulanS2
            ->filter(fn (CarbonImmutable $b) => $b->lessThan($acuanBulan))
            ->sum(fn (CarbonImmutable $b) => (int) ($realisasiBulananS2[$b->format('Y-m')] ?? 0));

        // Hitung sisa target masuk Semester 2 dan sisa target terkini (setelah update realisasi bulanan S2)
        $sisaTargetSetelahS1 = $targetTahunan !== null ? max(0, $targetTahunan - $realisasiS1) : null;
        $sisaTargetMasukBulanAcuan = $targetTahunan !== null ? max(0, $targetTahunan - ($realisasiS1 + $realisasiS2SebelumAcuan)) : null;
        $sisaTargetTerkini = $targetTahunan !== null ? max(0, $targetTahunan - $totalRealisasiTahunan) : null;

        $targetTercapaiS1 = $targetTahunan !== null && $targetTahunan > 0 && $realisasiS1 >= $targetTahunan;
        $targetTahunanTercapai = $targetTahunan !== null && $targetTahunan > 0 && $totalRealisasiTahunan >= $targetTahunan;

        $bulanTersisa = $daftarBulanS2->filter(fn (CarbonImmutable $b) => $b->greaterThanOrEqualTo($acuanBulan))->values();
        $jumlahBulanTersisa = $bulanTersisa->count();

        // Hitung distribusi LE per bulan pada Semester 2
        $estimasiPerBulan = [];
        if ($targetTahunan !== null && $jumlahBulanTersisa > 0 && $sisaTargetTerkini > 0) {
            $isBulanAcuanDiS2 = $bulanTersisa->first()?->equalTo($acuanBulan) ?? false;

            if ($isBulanAcuanDiS2) {
                // Bulan berjalan di S2 mendapat porsi awal bulan tersebut dikurangi realisasi yang sudah masuk bulan ini.
                $kunciBerjalan = $acuanBulan->format('Y-m');
                $aktualBulanIni = (int) ($realisasiBulananS2[$kunciBerjalan] ?? 0);
                $porsiAwalBulanIni = (int) ceil(($sisaTargetMasukBulanAcuan ?? 0) / $jumlahBulanTersisa);
                $kebutuhanTambahanBulanIni = max(0, $porsiAwalBulanIni - $aktualBulanIni);
                $kebutuhanTambahanBulanIni = min($kebutuhanTambahanBulanIni, $sisaTargetTerkini);
                $estimasiPerBulan[$kunciBerjalan] = $kebutuhanTambahanBulanIni;

                $bulanMendatang = $bulanTersisa->slice(1)->values();
                $sisaUntukMendatang = max(0, $sisaTargetTerkini - $kebutuhanTambahanBulanIni);
                $estimasiPerBulan += $this->bagiRataInteger($bulanMendatang, $sisaUntukMendatang);
            } else {
                // Acuan masih berada di Semester 1 -> bagi rata ke seluruh 6 bulan S2
                $estimasiPerBulan = $this->bagiRataInteger($bulanTersisa, $sisaTargetTerkini);
            }
        }

        $jadwalBulananS2 = $daftarBulanS2->map(function (CarbonImmutable $bulan) use (
            $acuanBulan,
            $s2SellOutBulanan,
            $s2SellInBulanan,
            $realisasiBulananS2,
            $s2ForecastBulanan,
            $s2PoBulanan,
            $estimasiPerBulan,
            $targetTahunan,
            $targetTahunanTercapai
        ) {
            $kode = $bulan->format('Y-m');
            $status = $bulan->lessThan($acuanBulan)
                ? 'selesai'
                : ($bulan->equalTo($acuanBulan) ? 'berjalan' : 'mendatang');

            $sellOut = (int) ($s2SellOutBulanan[$kode] ?? 0);
            $sellIn = (int) ($s2SellInBulanan[$kode] ?? 0);
            $aktual = (int) ($realisasiBulananS2[$kode] ?? 0);
            $fcUsulan = (int) ($s2ForecastBulanan[$kode]['usulan'] ?? 0);
            $fcDisetujui = (int) ($s2ForecastBulanan[$kode]['disetujui'] ?? 0);
            $poDisetujui = (int) ($s2PoBulanan[$kode] ?? 0);

            $estimasiLe = $status === 'selesai' ? 0 : (int) ($estimasiPerBulan[$kode] ?? 0);
            $komitmenEpo = $poDisetujui > 0 ? $poDisetujui : ($fcDisetujui > 0 ? $fcDisetujui : $fcUsulan);
            $selisihEpoVsLe = $targetTahunan !== null && $status !== 'selesai'
                ? ($komitmenEpo - $estimasiLe)
                : null;

            $rekomendasiLabel = match (true) {
                $targetTahunan === null => 'Tetapkan target tahunan untuk mengaktifkan LE',
                $status === 'selesai' => 'Bulan selesai (berdasarkan realisasi aktual)',
                $targetTahunanTercapai => 'Target tahunan tercapai · Pertimbangkan buffer stock (min. 1 kontainer / '.number_format(EpoService::KARTON_PER_KONTAINER, 0, ',', '.').' krt)',
                $estimasiLe === 0 => 'Tidak ada sisa target · Pertimbangkan buffer stock bila perlu',
                $estimasiLe < EpoService::MINIMUM_ORDER_KARTON => 'Kebutuhan LE < min. order 1 kontainer ('.number_format(EpoService::MINIMUM_ORDER_KARTON, 0, ',', '.').' krt); sesuaikan jadwal/buffer',
                default => 'Sesuai distribusi Latest Estimate sisa target',
            };

            return [
                'periode' => $kode,
                'label' => $bulan->locale('id')->translatedFormat('F Y'),
                'status' => $status,
                'sell_out' => $sellOut,
                'sell_in' => $sellIn,
                'realisasi_aktual' => $aktual,
                'forecast_usulan' => $fcUsulan,
                'forecast_disetujui' => $fcDisetujui,
                'po_disetujui' => $poDisetujui,
                'komitmen_epo' => $komitmenEpo,
                'estimasi_le' => $estimasiLe,
                'selisih_epo_vs_le' => $selisihEpoVsLe,
                'perlu_buffer_saja' => $targetTahunan !== null && ($targetTahunanTercapai || ($status !== 'selesai' && $estimasiLe === 0)),
                'rekomendasi' => $rekomendasiLabel,
            ];
        })->values()->all();

        $persenCapaianS1 = ($targetTahunan && $targetTahunan > 0) ? round(($realisasiS1 / $targetTahunan) * 100, 1) : null;
        $persenCapaianTahunan = ($targetTahunan && $targetTahunan > 0) ? round(($totalRealisasiTahunan / $targetTahunan) * 100, 1) : null;
        $rataLeTersisa = ($targetTahunan !== null && $jumlahBulanTersisa > 0 && $sisaTargetTerkini > 0)
            ? (int) ceil($sisaTargetTerkini / $jumlahBulanTersisa)
            : 0;

        return [
            'target_tahunan' => $targetTahunan,
            'persen_seasonal_acuan' => $persenSeasonal,
            'persen_reguler_acuan' => 100 - $persenSeasonal,
            'target_acuan_seasonal' => $acuanSeasonalKarton,
            'target_acuan_reguler' => $acuanRegulerKarton,
            'realisasi_s1' => $realisasiS1,
            'realisasi_s2' => $totalRealisasiS2,
            'total_realisasi' => $totalRealisasiTahunan,
            'persen_capaian_s1' => $persenCapaianS1,
            'persen_capaian_tahunan' => $persenCapaianTahunan,
            'sisa_target_setelah_s1' => $sisaTargetSetelahS1,
            'sisa_target_terkini' => $sisaTargetTerkini,
            'target_tercapai_s1' => $targetTercapaiS1,
            'target_tahunan_tercapai' => $targetTahunanTercapai,
            'jumlah_bulan_tersisa_s2' => $jumlahBulanTersisa,
            'rata_le_per_bulan_tersisa' => $rataLeTersisa,
            'buffer_kontainer_karton' => EpoService::KARTON_PER_KONTAINER,
            'bulan_semester_2' => $jadwalBulananS2,
        ];
    }

    /**
     * Bagi total karton ke daftar bulan secara adil sehingga penjumlahannya tepat sama dengan total.
     *
     * @param  Collection<int, CarbonImmutable>  $bulanList
     * @return array<string, int>
     */
    private function bagiRataInteger(Collection $bulanList, int $total): array
    {
        $count = $bulanList->count();
        if ($count === 0 || $total <= 0) {
            return $bulanList->mapWithKeys(fn (CarbonImmutable $b) => [$b->format('Y-m') => 0])->all();
        }

        $dasar = intdiv($total, $count);
        $sisa = $total % $count;
        $hasil = [];
        foreach ($bulanList->values() as $idx => $bulan) {
            $hasil[$bulan->format('Y-m')] = $dasar + ($idx < $sisa ? 1 : 0);
        }

        return $hasil;
    }

    /**
     * @return array{usulan: int, disetujui: int}
     */
    private function agregasiForecast(int $idTahunFiskal, CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): array
    {
        $row = DetailForecast::query()
            ->join('forecast', 'forecast.id_forecast', '=', 'detail_forecast.id_forecast')
            ->where('forecast.id_tahun_fiskal', $idTahunFiskal)
            ->whereDate('forecast.periode', '>=', $mulai->toDateString())
            ->whereDate('forecast.periode', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('forecast.id_distributor', $idDistributor))
            ->selectRaw('COALESCE(SUM(detail_forecast.jumlah_karton), 0) as total_usulan, COALESCE(SUM(detail_forecast.jumlah_disetujui), 0) as total_disetujui')
            ->first();

        return [
            'usulan' => (int) ($row->total_usulan ?? 0),
            'disetujui' => (int) ($row->total_disetujui ?? 0),
        ];
    }

    /**
     * @return array<string, array{usulan: int, disetujui: int}>
     */
    private function agregasiForecastBulanan(int $idTahunFiskal, CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): array
    {
        $monthExpr = $this->monthSqlExpression('forecast.periode');
        $rows = DetailForecast::query()
            ->join('forecast', 'forecast.id_forecast', '=', 'detail_forecast.id_forecast')
            ->where('forecast.id_tahun_fiskal', $idTahunFiskal)
            ->whereDate('forecast.periode', '>=', $mulai->toDateString())
            ->whereDate('forecast.periode', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('forecast.id_distributor', $idDistributor))
            ->selectRaw("{$monthExpr} as ym, COALESCE(SUM(detail_forecast.jumlah_karton), 0) as total_usulan, COALESCE(SUM(detail_forecast.jumlah_disetujui), 0) as total_disetujui")
            ->groupBy('ym')
            ->get();

        return $rows->mapWithKeys(fn ($r) => [
            (string) $r->ym => [
                'usulan' => (int) $r->total_usulan,
                'disetujui' => (int) $r->total_disetujui,
            ],
        ])->all();
    }

    private function agregasiPo(int $idTahunFiskal, CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): int
    {
        return (int) DetailPo::query()
            ->join('purchase_order', 'purchase_order.id_po', '=', 'detail_po.id_po')
            ->join('forecast', 'forecast.id_forecast', '=', 'purchase_order.id_forecast')
            ->where('forecast.id_tahun_fiskal', $idTahunFiskal)
            ->where('purchase_order.status', 'Disetujui')
            ->whereDate('forecast.periode', '>=', $mulai->toDateString())
            ->whereDate('forecast.periode', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('forecast.id_distributor', $idDistributor))
            ->sum('detail_po.jumlah_karton');
    }

    /**
     * @return array<string, int>
     */
    private function agregasiPoBulanan(int $idTahunFiskal, CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): array
    {
        $monthExpr = $this->monthSqlExpression('forecast.periode');
        $rows = DetailPo::query()
            ->join('purchase_order', 'purchase_order.id_po', '=', 'detail_po.id_po')
            ->join('forecast', 'forecast.id_forecast', '=', 'purchase_order.id_forecast')
            ->where('forecast.id_tahun_fiskal', $idTahunFiskal)
            ->where('purchase_order.status', 'Disetujui')
            ->whereDate('forecast.periode', '>=', $mulai->toDateString())
            ->whereDate('forecast.periode', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('forecast.id_distributor', $idDistributor))
            ->selectRaw("{$monthExpr} as ym, COALESCE(SUM(detail_po.jumlah_karton), 0) as total_karton")
            ->groupBy('ym')
            ->get();

        return $rows->mapWithKeys(fn ($r) => [(string) $r->ym => (int) $r->total_karton])->all();
    }

    private function agregasiSellOut(CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): int
    {
        return (int) SellOut::query()
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('id_distributor', $idDistributor))
            ->sum('jumlah');
    }

    /**
     * @return array<string, int>
     */
    private function agregasiSellOutBulanan(CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): array
    {
        $monthExpr = $this->monthSqlExpression('tanggal');
        $rows = SellOut::query()
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('id_distributor', $idDistributor))
            ->selectRaw("{$monthExpr} as ym, COALESCE(SUM(jumlah), 0) as total_jumlah")
            ->groupBy('ym')
            ->get();

        return $rows->mapWithKeys(fn ($r) => [(string) $r->ym => (int) $r->total_jumlah])->all();
    }

    private function agregasiSellIn(int $idTahunFiskal, CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): int
    {
        return (int) DB::table('sell_in as si')
            ->join('detail_pengiriman as dg', 'dg.id_detail_pengiriman', '=', 'si.id_detail_pengiriman')
            ->join('detail_po as dp', 'dp.id_detail_po', '=', 'dg.id_detail_po')
            ->join('purchase_order as po', 'po.id_po', '=', 'dp.id_po')
            ->join('forecast as f', 'f.id_forecast', '=', 'po.id_forecast')
            ->where('f.id_tahun_fiskal', $idTahunFiskal)
            ->whereDate('si.tanggal', '>=', $mulai->toDateString())
            ->whereDate('si.tanggal', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('f.id_distributor', $idDistributor))
            ->sum('si.jumlah');
    }

    /**
     * @return array<string, int>
     */
    private function agregasiSellInBulanan(int $idTahunFiskal, CarbonImmutable $mulai, CarbonImmutable $selesai, ?int $idDistributor): array
    {
        $monthExpr = $this->monthSqlExpression('si.tanggal');
        $rows = DB::table('sell_in as si')
            ->join('detail_pengiriman as dg', 'dg.id_detail_pengiriman', '=', 'si.id_detail_pengiriman')
            ->join('detail_po as dp', 'dp.id_detail_po', '=', 'dg.id_detail_po')
            ->join('purchase_order as po', 'po.id_po', '=', 'dp.id_po')
            ->join('forecast as f', 'f.id_forecast', '=', 'po.id_forecast')
            ->where('f.id_tahun_fiskal', $idTahunFiskal)
            ->whereDate('si.tanggal', '>=', $mulai->toDateString())
            ->whereDate('si.tanggal', '<=', $selesai->toDateString())
            ->when($idDistributor, fn ($q) => $q->where('f.id_distributor', $idDistributor))
            ->selectRaw("{$monthExpr} as ym, COALESCE(SUM(si.jumlah), 0) as total_jumlah")
            ->groupBy('ym')
            ->get();

        return $rows->mapWithKeys(fn ($r) => [(string) $r->ym => (int) $r->total_jumlah])->all();
    }

    private function monthSqlExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }
}
