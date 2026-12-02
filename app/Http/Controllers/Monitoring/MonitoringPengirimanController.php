<?php

namespace App\Http\Controllers\Monitoring;

use App\Http\Controllers\Controller;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengiriman;
use App\Models\Distributor;
use App\Models\MilestonePengiriman;
use App\Models\PenerimaanBarang;
use App\Models\Pengiriman;
use App\Models\PurchaseOrder;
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
    public static function middleware(): array
    {
        return [];
    }

    /**
     * Tentukan peran pengguna:
     * 1. Jika pengguna telah login, ambil dari peran akun di database.
     * 2. Jika tidak, gunakan peran simulasi dari request/session.
     */
    private function resolveRole(Request $request, string $default = 'distributor'): string
    {
        if (Auth::check()) {
            $roleName = mb_strtolower(trim(Auth::user()->peran?->nama_peran ?? ''));

            return match ($roleName) {
                'logistik pusat' => 'logistik',
                'sales area manager' => 'sam',
                default => $roleName ?: $default,
            };
        }

        return $request->route('role', $request->input('role', session('mock_role', $default)));
    }

    /**
     * Tentukan ID distributor aktif:
     * 1. Jika akun distributor login memiliki id_distributor, gunakan id tersebut.
     * 2. Jika tidak, gunakan id default 1.
     */
    private function resolveDistributorId(): int
    {
        if (Auth::check() && Auth::user()->id_distributor) {
            return (int) Auth::user()->id_distributor;
        }

        return (int) session('active_distributor_id', 1);
    }

    /**
     * Dashboard Monitoring Pengiriman (Logistik, Distributor, SAM)
     * Sesuai Dokumen A3 Subbab 3.4.2
     */
    public function index(Request $request): View
    {
        $currentRole = $this->resolveRole($request, 'distributor');
        session(['mock_role' => $currentRole]);
        $distributorId = $this->resolveDistributorId();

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
            if ($filterDistributor && $filterDistributor !== 'semua') {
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

        if ($filterStatus && $filterStatus !== 'semua') {
            $query->where('status', $filterStatus);
        }

        $shipments = $query->orderBy('id_pengiriman', 'desc')->get();

        // Hitung Ringkasan Statistik sesuai lingkup peran
        $allShipmentsQuery = Pengiriman::with(['po.forecast.distributor.wilayah', 'detailPengirimanRecords.detailPo.produk']);
        if ($currentRole === 'distributor') {
            $allShipmentsQuery->whereHas('po.forecast', function ($q) use ($distributorId) {
                $q->where('id_distributor', $distributorId);
            });
        } elseif ($currentRole === 'sam') {
            $allShipmentsQuery->whereHas('po.forecast.distributor', function ($q) {
                $q->where('id_wilayah', 1);
            });
        }
        $allShipments = $allShipmentsQuery->get();

        $totalAktif = $allShipments->where('status', '!=', 'Selesai')->count();
        $dalamPerjalanan = $allShipments->where('status', 'Dalam Perjalanan')->count();
        $menungguMuat = $allShipments->where('status', 'Menunggu Muat')->count();
        $totalTerlambat = $allShipments->where('status', 'Terlambat')->count();

        // Volume pengiriman dalam karton
        $totalVolumeKarton = 0;
        $volumeDalamPerjalanan = 0;
        foreach ($allShipments as $s) {
            $vol = 0;
            foreach ($s->detailPengirimanRecords as $dp) {
                $kartonPerKontainer = $dp->detailPo?->produk?->karton_per_kontainer ?? 500;
                $vol += $dp->jumlah_dikirim * $kartonPerKontainer;
            }
            if ($vol === 0) {
                $vol = 1500; // estimasi default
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

        // Kontainer yang berisiko / terlambat untuk alert section
        $delayedContainers = $allShipments->filter(function ($s) {
            return $s->status === 'Terlambat' || Carbon::parse($s->eta_terkini)->gt(Carbon::parse($s->eta_awal));
        });

        $purchaseOrders = PurchaseOrder::query()->where('status', 'Disetujui')
            ->with(['forecast.distributor'])->orderByDesc('id_po')->get();

        return view('pages.monitoring.index', [
            'currentRole' => $currentRole,
            'activeDistributor' => $activeDistributor,
            'shipments' => $shipments,
            'purchaseOrders' => $purchaseOrders,
            'distributorList' => $distributorList,
            'filterDistributor' => $filterDistributor,
            'filterStatus' => $filterStatus,
            'filterPeriode' => $filterPeriode,
            'stats' => [
                'total_aktif' => $totalAktif,
                'dalam_perjalanan' => $dalamPerjalanan,
                'menunggu_muat' => $menungguMuat,
                'total_terlambat' => $totalTerlambat,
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
        ]);

        $shipment = DB::transaction(function () use ($values) {
            $po = PurchaseOrder::query()->whereKey($values['id_po'])->lockForUpdate()
                ->with(['forecast', 'detailPoRecordsAsPo'])->firstOrFail();
            if ($po->status !== 'Disetujui') {
                throw ValidationException::withMessages(['id_po' => ['Pengiriman hanya dapat dibuat untuk PO yang sudah disetujui Logistik.']]);
            }
            if (Carbon::parse($values['eta_awal'])->format('Y-m') !== $po->forecast->periode->format('Y-m')) {
                throw ValidationException::withMessages(['eta_awal' => ['ETA awal harus berada pada bulan target forecast '.$po->forecast->periode->translatedFormat('F Y').'.']]);
            }

            $barisTerkirim = [];
            foreach ($po->detailPoRecordsAsPo as $detailPo) {
                $sudahDikirim = (int) DetailPengiriman::query()
                    ->where('id_detail_po', $detailPo->id_detail_po)
                    ->sum('jumlah_dikirim');
                $sisa = (int) $detailPo->jumlah_karton - $sudahDikirim;
                if ($sisa > 0) {
                    $barisTerkirim[] = ['detail' => $detailPo, 'jumlah' => $sisa];
                }
            }
            if ($barisTerkirim === []) {
                throw ValidationException::withMessages(['id_po' => ['Seluruh kuantitas PO ini sudah tercatat pada pengiriman.']]);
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
        $currentRole = $this->resolveRole($request, 'distributor');

        $shipment = Pengiriman::with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])->find($id);

        if (! $shipment) {
            abort(404, 'Data pengiriman tidak ditemukan.');
        }

        return view('pages.monitoring.detail', [
            'currentRole' => $currentRole,
            'shipment' => $shipment,
        ]);
    }

    /**
     * Form Pembaruan Status Pengiriman (Khusus Tim Logistik Pusat & Konfirmasi Distributor)
     * Sesuai Dokumen A3 Layar 4 & 5
     */
    public function updateStatus(Request $request, $id): View
    {
        $currentRole = $this->resolveRole($request, 'logistik');

        $shipment = Pengiriman::with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])->find($id);

        if (! $shipment) {
            abort(404, 'Data pengiriman tidak ditemukan.');
        }

        // 7 Standar Tahap Milestone Pengiriman Sesuai Dokumen A3
        $milestoneStages = [
            1 => 'Booking Dikonfirmasi',
            2 => 'Muat di Pelabuhan Asal',
            3 => 'Dalam Perjalanan',
            4 => 'Tiba di Pelabuhan Tujuan',
            5 => 'Barang Diantar Jalur Darat',
            6 => 'Barang Sudah Sampai',
            7 => 'Selesai',
        ];

        return view('pages.monitoring.update', [
            'currentRole' => $currentRole,
            'shipment' => $shipment,
            'milestoneStages' => $milestoneStages,
        ]);
    }

    /**
     * Simpan Pembaruan Status Milestone (Khusus Logistik Pusat untuk Tahap 1 s.d. 6)
     * Tahap 7 (Selesai) dilakukan secara eksklusif oleh Distributor melalui Konfirmasi Penerimaan.
     */
    public function storeMilestone(Request $request, $id): RedirectResponse
    {
        $currentRole = $this->resolveRole($request, 'logistik');

        $request->validate([
            'nama_tahap' => 'required|string',
            'tanggal_pembaruan' => 'required|date',
            'waktu_pembaruan' => 'nullable|string',
            'keterangan' => 'nullable|string',
        ]);

        $shipment = Pengiriman::findOrFail($id);

        $namaTahapInput = $request->input('nama_tahap');

        // Logistik Pusat tidak dapat mengubah status ke "Selesai"
        if ($namaTahapInput === 'Selesai') {
            return back()->with('error', 'Pembaruan status Selesai hanya dapat dilakukan oleh Distributor melalui Formulir Konfirmasi Penerimaan Barang.');
        }

        $milestoneStages = [
            1 => 'Booking Dikonfirmasi',
            2 => 'Muat di Pelabuhan Asal',
            3 => 'Dalam Perjalanan',
            4 => 'Tiba di Pelabuhan Tujuan',
            5 => 'Barang Diantar Jalur Darat',
            6 => 'Barang Sudah Sampai',
            7 => 'Selesai',
        ];

        $currentMaxUrutan = (int) $shipment->milestonePengirimanRecords()->max('urutan');
        $expectedNextUrutan = $currentMaxUrutan + 1;

        if ($currentMaxUrutan >= 6) {
            return back()->with('error', 'Tahapan fisik logistik telah selesai (Barang Sudah Sampai). Menunggu konfirmasi penerimaan oleh Distributor.');
        }

        $inputUrutan = array_search($namaTahapInput, $milestoneStages);

        if ($inputUrutan === false) {
            return back()->with('error', 'Tahap milestone yang dipilih tidak valid.');
        }

        if ($inputUrutan <= $currentMaxUrutan) {
            return back()->with('error', 'Tidak dapat memperbarui ke milestone yang sudah selesai atau sama dengan status saat ini.');
        }

        if ($inputUrutan !== $expectedNextUrutan) {
            return back()->with('error', "Tahapan harus diperbarui secara berurutan. Tahap berikutnya adalah '{$milestoneStages[$expectedNextUrutan]}'.");
        }

        DB::transaction(function () use ($shipment, $request, $expectedNextUrutan, $namaTahapInput) {
            $datetime = Carbon::parse($request->input('tanggal_pembaruan').' '.($request->input('waktu_pembaruan') ?? '12:00:00'));

            MilestonePengiriman::create([
                'id_pengiriman' => $shipment->id_pengiriman,
                'urutan' => $expectedNextUrutan,
                'nama_tahap' => $namaTahapInput,
                'tanggal_pembaruan' => $datetime,
                'keterangan' => $request->input('keterangan'),
            ]);

            // Sinkronisasi status pengiriman
            if ($namaTahapInput === 'Barang Sudah Sampai') {
                $shipment->update(['status' => 'Sampai di Gudang']);
            } elseif (in_array($namaTahapInput, ['Dalam Perjalanan', 'Tiba di Pelabuhan Tujuan', 'Barang Diantar Jalur Darat'])) {
                $shipment->update(['status' => 'Dalam Perjalanan']);
            }
        });

        return redirect()->route('monitoring.detail', $shipment->id_pengiriman)
            ->with('success', "Status pengiriman berhasil diperbarui ke tahap: {$namaTahapInput}.");
    }

    /**
     * Form Konfirmasi Penerimaan Barang (Khusus Distributor)
     * Sesuai Dokumen A3 Layar 6
     */
    public function konfirmasi(Request $request, $id): View
    {
        $currentRole = $this->resolveRole($request, 'distributor');

        $shipment = Pengiriman::with([
            'po.forecast.distributor.wilayah',
            'milestonePengirimanRecords' => fn ($q) => $q->orderBy('urutan'),
            'detailPengirimanRecords.detailPo.produk',
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])->find($id);

        if (! $shipment) {
            abort(404, 'Data pengiriman tidak ditemukan.');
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
        $currentRole = $this->resolveRole($request, 'distributor');

        $request->validate([
            'tanggal_pembaruan' => 'required|date',
            'kondisi' => 'required|string|max:60',
            'keterangan' => 'nullable|string|max:500',
        ]);

        $shipment = Pengiriman::with(['detailPengirimanRecords', 'milestonePengirimanRecords'])->findOrFail($id);

        if ($shipment->status === 'Selesai' || $shipment->penerimaanBarangRecord) {
            return redirect()->route('monitoring.detail', $shipment->id_pengiriman)
                ->with('info', 'Pengiriman ini sudah diselesaikan sebelumnya.');
        }

        DB::transaction(function () use ($shipment, $request) {
            $datetime = Carbon::parse($request->input('tanggal_pembaruan').' '.now()->format('H:i:s'));
            $kondisi = $request->input('kondisi', 'Diterima Baik');
            $catatan = $request->input('keterangan') ?: "Barang telah diterima di gudang distributor dengan kondisi: {$kondisi}.";

            // 1. Simpan atau update record penerimaan_barang
            $penerimaan = PenerimaanBarang::updateOrCreate(
                ['id_pengiriman' => $shipment->id_pengiriman],
                ['tanggal_terima' => $datetime]
            );

            // 2. Simpan detail_penerimaan untuk setiap muatan jika belum ada
            foreach ($shipment->detailPengirimanRecords as $dp) {
                DetailPenerimaan::updateOrCreate(
                    [
                        'id_penerimaan' => $penerimaan->id_penerimaan,
                        'id_detail_pengiriman' => $dp->id_detail_pengiriman,
                    ],
                    [
                        'jumlah_diterima' => $dp->jumlah_dikirim,
                        'jumlah_baik' => in_array($kondisi, ['Rusak Sebagian', 'Ditolak']) ? max(0, $dp->jumlah_dikirim - 1) : $dp->jumlah_dikirim,
                        'kondisi' => $kondisi,
                    ]
                );
            }

            // 3. Catat Milestone 7: Selesai
            MilestonePengiriman::create([
                'id_pengiriman' => $shipment->id_pengiriman,
                'urutan' => 7,
                'nama_tahap' => 'Selesai',
                'tanggal_pembaruan' => $datetime,
                'keterangan' => $catatan,
            ]);

            // 4. Ubah status pengiriman menjadi 'Selesai'
            $shipment->update(['status' => 'Selesai']);
        });

        return redirect()->route('monitoring.detail', $shipment->id_pengiriman)
            ->with('success', 'Konfirmasi penerimaan barang berhasil disimpan. Status pengiriman telah selesai.');
    }
}
