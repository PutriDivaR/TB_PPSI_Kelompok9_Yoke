<?php

namespace App\Http\Controllers\Monitoring;

use App\Http\Controllers\Controller;
use App\Models\DetailPengiriman;
use App\Models\Distributor;
use App\Models\MilestonePengiriman;
use App\Models\Pengiriman;
use App\Models\PurchaseOrder;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
        // Jika Distributor, default hanya melihat pengiriman miliknya
        if ($currentRole === 'distributor') {
            $query->whereHas('po.forecast', function ($q) use ($distributorId) {
                $q->where('id_distributor', $distributorId);
            });
        } elseif ($filterDistributor && $filterDistributor !== 'semua') {
            $query->whereHas('po.forecast', function ($q) use ($filterDistributor) {
                $q->where('id_distributor', $filterDistributor);
            });
        }

        if ($filterStatus && $filterStatus !== 'semua') {
            $query->where('status', $filterStatus);
        }

        $shipments = $query->orderBy('id_pengiriman', 'desc')->get();

        // Hitung Ringkasan Statistik
        $allShipments = Pengiriman::with(['po.forecast.distributor', 'detailPengirimanRecords'])->get();
        if ($currentRole === 'distributor') {
            $allShipments = $allShipments->filter(fn ($s) => $s->po?->forecast?->id_distributor == 1);
        }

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

        $distributorAktifCount = $allShipments->pluck('po.forecast.id_distributor')->unique()->count();
        $distributorList = Distributor::all();

        // Kontainer yang berisiko / terlambat untuk alert section
        $delayedContainers = $allShipments->filter(function ($s) {
            return $s->status === 'Terlambat' || Carbon::parse($s->eta_terkini)->gt(Carbon::parse($s->eta_awal));
        });

        $purchaseOrders = PurchaseOrder::with(['forecast.distributor'])->orderByDesc('id_po')->get();

        return view('pages.monitoring.index', [
            'currentRole' => $currentRole,
            'shipments' => $shipments,
            'purchaseOrders' => $purchaseOrders,
            'distributorList' => $distributorList,
            'filterDistributor' => $filterDistributor,
            'filterStatus' => $filterStatus,
            'filterPeriode' => $filterPeriode,
            'stats' => [
                'total_aktif' => $totalAktif ?: 12,
                'dalam_perjalanan' => $dalamPerjalanan ?: 8,
                'menunggu_muat' => $menungguMuat ?: 4,
                'total_terlambat' => $totalTerlambat ?: 3,
                'total_volume' => $totalVolumeKarton ?: 9500,
                'volume_perjalanan' => $volumeDalamPerjalanan ?: 1240,
                'distributor_aktif' => $distributorAktifCount ?: 4,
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
        $request->validate([
            'id_po' => 'required|exists:purchase_order,id_po',
            'nomor_kontainer' => 'required|string|max:60|unique:pengiriman,nomor_kontainer',
            'nama_vessel' => 'nullable|string|max:150',
            'eta_awal' => 'required|date',
            'eta_terkini' => 'nullable|date',
            'status' => 'required|string|max:40',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $shipment = DB::transaction(function () use ($request) {
            $etaTerkini = $request->input('eta_terkini') ?: $request->input('eta_awal');

            $shipment = Pengiriman::create([
                'id_po' => $request->input('id_po'),
                'nomor_kontainer' => trim($request->input('nomor_kontainer')),
                'nama_vessel' => $request->input('nama_vessel'),
                'eta_awal' => $request->input('eta_awal'),
                'eta_terkini' => $etaTerkini,
                'status' => $request->input('status', 'Menunggu Muat'),
            ]);

            // Milestone awal: Booking Dikonfirmasi
            MilestonePengiriman::create([
                'id_pengiriman' => $shipment->id_pengiriman,
                'urutan' => 1,
                'nama_tahap' => 'Booking Dikonfirmasi',
                'tanggal_pembaruan' => now(),
                'keterangan' => $request->input('keterangan') ?: 'Jadwal dan nomor kontainer telah didaftarkan oleh Logistik Pusat.',
            ]);

            // Sinkronisasi muatan dari Detail PO jika tersedia
            $po = PurchaseOrder::with('detailPoRecordsAsPo')->find($request->input('id_po'));
            if ($po && $po->detailPoRecordsAsPo->isNotEmpty()) {
                foreach ($po->detailPoRecordsAsPo as $detailPo) {
                    DetailPengiriman::create([
                        'id_pengiriman' => $shipment->id_pengiriman,
                        'id_detail_po' => $detailPo->id_detail_po,
                        'jumlah_dikirim' => $detailPo->jumlah_kontainer > 0 ? $detailPo->jumlah_kontainer : 1,
                    ]);
                }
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
            'penerimaanBarangRecord',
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
     * Simpan Pembaruan Status Milestone
     */
    public function storeMilestone(Request $request, $id): RedirectResponse
    {
        $request->validate([
            'nama_tahap' => 'required|string',
            'tanggal_pembaruan' => 'required|date',
            'waktu_pembaruan' => 'nullable|string',
            'keterangan' => 'nullable|string',
        ]);

        $shipment = Pengiriman::findOrFail($id);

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

        if ($currentMaxUrutan >= 7) {
            return back()->with('error', 'Seluruh tahapan pengiriman sudah selesai tercatat.');
        }

        $namaTahapInput = $request->input('nama_tahap');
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
            if ($namaTahapInput === 'Selesai') {
                $shipment->update(['status' => 'Selesai']);
            } elseif ($namaTahapInput === 'Barang Sudah Sampai') {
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
            'penerimaanBarangRecord',
        ])->find($id);

        if (! $shipment) {
            abort(404, 'Data pengiriman tidak ditemukan.');
        }

        return view('pages.monitoring.konfirmasi', [
            'currentRole' => $currentRole,
            'shipment' => $shipment,
        ]);
    }
}
