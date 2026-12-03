<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\TahunFiskalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TahunFiskal extends YokeModel
{
    /** @use HasFactory<TahunFiskalFactory> */
    use HasFactory;

    public const STATUS_DRAF = 'Draf';

    public const STATUS_AKTIF = 'Aktif';

    public const STATUS_SELESAI = 'Selesai';

    public const TARGET_PORSI_SEASONAL_MIN = 80;

    public const TARGET_PORSI_SEASONAL_MAX = 90;

    public const TARGET_PORSI_SEASONAL_DEFAULT = 85;

    public const TARGET_PORSI_REGULER_MIN = 10;

    public const TARGET_PORSI_REGULER_MAX = 20;

    protected $table = 'tahun_fiskal';

    protected $primaryKey = 'id_tahun_fiskal';

    protected $fillable = ['tanggal_mulai', 'tanggal_selesai', 'status', 'target_tahunan', 'persen_seasonal'];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'target_tahunan' => 'integer',
            'persen_seasonal' => 'integer',
        ];
    }

    public function acuanPersenSeasonal(): int
    {
        return $this->persen_seasonal ?? self::TARGET_PORSI_SEASONAL_DEFAULT;
    }

    public function targetAcuanSeasonal(): ?int
    {
        if (! $this->target_tahunan) {
            return null;
        }

        return (int) round($this->target_tahunan * ($this->acuanPersenSeasonal() / 100));
    }

    public function targetAcuanReguler(): ?int
    {
        $seasonal = $this->targetAcuanSeasonal();
        if ($seasonal === null || ! $this->target_tahunan) {
            return null;
        }

        return max(0, $this->target_tahunan - $seasonal);
    }

    public function forecastRecords(): HasMany
    {
        return $this->hasMany(Forecast::class, 'id_tahun_fiskal', 'id_tahun_fiskal');
    }

    public function getLabelAttribute(): string
    {
        return $this->tanggal_mulai->format('Y').'/'.$this->tanggal_selesai->format('Y');
    }

    /**
     * Semester 1 (Seasonal Time): 6 bulan pertama (1 Oktober - 31 Maret), porsi target 80%-90%.
     *
     * @return array{mulai: CarbonImmutable, selesai: CarbonImmutable}
     */
    public function semesterSatuRentang(): array
    {
        $mulai = CarbonImmutable::instance($this->tanggal_mulai)->startOfDay();
        $batasAkhir = CarbonImmutable::instance($this->tanggal_selesai)->startOfDay();
        $akhirS1 = $mulai->addMonthsNoOverflow(6)->subDay();

        return [
            'mulai' => $mulai,
            'selesai' => $akhirS1->lessThan($batasAkhir) ? $akhirS1 : $batasAkhir,
        ];
    }

    /**
     * Semester 2 (Reguler / Latest Estimate): 6 bulan berikutnya (1 April - 30 September), sisa target 10%-20%.
     *
     * @return array{mulai: CarbonImmutable, selesai: CarbonImmutable}
     */
    public function semesterDuaRentang(): array
    {
        $s1 = $this->semesterSatuRentang();
        $mulai = $s1['selesai']->addDay();
        $selesai = CarbonImmutable::instance($this->tanggal_selesai)->startOfDay();

        return [
            'mulai' => $mulai->lessThanOrEqualTo($selesai) ? $mulai : $selesai,
            'selesai' => $selesai,
        ];
    }

    public function semesterUntukTanggal(CarbonInterface $tanggal): ?int
    {
        $tgl = CarbonImmutable::instance($tanggal)->startOfDay();
        if ($tgl->lessThan($this->tanggal_mulai->startOfDay()) || $tgl->greaterThan($this->tanggal_selesai->startOfDay())) {
            return null;
        }
        $s1 = $this->semesterSatuRentang();

        return $tgl->lessThanOrEqualTo($s1['selesai']) ? 1 : 2;
    }

    /**
     * Tentukan fase semester (Seasonal Time vs Reguler / Latest Estimate) untuk suatu tanggal/bulan.
     *
     * Siklus tahun fiskal PT Yoke Food Industries (1 Okt - 30 Sep) dibagi 2 semester (bukan kuartal):
     * - Semester 1 (Okt-Mar): Seasonal Time (hari besar), menyerap 80%-90% target tahunan.
     * - Semester 2 (Apr-Sep): Reguler / Latest Estimate (LE), breakdown sisa 10%-20% atau buffer 1 kontainer.
     *
     * @return array{
     *     semester: int,
     *     kode: string,
     *     nama: string,
     *     nama_singkat: string,
     *     rentang_bulan: string,
     *     porsi_target: string,
     *     bulan_ke: int,
     *     sisa_bulan_semester: int,
     *     keterangan: string
     * }
     */
    public static function faseUntukTanggal(CarbonInterface $tanggal): array
    {
        $bulan = (int) $tanggal->month;
        // Urutan bulan dalam siklus fiskal (Oktober = 1 ... Maret = 6, April = 7 ... September = 12)
        $bulanKe = $bulan >= 10 ? ($bulan - 9) : ($bulan + 3);
        $isSeasonal = $bulanKe <= 6;

        if ($isSeasonal) {
            return [
                'semester' => 1,
                'kode' => 'seasonal',
                'nama' => 'Semester 1 · Seasonal Time (Momen Krusial)',
                'nama_singkat' => 'Semester 1 · Seasonal Time',
                'rentang_bulan' => 'Oktober – Maret',
                'porsi_target' => '80% – 90% Target Tahunan',
                'bulan_ke' => $bulanKe,
                'sisa_bulan_semester' => 6 - $bulanKe + 1,
                'keterangan' => 'Periode momen hari besar (Oktober–Maret) dengan serapan utama 80%–90% target tahunan.',
            ];
        }

        return [
            'semester' => 2,
            'kode' => 'reguler',
            'nama' => 'Semester 2 · Reguler (Latest Estimate)',
            'nama_singkat' => 'Semester 2 · Reguler (LE)',
            'rentang_bulan' => 'April – September',
            'porsi_target' => '10% – 20% Sisa / Buffer',
            'bulan_ke' => $bulanKe,
            'sisa_bulan_semester' => 12 - $bulanKe + 1,
            'keterangan' => 'Periode reguler pasca-seasonal: fokus Latest Estimate bulanan (breakdown sisa 10%–20%) atau order buffer cadangan min. 1 kontainer bila target tahunan sudah tercapai.',
        ];
    }
}
