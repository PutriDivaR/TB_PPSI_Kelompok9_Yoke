<?php

namespace App\Http\Controllers\Monitoring;

use App\Http\Controllers\Controller;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengiriman;
use App\Models\Distributor;
use App\Models\MilestonePengiriman;
use App\Models\Pengiriman;
use App\Models\PurchaseOrder;
use App\Models\SellIn;
use App\Services\EpoService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonitoringPengirimanController extends Controller implements HasMiddleware
{
    /**
     * Standar total siklus pengiriman perusahaan: 30 hari kalender sejak PO terbit.
     */
    public const TOTAL_CYCLE_SLA_DAYS = 30;

    /**
     * Standar batas waktu maksimal (hari) untuk tiap tahapan milestone (total = 30 hari).
     *
     * @var array<int, array{nama: string, sla_hari: int}>
     */
    public const MILESTONE_SLA_CONFIG = [
        1 => ['nama' => 'Booking Dikonfirmasi', 'sla_hari' => 3],
        2 => ['nama' => 'Muat di Pelabuhan Asal', 'sla_hari' => 5],
        3 => ['nama' => 'Dalam Perjalanan', 'sla_hari' => 2],
        4 => ['nama' => 'Tiba di Pelabuhan Tujuan', 'sla_hari' => 10],
        5 => ['nama' => 'Barang Diantar Jalur Darat', 'sla_hari' => 3],
        6 => ['nama' => 'Barang Sudah Sampai', 'sla_hari' => 4],
        7 => ['nama' => 'Selesai', 'sla_hari' => 3],
    ];

    public static function middleware(): array
    {
        return [];
    }

    /**
     * Tentukan peran pengguna:
     * 1. Jika pengguna telah login, ambil dari peran akun di database.
     * 2. Jika tidak, gunakan peran simulasi dari request/session.
     */
    private function resolveRole(Request $request): string
    {
        abort_unless(Auth::check(), 401);
        $roleName = mb_strtolower(trim(Auth::user()->peran?->nama_peran ?? ''));

        return match ($roleName) {
            'logistik pusat' => 'logistik',
            'sales area manager' => 'sam',
            default => $roleName,
        };
    }

    /**
     * Tentukan ID distributor aktif:
     * 1. Jika akun distributor login memiliki id_distributor, gunakan id tersebut.
     * 2. Jika tidak, gunakan id default 1.
     */
    private function resolveDistributorId(): int
    {
        abort_unless(Auth::check() && Auth::user()->id_distributor, 403, 'Akun distributor belum terhubung ke perusahaan.');

        return (int) Auth::user()->id_distributor;
    }

    private function shipmentSudahTiba(Pengiriman $shipment): bool
    {
        if (in_array($shipment->status, ['Sampai di Gudang', 'Diterima Sebagian', 'Selesai'], true)) {
            return true;
        }

        if ($shipment->relationLoaded('milestonePengirimanRecords')) {
            return $shipment->milestonePengirimanRecords->where('urutan', '>=', 6)->isNotEmpty();
        }

        return $shipment->milestonePengirimanRecords()->where('urutan', '>=', 6)->exists();
    }

    private function authorizeDistributorShipment(Request $request, Pengiriman $shipment): void
    {
        abort_unless($this->resolveRole($request) === 'distributor', 403);
        $distributorId = $this->resolveDistributorId();
        abort_unless((int) $shipment->po()->with('forecast')->firstOrFail()->forecast->id_distributor === $distributorId, 403);
    }

    /**
     * Daftar 7 standar nama tahap milestone pengiriman.
     *
     * @return array<int, string>
     */
    private function milestoneStagesMap(): array
    {
        return collect(self::MILESTONE_SLA_CONFIG)
            ->mapWithKeys(fn (array $config, int $urutan) => [$urutan => $config['nama']])
            ->all();
    }

    /**
     * Hitung rekomendasi ETA awal (30 hari setelah PO disetujui/diajukan),
     * diselaraskan dengan bulan target forecast PO.
     */
    public function suggestedEtaForPo(PurchaseOrder $po): string
    {
        $poDate = $po->tanggal_disetujui ?? $po->tanggal_pengajuan ?? now();
        $rawEta = Carbon::parse($poDate)->addDays(self::TOTAL_CYCLE_SLA_DAYS);

        if ($po->forecast?->periode) {
            $targetStart = Carbon::parse($po->forecast->periode)->startOfMonth();
            $targetEnd = $targetStart->copy()->endOfMonth();

            if ($rawEta->lt($targetStart)) {
                return $targetStart->toDateString();
            }
            if ($rawEta->gt($targetEnd)) {
                return $targetEnd->toDateString();
            }
        }

        return $rawEta->toDateString();
    }

    /**
     * Evaluasi keterlambatan pengiriman berbasis 2 lapisan:
     * 1. ETA global (eta_awal vs eta_terkini vs tanggal aktual / hari ini).
     * 2. Standar SLA per milestone (total siklus 30 hari).
     *
     * @return array{
     *     is_terlambat: bool,
     *     is_berisiko: bool,
     *     sudah_tiba: bool,
     *     hari_terlambat_eta: int,
     *     hari_revisi_eta: int,
     *     hari_lewat_sla_berjalan: int,
     *     tahap_berisiko: ?string,
     *     milestone_sla: array<int, array{urutan: int, sla_hari: int, durasi_hari: ?int, lewat_hari: int, status: string}>,
     *     ringkasan_alasan: string
     * }
     */
    private function evaluasiKeterlambatan(Pengiriman $shipment, ?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? Carbon::today())->copy()->startOfDay();
        $milestones = $shipment->milestonePengirimanRecords->sortBy('urutan')->values();
        $sudahSelesai = $shipment->status === 'Selesai';
        $sudahTiba = in_array($shipment->status, ['Sampai di Gudang', 'Diterima Sebagian', 'Selesai'], true)
            || $milestones->where('urutan', '>=', 6)->isNotEmpty();

        $etaAwal = Carbon::parse($shipment->eta_awal)->startOfDay();
        $etaTerkini = Carbon::parse($shipment->eta_terkini)->startOfDay();
        $hariRevisiEta = max(0, (int) $etaAwal->diffInDays($etaTerkini, false));

        $milestoneTiba = $milestones->firstWhere('urutan', 6);
        $tanggalBandingEta = $sudahTiba
            ? Carbon::parse($milestoneTiba?->tanggal_pembaruan ?? $shipment->penerimaanBarangRecord?->tanggal_terima ?? $etaTerkini)->startOfDay()
            : $today;

        $hariTerlambatEta = max(0, (int) $etaTerkini->diffInDays($tanggalBandingEta, false));
        $hariTerlambatEtaAwal = max(0, (int) $etaAwal->diffInDays($tanggalBandingEta, false));

        // Evaluasi SLA setiap milestone yang sudah tercatat
        $milestoneSla = [];
        $prevDate = $shipment->po?->tanggal_disetujui ?? $shipment->po?->tanggal_pengajuan;
        $adaMilestoneLewatSla = false;
        $detailPelanggaranSla = [];

        foreach (self::MILESTONE_SLA_CONFIG as $urutan => $config) {
            $recorded = $milestones->firstWhere('urutan', $urutan);
            $slaHari = $config['sla_hari'];

            if ($recorded) {
                $recordedDate = Carbon::parse($recorded->tanggal_pembaruan)->startOfDay();
                $durasiHari = $prevDate
                    ? max(0, (int) Carbon::parse($prevDate)->startOfDay()->diffInDays($recordedDate, false))
                    : null;
                $lewatHari = $durasiHari !== null ? max(0, $durasiHari - $slaHari) : 0;

                if ($lewatHari > 0) {
                    $adaMilestoneLewatSla = true;
                    $detailPelanggaranSla[] = "{$config['nama']} (+{$lewatHari} hr dari SLA {$slaHari} hr)";
                }

                $milestoneSla[$urutan] = [
                    'urutan' => $urutan,
                    'sla_hari' => $slaHari,
                    'durasi_hari' => $durasiHari,
                    'lewat_hari' => $lewatHari,
                    'status' => $lewatHari > 0 ? 'melewati_sla' : 'tepat_waktu',
                ];

                $prevDate = $recorded->tanggal_pembaruan;
            } else {
                $milestoneSla[$urutan] = [
                    'urutan' => $urutan,
                    'sla_hari' => $slaHari,
                    'durasi_hari' => null,
                    'lewat_hari' => 0,
                    'status' => 'belum_tercatat',
                ];
            }
        }

        // Cek apakah milestone berjalan saat ini sudah melewati batas SLA tahap berikutnya
        $hariLewatSlaBerjalan = 0;
        $tahapBerisiko = null;
        if (! $sudahSelesai) {
            $maxUrutan = (int) ($milestones->max('urutan') ?? 0);
            $nextUrutan = $maxUrutan + 1;
            $lastMilestone = $milestones->last();

            if ($nextUrutan <= 7 && $lastMilestone && isset(self::MILESTONE_SLA_CONFIG[$nextUrutan])) {
                $slaNext = self::MILESTONE_SLA_CONFIG[$nextUrutan]['sla_hari'];
                $batasNext = Carbon::parse($lastMilestone->tanggal_pembaruan)->startOfDay()->addDays($slaNext);
                $hariLewatSlaBerjalan = max(0, (int) $batasNext->diffInDays($today, false));
                if ($hariLewatSlaBerjalan > 0) {
                    $tahapBerisiko = self::MILESTONE_SLA_CONFIG[$nextUrutan]['nama'];
                }
            }
        }

        $isTerlambat = ! $sudahSelesai && (
            $shipment->status === 'Terlambat'
            || (! $sudahTiba && ($hariTerlambatEta > 0 || $hariLewatSlaBerjalan > 0 || $adaMilestoneLewatSla))
        );

        $isBerisiko = ! $sudahSelesai && (
            $isTerlambat
            || $hariRevisiEta > 0
            || $hariLewatSlaBerjalan > 0
            || $adaMilestoneLewatSla
        );

        $alasan = [];
        if ($hariTerlambatEta > 0) {
            $alasan[] = "Melewati batas ETA terkini sebanyak {$hariTerlambatEta} hari.";
        } elseif ($hariRevisiEta > 0) {
            $alasan[] = "ETA direvisi mundur {$hariRevisiEta} hari dari ETA awal.";
        }
        if ($tahapBerisiko && $hariLewatSlaBerjalan > 0) {
            $alasan[] = "Tahap {$tahapBerisiko} melewati batas SLA (+{$hariLewatSlaBerjalan} hari).";
        } elseif (! empty($detailPelanggaranSla)) {
            $alasan[] = 'Melewati SLA pada tahap: '.implode(', ', $detailPelanggaranSla).'.';
        }
        $lastKeterangan = $milestones->last()?->keterangan;
        if ($alasan === [] && $lastKeterangan) {
            $alasan[] = $lastKeterangan;
        }

        return [
            'is_terlambat' => $isTerlambat,
            'is_berisiko' => $isBerisiko,
            'sudah_tiba' => $sudahTiba,
            'hari_terlambat_eta' => max($hariTerlambatEta, $hariTerlambatEtaAwal),
            'hari_revisi_eta' => $hariRevisiEta,
            'hari_lewat_sla_berjalan' => $hariLewatSlaBerjalan,
            'tahap_berisiko' => $tahapBerisiko,
            'milestone_sla' => $milestoneSla,
            'ringkasan_alasan' => $alasan !== [] ? implode(' ', $alasan) : 'Terdapat penyesuaian jadwal pengiriman.',
        ];
    }

    /**
     * Dashboard Monitoring Pengiriman (Logistik, Distributor, SAM)
     * Sesuai Dokumen A3 Subbab 3.4.2
     */
    public function index(Request $request): View
    {
        $currentRole = $this->resolveRole($request);
        $distributorId = $currentRole === 'distributor' ? $this->resolveDistributorId() : null;

        $activeDistributor = null;
        if ($currentRole === 'distributor') {
            $activeDistributor = Auth::check() && Auth::user()->distributor
                ? Auth::user()->distributor
                : Distributor::with('wilayah')->find($distributorId);
        }

        // Filter dari request
        $filterDistributor = $request->input('distributor');
        $filterStatus = $request->input('status');
        $filterPeriode = $request->input('periode');

        $query = Pengiriman::query()->with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'detailPengirimanRecords.detailPenerimaanRecords',
            'penerimaanBarangRecord',
        ]);

        // Filter berdasarkan peran
        if ($currentRole === 'distributor') {
            // Distributor HANYA melihat pengiriman miliknya sendiri
            $query->whereHas('po.forecast', function ($q) use ($distributorId) {
                $q->where('id_distributor', $distributorId);
            });
        } elseif ($currentRole === 'sam') {
            // SAM melihat pengiriman di wilayahnya (Sumatera Barat)
            if ($filterDistributor && $filterDistributor !== 'semua'
                && Distributor::whereKey($filterDistributor)->where('id_wilayah', 1)->exists()) {
                $query->whereHas('po.forecast', function ($q) use ($filterDistributor) {
                    $q->where('id_distributor', $filterDistributor);
                });
            } else {
                $query->whereHas('po.forecast.distributor', function ($q) {
                    $q->where('id_wilayah', 1);
                });
            }
        } elseif ($filterDistributor && $filterDistributor !== 'semua') {
            $query->whereHas('po.forecast', function ($q) use ($filterDistributor) {
                $q->where('id_distributor', $filterDistributor);
            });
        }

        if ($filterPeriode && $filterPeriode !== 'semua' && preg_match('/^\d{4}-\d{2}$/', (string) $filterPeriode)) {
            [$tahunPeriode, $bulanPeriode] = explode('-', (string) $filterPeriode);
            $query->whereHas('po.forecast', function ($q) use ($tahunPeriode, $bulanPeriode) {
                $q->whereYear('periode', (int) $tahunPeriode)
                    ->whereMonth('periode', (int) $bulanPeriode);
            });
        }

        if ($filterStatus && $filterStatus !== 'semua' && $filterStatus !== 'Terlambat') {
            $query->where('status', $filterStatus);
        }

        $shipments = $query->orderBy('id_pengiriman', 'desc')->get()->each(function (Pengiriman $shipment): void {
            $shipment->setAttribute('penerimaan_lengkap', EpoService::pengirimanSelesai($shipment));
            $shipment->setAttribute('sudah_tiba', $this->shipmentSudahTiba($shipment));
            $shipment->setAttribute('evaluasi_sla', $this->evaluasiKeterlambatan($shipment));
        });

        if ($filterStatus === 'Terlambat') {
            $shipments = $shipments->filter(fn (Pengiriman $s) => $s->evaluasi_sla['is_terlambat'])->values();
        } elseif (in_array($filterStatus, ['Dalam Perjalanan', 'Menunggu Muat'], true)) {
            $shipments = $shipments->filter(fn (Pengiriman $s) => ! $s->evaluasi_sla['is_terlambat'])->values();
        }

        // Hitung Ringkasan Statistik sesuai lingkup peran
        $allShipmentsQuery = Pengiriman::with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'detailPengirimanRecords.detailPenerimaanRecords',
            'penerimaanBarangRecord',
        ]);
        if ($currentRole === 'distributor') {
            $allShipmentsQuery->whereHas('po.forecast', function ($q) use ($distributorId) {
                $q->where('id_distributor', $distributorId);
            });
        } elseif ($currentRole === 'sam') {
            $allShipmentsQuery->whereHas('po.forecast.distributor', function ($q) {
                $q->where('id_wilayah', 1);
            });
        }
        $allShipments = $allShipmentsQuery->get()->each(function (Pengiriman $shipment): void {
            $shipment->setAttribute('penerimaan_lengkap', EpoService::pengirimanSelesai($shipment));
            $shipment->setAttribute('evaluasi_sla', $this->evaluasiKeterlambatan($shipment));
        });

        $totalAktif = $allShipments->where('status', '!=', 'Selesai')->count();
        $dalamPerjalanan = $allShipments->filter(
            fn (Pengiriman $s) => $s->status === 'Dalam Perjalanan' && ! $s->evaluasi_sla['is_terlambat']
        )->count();
        $menungguMuat = $allShipments->filter(
            fn (Pengiriman $s) => $s->status === 'Menunggu Muat' && ! $s->evaluasi_sla['is_terlambat']
        )->count();
        $terlambatItems = $allShipments->filter(fn (Pengiriman $s) => $s->evaluasi_sla['is_terlambat']);
        $totalTerlambat = $terlambatItems->count();
        $maxHariTerlambat = (int) $terlambatItems->max(
            fn (Pengiriman $s) => max($s->evaluasi_sla['hari_terlambat_eta'], $s->evaluasi_sla['hari_lewat_sla_berjalan'])
        );

        // Volume pengiriman dalam karton
        $totalVolumeKarton = 0;
        $volumeDalamPerjalanan = 0;
        foreach ($allShipments as $s) {
            $vol = 0;
            foreach ($s->detailPengirimanRecords as $dp) {
                $vol += (int) $dp->jumlah_dikirim;
            }
            $totalVolumeKarton += $vol;
            if ($s->status === 'Dalam Perjalanan') {
                $volumeDalamPerjalanan += $vol;
            }
        }

        $distributorAktifCount = $allShipments->pluck('po.forecast.id_distributor')->filter()->unique()->count();
        $distributorList = $currentRole === 'sam'
            ? Distributor::where('id_wilayah', 1)->get()
            : Distributor::all();

        // Kontainer yang berisiko / terlambat untuk alert section (real-time ETA & SLA)
        $delayedContainers = $allShipments->filter(
            fn (Pengiriman $s) => $s->evaluasi_sla['is_terlambat'] || $s->evaluasi_sla['is_berisiko']
        )->values();

        // Hanya PO berstatus Disetujui yang masih memiliki sisa karton belum dikirim (sisa > 0).
        // Jika seluruh karton PO sudah dikirim ke kontainer (baik berjalan maupun selesai), PO otomatis hilang dari daftar.
        $purchaseOrders = $currentRole === 'logistik'
            ? PurchaseOrder::query()
                ->where('status', 'Disetujui')
                ->with(['forecast.distributor', 'detailPoRecordsAsPo.produk', 'detailPoRecordsAsPo.detailPengirimanRecords'])
                ->orderByDesc('id_po')
                ->get()
                ->map(function (PurchaseOrder $po): ?PurchaseOrder {
                    $items = $po->detailPoRecordsAsPo->map(function ($detailPo): array {
                        $sudahDikirim = (int) $detailPo->detailPengirimanRecords->sum('jumlah_dikirim');
                        $sisa = max(0, (int) $detailPo->jumlah_karton - $sudahDikirim);

                        return [
                            'id_detail_po' => (int) $detailPo->id_detail_po,
                            'kode_sku' => $detailPo->produk?->kode_sku ?? '-',
                            'nama_produk' => $detailPo->produk?->nama_produk ?? '-',
                            'total_po' => (int) $detailPo->jumlah_karton,
                            'sudah_dikirim' => $sudahDikirim,
                            'sisa' => $sisa,
                        ];
                    })->filter(fn (array $item) => $item['sisa'] > 0)->values();

                    $totalSisa = (int) $items->sum('sisa');
                    if ($totalSisa <= 0) {
                        return null;
                    }

                    $po->setAttribute('suggested_eta_awal', $this->suggestedEtaForPo($po));
                    $po->setAttribute('total_sisa_karton', $totalSisa);
                    $po->setAttribute('total_po_karton', (int) $po->detailPoRecordsAsPo->sum('jumlah_karton'));
                    $po->setAttribute('remaining_items', $items->all());

                    return $po;
                })
                ->filter()
                ->values()
            : collect();

        $periodeList = $allShipments
            ->pluck('po.forecast.periode')
            ->filter()
            ->map(fn ($periode) => Carbon::parse($periode)->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values();

        return view('pages.monitoring.index', [
            'currentRole' => $currentRole,
            'activeDistributor' => $activeDistributor,
            'shipments' => $shipments,
            'purchaseOrders' => $purchaseOrders,
            'distributorList' => $distributorList,
            'periodeList' => $periodeList,
            'filterDistributor' => $filterDistributor,
            'filterStatus' => $filterStatus,
            'filterPeriode' => $filterPeriode,
            'stats' => [
                'total_aktif' => $totalAktif,
                'dalam_perjalanan' => $dalamPerjalanan,
                'menunggu_muat' => $menungguMuat,
                'total_terlambat' => $totalTerlambat,
                'max_hari_terlambat' => $maxHariTerlambat,
                'total_volume' => $totalVolumeKarton,
                'volume_perjalanan' => $volumeDalamPerjalanan,
                'distributor_aktif' => $distributorAktifCount,
            ],
            'delayedContainers' => $delayedContainers,
        ]);
    }

    /**
     * Simpan Pengiriman Kontainer Baru (Khusus Logistik Pusat)
     * Mengisi tabel pengiriman dan membuat milestone 1 (Booking Dikonfirmasi)
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(Auth::check() && $this->resolveRole($request) === 'logistik', 403, 'Hanya Logistik Pusat yang dapat mendaftarkan pengiriman.');

        $values = $request->validate([
            'id_po' => ['required', 'exists:purchase_order,id_po'],
            'nomor_kontainer' => ['required', 'string', 'max:60', 'unique:pengiriman,nomor_kontainer'],
            'nama_vessel' => ['nullable', 'string', 'max:150'],
            'eta_awal' => ['required', 'date_format:Y-m-d'],
            'eta_terkini' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:eta_awal'],
            'status' => ['required', 'string', 'max:40'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'items' => ['nullable', 'array'],
            'items.*.id_detail_po' => ['required_with:items', 'integer', 'distinct', 'exists:detail_po,id_detail_po'],
            'items.*.jumlah_dikirim' => ['required_with:items', 'integer', 'min:0', 'max:2147483647'],
        ]);

        $shipment = DB::transaction(function () use ($values) {
            $po = PurchaseOrder::query()->whereKey($values['id_po'])->lockForUpdate()
                ->with(['forecast', 'detailPoRecordsAsPo.produk'])->firstOrFail();
            if ($po->status !== 'Disetujui') {
                throw ValidationException::withMessages(['id_po' => ['Pengiriman hanya dapat dibuat untuk PO yang sudah disetujui Logistik.']]);
            }
            if (Carbon::parse($values['eta_awal'])->format('Y-m') !== $po->forecast->periode->format('Y-m')) {
                throw ValidationException::withMessages(['eta_awal' => ['ETA awal harus berada pada bulan target forecast '.$po->forecast->periode->translatedFormat('F Y').'.']]);
            }

            $detailPoById = $po->detailPoRecordsAsPo->keyBy('id_detail_po');
            $remainingByDetailId = [];
            foreach ($po->detailPoRecordsAsPo as $detailPo) {
                $sudahDikirim = (int) DetailPengiriman::query()
                    ->where('id_detail_po', $detailPo->id_detail_po)
                    ->sum('jumlah_dikirim');
                $remainingByDetailId[$detailPo->id_detail_po] = max(0, (int) $detailPo->jumlah_karton - $sudahDikirim);
            }

            if (array_sum($remainingByDetailId) <= 0) {
                throw ValidationException::withMessages(['id_po' => ['Seluruh kuantitas PO ini sudah tercatat pada pengiriman dan tidak dapat diinput kembali.']]);
            }

            $barisTerkirim = [];
            if (! empty($values['items'])) {
                foreach ($values['items'] as $item) {
                    $idDetailPo = (int) $item['id_detail_po'];
                    $detailPo = $detailPoById->get($idDetailPo);
                    if (! $detailPo) {
                        throw ValidationException::withMessages(['items' => ['Rincian produk bukan milik PO yang dipilih.']]);
                    }
                    $sisa = $remainingByDetailId[$idDetailPo] ?? 0;
                    $jumlah = (int) $item['jumlah_dikirim'];
                    if ($jumlah > $sisa) {
                        $namaProduk = $detailPo->produk?->nama_produk ?? 'produk terpilih';
                        throw ValidationException::withMessages(['items' => ["Jumlah dikirim untuk {$namaProduk} ({$jumlah} karton) melebihi sisa PO ({$sisa} karton)."]]);
                    }
                    if ($jumlah > 0) {
                        $barisTerkirim[] = ['detail' => $detailPo, 'jumlah' => $jumlah];
                    }
                }
                if ($barisTerkirim === []) {
                    throw ValidationException::withMessages(['items' => ['Masukkan minimal 1 karton muatan untuk didaftarkan ke kontainer ini.']]);
                }
            } else {
                foreach ($po->detailPoRecordsAsPo as $detailPo) {
                    $sisa = $remainingByDetailId[$detailPo->id_detail_po] ?? 0;
                    if ($sisa > 0) {
                        $barisTerkirim[] = ['detail' => $detailPo, 'jumlah' => $sisa];
                    }
                }
            }

            $shipment = Pengiriman::create([
                'id_po' => $po->id_po,
                'nomor_kontainer' => trim($values['nomor_kontainer']),
                'nama_vessel' => $values['nama_vessel'] ?? null,
                'eta_awal' => $values['eta_awal'],
                'eta_terkini' => $values['eta_terkini'] ?? $values['eta_awal'],
                'status' => $values['status'],
            ]);

            // Milestone awal: Booking Dikonfirmasi
            MilestonePengiriman::create([
                'id_pengiriman' => $shipment->id_pengiriman,
                'urutan' => 1,
                'nama_tahap' => 'Booking Dikonfirmasi',
                'tanggal_pembaruan' => now(),
                'keterangan' => $values['keterangan'] ?? 'Jadwal dan nomor kontainer telah didaftarkan oleh Logistik Pusat.',
            ]);

            foreach ($barisTerkirim as $baris) {
                DetailPengiriman::create([
                    'id_pengiriman' => $shipment->id_pengiriman,
                    'id_detail_po' => $baris['detail']->id_detail_po,
                    'jumlah_dikirim' => $baris['jumlah'],
                ]);
            }

            return $shipment;
        });

        return redirect()->route('monitoring.index', ['role' => 'logistik'])
            ->with('success', "Pengiriman kontainer {$shipment->nomor_kontainer} berhasil didaftarkan.");
    }

    /**
     * Detail Pengiriman Kontainer
     * Sesuai Dokumen A3 Layar 3
     */
    public function detail(Request $request, $id): View
    {
        $currentRole = $this->resolveRole($request);

        $shipment = Pengiriman::with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'detailPengirimanRecords.detailPenerimaanRecords',
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])->find($id);

        if (! $shipment) {
            abort(404, 'Data pengiriman tidak ditemukan.');
        }
        if ($currentRole === 'distributor') {
            $this->authorizeDistributorShipment($request, $shipment);
        } elseif ($currentRole === 'sam') {
            abort_unless((int) $shipment->po?->forecast?->distributor?->id_wilayah === 1, 403, 'Pengiriman berada di luar wilayah Anda.');
        }

        $shipment->setAttribute('penerimaan_lengkap', EpoService::pengirimanSelesai($shipment));
        $shipment->setAttribute('sudah_tiba', $this->shipmentSudahTiba($shipment));
        $shipment->setAttribute('evaluasi_sla', $this->evaluasiKeterlambatan($shipment));

        return view('pages.monitoring.detail', [
            'currentRole' => $currentRole,
            'shipment' => $shipment,
            'slaConfig' => self::MILESTONE_SLA_CONFIG,
        ]);
    }

    /**
     * Form Pembaruan Status Pengiriman (Khusus Tim Logistik Pusat & Konfirmasi Distributor)
     * Sesuai Dokumen A3 Layar 4 & 5
     */
    public function updateStatus(Request $request, $id): View
    {
        $currentRole = $this->resolveRole($request);

        $shipment = Pengiriman::with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'detailPengirimanRecords.detailPenerimaanRecords',
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])->find($id);

        if (! $shipment) {
            abort(404, 'Data pengiriman tidak ditemukan.');
        }
        $shipment->setAttribute('penerimaan_lengkap', EpoService::pengirimanSelesai($shipment));
        $shipment->setAttribute('evaluasi_sla', $this->evaluasiKeterlambatan($shipment));

        return view('pages.monitoring.update', [
            'currentRole' => $currentRole,
            'shipment' => $shipment,
            'milestoneStages' => $this->milestoneStagesMap(),
            'slaConfig' => self::MILESTONE_SLA_CONFIG,
            'totalCycleSlaDays' => self::TOTAL_CYCLE_SLA_DAYS,
        ]);
    }

    /**
     * Simpan Pembaruan Status Milestone (Khusus Logistik Pusat untuk Tahap 1 s.d. 6)
     * Tahap 7 (Selesai) dilakukan secara eksklusif oleh Distributor melalui Konfirmasi Penerimaan.
     */
    public function storeMilestone(Request $request, $id): RedirectResponse
    {
        $currentRole = $this->resolveRole($request);

        $request->validate([
            'nama_tahap' => 'required|string',
            'tanggal_pembaruan' => 'required|date',
            'waktu_pembaruan' => 'nullable|string',
            'eta_terkini' => 'nullable|date',
            'keterangan' => 'nullable|string',
            'nomor_invoice' => 'nullable|string|max:60',
            'nomor_do' => 'nullable|string|max:60',
        ]);

        $shipment = Pengiriman::with(['po', 'milestonePengirimanRecords', 'detailPengirimanRecords'])->findOrFail($id);

        if ($request->filled('eta_terkini') && Carbon::parse($request->input('eta_terkini'))->lt(Carbon::parse($shipment->eta_awal))) {
            return back()->withErrors(['eta_terkini' => 'ETA terkini tidak boleh lebih awal dari ETA awal.'])->withInput();
        }

        $namaTahapInput = $request->input('nama_tahap');
        if ($namaTahapInput === 'Muat di Pelabuhan Asal') {
            $request->validate([
                'nomor_invoice' => 'required|string|max:60',
                'nomor_do' => 'required|string|max:60',
            ]);
        }

        // Logistik Pusat tidak dapat mengubah status ke "Selesai"
        if ($namaTahapInput === 'Selesai') {
            return back()->with('error', 'Pembaruan status Selesai hanya dapat dilakukan oleh Distributor melalui Formulir Konfirmasi Penerimaan Barang.');
        }

        $milestoneStages = $this->milestoneStagesMap();

        $currentMaxUrutan = (int) $shipment->milestonePengirimanRecords->max('urutan');
        $expectedNextUrutan = $currentMaxUrutan + 1;

        if ($currentMaxUrutan >= 6) {
            return back()->with('error', 'Tahapan fisik logistik telah selesai (Barang Sudah Sampai). Menunggu konfirmasi penerimaan oleh Distributor.');
        }

        $inputUrutan = array_search($namaTahapInput, $milestoneStages, true);

        if ($inputUrutan === false) {
            return back()->with('error', 'Tahap milestone yang dipilih tidak valid.');
        }

        if ($inputUrutan <= $currentMaxUrutan) {
            return back()->with('error', 'Tidak dapat memperbarui ke milestone yang sudah selesai atau sama dengan status saat ini.');
        }

        if ($inputUrutan !== $expectedNextUrutan) {
            return back()->with('error', "Tahapan harus diperbarui secara berurutan. Tahap berikutnya adalah '{$milestoneStages[$expectedNextUrutan]}'.");
        }

        [$terlambatSlaAtauEta, $alasanTerlambat] = DB::transaction(function () use ($shipment, $request, $expectedNextUrutan, $namaTahapInput) {
            $datetime = Carbon::parse($request->input('tanggal_pembaruan').' '.($request->input('waktu_pembaruan') ?? '12:00:00'));
            $etaTerkiniAktif = $request->filled('eta_terkini') ? $request->input('eta_terkini') : $shipment->eta_terkini;

            $prevMilestone = $shipment->milestonePengirimanRecords->firstWhere('urutan', $expectedNextUrutan - 1);
            $baselineDate = $prevMilestone?->tanggal_pembaruan ?? $shipment->po?->tanggal_disetujui ?? $shipment->po?->tanggal_pengajuan;
            $slaHariTahap = self::MILESTONE_SLA_CONFIG[$expectedNextUrutan]['sla_hari'] ?? null;

            $melewatiEta = $datetime->copy()->startOfDay()->gt(Carbon::parse($etaTerkiniAktif)->startOfDay());
            $durasiHari = $baselineDate
                ? max(0, (int) Carbon::parse($baselineDate)->startOfDay()->diffInDays($datetime->copy()->startOfDay(), false))
                : 0;
            $melewatiSlaTahap = $baselineDate !== null && $slaHariTahap !== null && $durasiHari > $slaHariTahap;

            MilestonePengiriman::create([
                'id_pengiriman' => $shipment->id_pengiriman,
                'urutan' => $expectedNextUrutan,
                'nama_tahap' => $namaTahapInput,
                'tanggal_pembaruan' => $datetime,
                'keterangan' => $request->input('keterangan'),
            ]);

            if ($namaTahapInput === 'Muat di Pelabuhan Asal') {
                foreach ($shipment->detailPengirimanRecords as $line) {
                    SellIn::updateOrCreate(
                        ['id_detail_pengiriman' => $line->id_detail_pengiriman],
                        [
                            'nomor_invoice' => $request->input('nomor_invoice'),
                            'nomor_do' => $request->input('nomor_do'),
                            'jumlah' => $line->jumlah_dikirim,
                            'tanggal' => $datetime->toDateString(),
                        ]
                    );
                }
            }

            $updatePayload = [];
            if ($request->filled('eta_terkini')) {
                $updatePayload['eta_terkini'] = $etaTerkiniAktif;
            }

            // Sinkronisasi status pengiriman terhadap ETA & SLA tahap
            $alasan = [];
            if ($melewatiEta) {
                $alasan[] = 'tanggal kejadian melewati ETA';
            }
            if ($melewatiSlaTahap) {
                $selisih = $durasiHari - $slaHariTahap;
                $alasan[] = "durasi tahap {$durasiHari} hari melewati SLA {$slaHariTahap} hari (+{$selisih} hari)";
            }

            if ($namaTahapInput === 'Barang Sudah Sampai') {
                $updatePayload['status'] = 'Sampai di Gudang';
            } elseif ($melewatiEta || $melewatiSlaTahap || $shipment->status === 'Terlambat') {
                $updatePayload['status'] = 'Terlambat';
            } elseif (in_array($namaTahapInput, ['Dalam Perjalanan', 'Tiba di Pelabuhan Tujuan', 'Barang Diantar Jalur Darat'], true)) {
                $updatePayload['status'] = 'Dalam Perjalanan';
            }

            if ($updatePayload !== []) {
                $shipment->update($updatePayload);
            }

            return [$melewatiEta || $melewatiSlaTahap, implode(' dan ', $alasan)];
        });

        $successMessage = "Status pengiriman berhasil diperbarui ke tahap: {$namaTahapInput}.";
        if ($terlambatSlaAtauEta && $namaTahapInput !== 'Barang Sudah Sampai') {
            $successMessage .= " Peringatan: {$alasanTerlambat}, sehingga status pengiriman ditandai Terlambat.";
        }

        return redirect()->route('monitoring.detail', $shipment->id_pengiriman)
            ->with('success', $successMessage);
    }

    /**
     * Form Konfirmasi Penerimaan Barang (Khusus Distributor)
     * Sesuai Dokumen A3 Layar 6
     */
    public function konfirmasi(Request $request, $id): View
    {
        $currentRole = $this->resolveRole($request);
        $shipment = Pengiriman::with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'detailPengirimanRecords.detailPenerimaanRecords',
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])->find($id);

        if (! $shipment) {
            abort(404, 'Data pengiriman tidak ditemukan.');
        }
        $this->authorizeDistributorShipment($request, $shipment);
        $shipment->setAttribute('penerimaan_lengkap', EpoService::pengirimanSelesai($shipment));
        if ($shipment->penerimaan_lengkap) {
            return redirect()->route('monitoring.detail', $shipment->id_pengiriman)
                ->with('info', 'Seluruh jumlah pengiriman sudah tercatat diterima.');
        }
        if (! $this->shipmentSudahTiba($shipment)) {
            return redirect()->route('monitoring.detail', $shipment->id_pengiriman)
                ->with('error', 'Konfirmasi penerimaan tersedia setelah barang tercatat sampai di gudang.');
        }

        return view('pages.monitoring.konfirmasi', [
            'currentRole' => $currentRole,
            'shipment' => $shipment,
        ]);
    }

    /**
     * Simpan Konfirmasi Penerimaan Barang (Khusus Distributor)
     * Mengisi tabel penerimaan_barang, detail_penerimaan, mencatat milestone 7 (Selesai),
     * dan mengubah status pengiriman menjadi 'Selesai'.
     * Sesuai Dokumen A3 Layar 6
     */
    public function storeKonfirmasi(Request $request, $id): RedirectResponse
    {
        $values = $request->validate([
            'tanggal_pembaruan' => ['required', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_detail_pengiriman' => ['required', 'integer', 'distinct', 'exists:detail_pengiriman,id_detail_pengiriman'],
            'items.*.jumlah_diterima' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'items.*.jumlah_baik' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);
        $shipmentId = (int) $id;

        [$selesai, $jumlahDiterima] = DB::transaction(function () use ($shipmentId, $values, $request) {
            $shipment = Pengiriman::query()->whereKey($shipmentId)->lockForUpdate()
                ->with('detailPengirimanRecords')->firstOrFail();
            $this->authorizeDistributorShipment($request, $shipment);
            if ($shipment->status === 'Selesai') {
                throw ValidationException::withMessages(['items' => 'Penerimaan pada pengiriman yang sudah selesai tidak dapat diubah.']);
            }
            if (! $this->shipmentSudahTiba($shipment)) {
                throw ValidationException::withMessages(['items' => 'Penerimaan hanya dapat dicatat setelah barang tercatat sampai di gudang.']);
            }
            $lines = $shipment->detailPengirimanRecords->keyBy('id_detail_pengiriman');
            $receivedIds = collect($values['items'])->pluck('id_detail_pengiriman')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $shipmentLineIds = $lines->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($receivedIds !== $shipmentLineIds) {
                throw ValidationException::withMessages(['items' => 'Cantumkan jumlah diterima untuk setiap produk dalam pengiriman.']);
            }
            foreach ($values['items'] as $item) {
                $line = $lines->get($item['id_detail_pengiriman']);
                if (! $line || $item['jumlah_diterima'] > $line->jumlah_dikirim) {
                    throw ValidationException::withMessages(['items' => 'Jumlah diterima tidak boleh melebihi jumlah yang dikirim.']);
                }
                if ($item['jumlah_baik'] > $item['jumlah_diterima']) {
                    throw ValidationException::withMessages(['items' => 'Jumlah kondisi baik tidak boleh melebihi jumlah yang diterima.']);
                }
            }

            $datetime = Carbon::parse($request->input('tanggal_pembaruan').' '.now()->format('H:i:s'));
            $penerimaan = $shipment->penerimaanBarangRecord()->first();
            if ($penerimaan) {
                if ($penerimaan->tanggal_terima->toDateString() !== $datetime->toDateString()) {
                    throw ValidationException::withMessages([
                        'tanggal_pembaruan' => 'Tanggal kedatangan yang sudah tercatat tidak dapat diganti. Catat kedatangan berikutnya sebagai pengiriman baru agar periode laporan tetap akurat.',
                    ]);
                }
                $penerimaan->update(['tanggal_terima' => $datetime]);
            } else {
                $penerimaan = $shipment->penerimaanBarangRecord()->create(['tanggal_terima' => $datetime]);
            }

            foreach ($values['items'] as $item) {
                $jumlahDiterimaBaris = (int) $item['jumlah_diterima'];
                $jumlahBaik = (int) $item['jumlah_baik'];
                $kondisi = $jumlahDiterimaBaris === 0
                    ? 'Belum Diterima'
                    : ($jumlahBaik === $jumlahDiterimaBaris
                        ? 'Diterima Baik'
                        : ($jumlahBaik === 0 ? 'Rusak' : 'Rusak Sebagian'));
                DetailPenerimaan::query()->updateOrCreate(
                    [
                        'id_penerimaan' => $penerimaan->id_penerimaan,
                        'id_detail_pengiriman' => $item['id_detail_pengiriman'],
                    ],
                    [
                        'jumlah_diterima' => $jumlahDiterimaBaris,
                        'jumlah_baik' => $jumlahBaik,
                        'kondisi' => $kondisi,
                    ]
                );
            }

            $shipment->load('detailPengirimanRecords.detailPenerimaanRecords');
            $selesai = EpoService::pengirimanSelesai($shipment);
            $jumlahDiterima = (int) $shipment->detailPengirimanRecords
                ->sum(fn ($line) => $line->detailPenerimaanRecords->sum('jumlah_diterima'));
            $shipment->update(['status' => $selesai ? 'Selesai' : ($jumlahDiterima > 0 ? 'Diterima Sebagian' : 'Sampai di Gudang')]);
            if ($selesai && ! $shipment->milestonePengirimanRecords()->where('urutan', 7)->exists()) {
                MilestonePengiriman::create([
                    'id_pengiriman' => $shipment->id_pengiriman,
                    'urutan' => 7,
                    'nama_tahap' => 'Selesai',
                    'tanggal_pembaruan' => $datetime,
                    'keterangan' => $request->input('keterangan')
                        ?: 'Seluruh kuantitas pengiriman telah diterima.',
                ]);
            }

            return [$selesai, $jumlahDiterima];
        });

        return redirect()->route('monitoring.detail', $shipmentId)
            ->with('success', $selesai
                ? 'Seluruh penerimaan barang berhasil dicatat. Pengiriman ditandai selesai.'
                : number_format($jumlahDiterima, 0, ',', '.').' karton telah tercatat diterima. Perbarui jumlah kumulatif saat ada barang tambahan.');
    }
}
