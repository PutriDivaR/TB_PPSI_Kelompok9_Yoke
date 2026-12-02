<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ShipmentResource;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengiriman;
use App\Models\LogAktivitas;
use App\Models\MilestonePengiriman;
use App\Models\Pengguna;
use App\Models\Pengiriman;
use App\Models\PurchaseOrder;
use App\Models\SellIn;
use App\Services\EpoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'string', 'max:40'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();
        $role = mb_strtolower(trim($user->peran?->nama_peran ?? ''));
        if ($role === 'distributor') {
            abort_unless($user->id_distributor, 403, 'Akun distributor belum terhubung ke perusahaan.');
        }
        $shipments = Pengiriman::query()->with([
            'po.forecast.distributor',
            'detailPengirimanRecords.detailPo.produk',
            'milestonePengirimanRecords' => fn ($query) => $query->orderBy('urutan'),
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])->when($role === 'distributor', fn ($query) => $query->whereHas(
            'po.forecast', fn ($forecast) => $forecast->where('id_distributor', $user->id_distributor)
        ))->when($role === 'sam', fn ($query) => $query->whereHas(
            'po.forecast.distributor', fn ($distributor) => $distributor->where('id_wilayah', 1)
        ))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('id_pengiriman')->paginate(max(1, min($request->integer('per_page', 20), 100)));

        return ShipmentResource::collection($shipments)->response();
    }

    public function show(Request $request, Pengiriman $shipment): JsonResponse
    {
        $this->authorizeShipment($request, $shipment);

        return (new ShipmentResource($shipment->load([
            'po.forecast.distributor',
            'detailPengirimanRecords.detailPo.produk',
            'milestonePengirimanRecords' => fn ($query) => $query->orderBy('urutan'),
            'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan',
        ])))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $values = $request->validate([
            'id_po' => ['required', 'integer', 'exists:purchase_order,id_po'],
            'nomor_kontainer' => ['required', 'string', 'max:60'],
            'nama_vessel' => ['nullable', 'string', 'max:150'],
            'eta_awal' => ['required', 'date_format:Y-m-d'],
            'eta_terkini' => ['required', 'date_format:Y-m-d', 'after_or_equal:eta_awal'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_detail_po' => ['required', 'integer', 'distinct', 'exists:detail_po,id_detail_po'],
            'items.*.jumlah_dikirim' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $user = $request->user();

        $shipment = DB::transaction(function () use ($values, $user) {
            $order = PurchaseOrder::query()->whereKey($values['id_po'])->lockForUpdate()
                ->with(['forecast', 'detailPoRecordsAsPo'])->firstOrFail();
            if ($order->status !== 'Disetujui') {
                throw ValidationException::withMessages(['id_po' => ['Pengiriman hanya dapat dibuat untuk PO yang sudah disetujui.']]);
            }
            if (CarbonImmutable::parse($values['eta_awal'])->format('Y-m') !== $order->forecast->periode->format('Y-m')) {
                throw ValidationException::withMessages(['eta_awal' => ['ETA awal harus berada pada bulan target forecast '.$order->forecast->periode->translatedFormat('F Y').'.']]);
            }
            if ($user->peran->nama_peran === 'Distributor' && (int) $order->forecast->id_distributor !== (int) $user->id_distributor) {
                abort(403, 'PO bukan milik perusahaan Anda.');
            }
            $orderItems = $order->detailPoRecordsAsPo->keyBy('id_detail_po');
            foreach ($values['items'] as $item) {
                $orderItem = $orderItems->get($item['id_detail_po']);
                abort_unless($orderItem, 422, 'Rincian pengiriman harus berasal dari PO yang dipilih.');
                $alreadyShipped = DetailPengiriman::query()->where('id_detail_po', $orderItem->id_detail_po)->sum('jumlah_dikirim');
                if ($alreadyShipped + $item['jumlah_dikirim'] > $orderItem->jumlah_karton) {
                    throw ValidationException::withMessages(['items' => ['Jumlah terkirim melebihi jumlah pada PO.']]);
                }
            }

            $shipment = Pengiriman::query()->create([
                'id_po' => $order->id_po,
                'nomor_kontainer' => $values['nomor_kontainer'],
                'nama_vessel' => $values['nama_vessel'] ?? null,
                'eta_awal' => $values['eta_awal'],
                'eta_terkini' => $values['eta_terkini'],
                'status' => 'Dalam Pengiriman',
            ]);
            MilestonePengiriman::query()->create([
                'id_pengiriman' => $shipment->id_pengiriman,
                'urutan' => 1,
                'nama_tahap' => 'Booking Dikonfirmasi',
                'tanggal_pembaruan' => now(),
                'keterangan' => 'Jadwal dan nomor kontainer telah didaftarkan oleh Logistik Pusat.',
            ]);
            foreach ($values['items'] as $item) {
                DetailPengiriman::query()->create([
                    'id_pengiriman' => $shipment->id_pengiriman,
                    'id_detail_po' => $item['id_detail_po'],
                    'jumlah_dikirim' => $item['jumlah_dikirim'],
                ]);
            }
            $this->recordActivity($user, 'Monitoring', 'Catat pengiriman');

            return $shipment;
        });

        return (new ShipmentResource($shipment->load([
            'po.forecast.distributor',
            'detailPengirimanRecords.detailPo.produk',
            'milestonePengirimanRecords',
        ])))->response()->setStatusCode(201);
    }

    public function update(Request $request, Pengiriman $shipment): JsonResponse
    {
        $values = $request->validate([
            'nama_vessel' => ['sometimes', 'nullable', 'string', 'max:150'],
            'eta_terkini' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', 'string', 'max:40'],
        ]);
        $shipment->fill($values)->save();
        $this->recordActivity($request->user(), 'Monitoring', 'Perbarui pengiriman');

        return (new ShipmentResource($shipment->refresh()->load(['po.forecast.distributor', 'detailPengirimanRecords.detailPo.produk', 'milestonePengirimanRecords'])))->response();
    }

    public function storeMilestone(Request $request, Pengiriman $shipment): JsonResponse
    {
        $values = $request->validate([
            'nama_tahap' => ['required', 'in:Booking Dikonfirmasi,Muat di Pelabuhan Asal,Dalam Perjalanan,Tiba di Pelabuhan Tujuan,Barang Diantar Jalur Darat,Barang Sudah Sampai'],
            'tanggal_pembaruan' => ['required', 'date_format:Y-m-d H:i:s'],
            'keterangan' => ['nullable', 'string'],
            'nomor_invoice' => ['required_if:nama_tahap,Muat di Pelabuhan Asal', 'nullable', 'string', 'max:60'],
            'nomor_do' => ['required_if:nama_tahap,Muat di Pelabuhan Asal', 'nullable', 'string', 'max:60'],
        ]);
        $milestone = DB::transaction(function () use ($shipment, $values) {
            $lockedShipment = Pengiriman::query()->whereKey($shipment->id_pengiriman)->lockForUpdate()->firstOrFail();
            $stages = [
                'Booking Dikonfirmasi', 'Muat di Pelabuhan Asal', 'Dalam Perjalanan',
                'Tiba di Pelabuhan Tujuan', 'Barang Diantar Jalur Darat', 'Barang Sudah Sampai',
            ];
            $sequence = (int) $lockedShipment->milestonePengirimanRecords()->max('urutan') + 1;
            if (($stages[$sequence - 1] ?? null) !== $values['nama_tahap']) {
                throw ValidationException::withMessages(['nama_tahap' => ['Tahapan pengiriman harus dicatat secara berurutan.']]);
            }

            $milestone = $lockedShipment->milestonePengirimanRecords()->create([
                'urutan' => $sequence,
                'nama_tahap' => $values['nama_tahap'],
                'tanggal_pembaruan' => $values['tanggal_pembaruan'],
                'keterangan' => $values['keterangan'] ?? null,
            ]);

            if ($values['nama_tahap'] === 'Muat di Pelabuhan Asal') {
                foreach ($lockedShipment->detailPengirimanRecords as $line) {
                    SellIn::query()->updateOrCreate(
                        ['id_detail_pengiriman' => $line->id_detail_pengiriman],
                        [
                            'nomor_invoice' => $values['nomor_invoice'],
                            'nomor_do' => $values['nomor_do'],
                            'jumlah' => $line->jumlah_dikirim,
                            'tanggal' => substr($values['tanggal_pembaruan'], 0, 10),
                        ],
                    );
                }
            }

            if ($values['nama_tahap'] === 'Muat di Pelabuhan Asal'
                || in_array($values['nama_tahap'], ['Dalam Perjalanan', 'Tiba di Pelabuhan Tujuan', 'Barang Diantar Jalur Darat'], true)) {
                $lockedShipment->update(['status' => 'Dalam Perjalanan']);
            } elseif ($values['nama_tahap'] === 'Barang Sudah Sampai') {
                $lockedShipment->update(['status' => 'Sampai di Gudang']);
            }

            return $milestone;
        });
        $this->recordActivity($request->user(), 'Monitoring', 'Tambah milestone pengiriman');

        return response()->json(['data' => $milestone], 201);
    }

    public function storeReceipt(Request $request, Pengiriman $shipment): JsonResponse
    {
        $this->authorizeShipment($request, $shipment);
        $values = $request->validate([
            'tanggal_terima' => ['required', 'date_format:Y-m-d H:i:s'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_detail_pengiriman' => ['required', 'integer', 'distinct', 'exists:detail_pengiriman,id_detail_pengiriman'],
            'items.*.jumlah_diterima' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'items.*.jumlah_baik' => ['required', 'integer', 'min:0', 'lte:items.*.jumlah_diterima'],
        ]);

        [$receipt, $wasCreated] = DB::transaction(function () use ($shipment, $values, $request) {
            $locked = Pengiriman::query()->whereKey($shipment->id_pengiriman)->lockForUpdate()
                ->with('detailPengirimanRecords')->firstOrFail();
            if ($locked->status === 'Selesai') {
                throw ValidationException::withMessages(['shipment' => ['Penerimaan untuk pengiriman yang sudah selesai tidak dapat diubah.']]);
            }
            if (! in_array($locked->status, ['Sampai di Gudang', 'Diterima Sebagian', 'Selesai'], true)
                && ! $locked->milestonePengirimanRecords()->where('urutan', '>=', 6)->exists()) {
                throw ValidationException::withMessages(['shipment' => ['Penerimaan hanya dapat dicatat setelah barang tercatat sampai di gudang.']]);
            }
            $lines = $locked->detailPengirimanRecords->keyBy('id_detail_pengiriman');
            $receivedIds = collect($values['items'])->pluck('id_detail_pengiriman')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $shipmentLineIds = $lines->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($receivedIds !== $shipmentLineIds) {
                throw ValidationException::withMessages(['items' => ['Semua baris dalam kedatangan harus dicatat, termasuk jumlah 0 bila barang belum diterima.']]);
            }
            foreach ($values['items'] as $item) {
                abort_unless($lines->has($item['id_detail_pengiriman']), 422, 'Barang penerimaan harus berasal dari pengiriman ini.');
                $line = $lines[$item['id_detail_pengiriman']];
                if ($item['jumlah_diterima'] > $line->jumlah_dikirim) {
                    throw ValidationException::withMessages(['items' => ['Jumlah diterima melebihi jumlah yang dikirim.']]);
                }
            }

            $receipt = $locked->penerimaanBarangRecord()->first();
            $wasCreated = $receipt === null;
            if ($wasCreated) {
                $receipt = $locked->penerimaanBarangRecord()->create([
                    'tanggal_terima' => $values['tanggal_terima'],
                ]);
            } else {
                if ($receipt->tanggal_terima->toDateString() !== substr($values['tanggal_terima'], 0, 10)) {
                    throw ValidationException::withMessages([
                        'tanggal_terima' => ['Tanggal kedatangan yang sudah tercatat tidak dapat diganti. Catat kedatangan berikutnya sebagai pengiriman baru agar periode laporan tetap akurat.'],
                    ]);
                }
                $receipt->update(['tanggal_terima' => $values['tanggal_terima']]);
            }
            foreach ($values['items'] as $item) {
                $jumlahBaik = (int) $item['jumlah_baik'];
                $jumlahDiterima = (int) $item['jumlah_diterima'];
                $condition = $jumlahBaik === $jumlahDiterima
                    ? 'Baik'
                    : ($jumlahBaik === 0 ? 'Rusak' : 'Sebagian Rusak');
                DetailPenerimaan::query()->updateOrCreate(
                    [
                        'id_penerimaan' => $receipt->id_penerimaan,
                        'id_detail_pengiriman' => $item['id_detail_pengiriman'],
                    ],
                    [
                        'jumlah_diterima' => $jumlahDiterima,
                        'jumlah_baik' => $jumlahBaik,
                        'kondisi' => $condition,
                    ],
                );
            }
            $locked->load('detailPengirimanRecords.detailPenerimaanRecords');
            $isComplete = EpoService::pengirimanSelesai($locked);
            $locked->update(['status' => $isComplete ? 'Selesai' : 'Diterima Sebagian']);
            if ($isComplete && ! $locked->milestonePengirimanRecords()->where('urutan', 7)->exists()) {
                MilestonePengiriman::query()->create([
                    'id_pengiriman' => $locked->id_pengiriman,
                    'urutan' => 7,
                    'nama_tahap' => 'Selesai',
                    'tanggal_pembaruan' => $values['tanggal_terima'],
                    'keterangan' => 'Seluruh kuantitas pengiriman telah diterima.',
                ]);
            }
            $this->recordActivity($request->user(), 'Monitoring', 'Catat penerimaan');

            return [$receipt, $wasCreated];
        });

        return response()->json(['data' => $receipt->load('detailPenerimaanRecordsAsPenerimaan')], $wasCreated ? 201 : 200);
    }

    private function authorizeShipment(Request $request, Pengiriman $shipment): void
    {
        $user = $request->user();
        if (mb_strtolower(trim($user->peran?->nama_peran ?? '')) === 'distributor') {
            abort_unless($user->id_distributor, 403, 'Akun distributor belum terhubung ke perusahaan.');
            abort_unless((int) $shipment->po()->with('forecast')->firstOrFail()->forecast->id_distributor === (int) $user->id_distributor, 403,
                'Pengiriman bukan milik perusahaan Anda.');
        } elseif (mb_strtolower(trim($user->peran?->nama_peran ?? '')) === 'sam') {
            abort_unless((int) $shipment->po?->forecast?->distributor?->id_wilayah === 1, 403, 'Pengiriman berada di luar wilayah Anda.');
        }
    }

    private function recordActivity(Pengguna $user, string $module, string $action): void
    {
        LogAktivitas::query()->create([
            'id_pengguna' => $user->id_pengguna,
            'modul' => $module,
            'aksi' => $action,
            'waktu' => now(),
        ]);
    }
}
