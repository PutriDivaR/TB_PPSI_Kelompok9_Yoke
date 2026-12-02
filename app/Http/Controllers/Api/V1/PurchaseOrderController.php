<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PurchaseOrderResource;
use App\Models\DetailPo;
use App\Models\Forecast;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\PurchaseOrder;
use App\Services\EpoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'string', 'max:40'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();
        $orders = PurchaseOrder::query()->with(['forecast.distributor', 'penyetuju', 'detailPoRecordsAsPo.produk'])
            ->when($user->peran->nama_peran === 'Distributor', fn ($query) => $query->whereHas(
                'forecast', fn ($forecast) => $forecast->where('id_distributor', $user->id_distributor)
            ))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('tanggal_pengajuan')->paginate(max(1, min($request->integer('per_page', 20), 100)));

        return PurchaseOrderResource::collection($orders)->response();
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $user = $request->user();
        if ($user->peran->nama_peran === 'Distributor') {
            abort_unless((int) $purchaseOrder->forecast()->value('id_distributor') === (int) $user->id_distributor,
                403, 'PO bukan milik perusahaan Anda.');
        }

        return (new PurchaseOrderResource($purchaseOrder->load(['forecast.distributor', 'penyetuju', 'detailPoRecordsAsPo.produk'])))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $values = $request->validate([
            'id_forecast' => ['required', 'integer', 'exists:forecast,id_forecast'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_produk' => ['required', 'integer', 'distinct', 'exists:produk,id_produk'],
            'items.*.jumlah_karton' => ['required', 'integer', 'min:1', 'max:999999'],
            'submit' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();
        $kirim = (bool) ($values['submit'] ?? false);
        $items = collect($values['items'])->map(function ($item) {
            return [
                'id_produk' => (int) $item['id_produk'],
                'jumlah_karton' => (int) $item['jumlah_karton'],
            ];
        });
        if ($kirim && ! EpoService::isFullContainerOrder((int) $items->sum('jumlah_karton'))) {
            throw ValidationException::withMessages([
                'items' => ['Total E-PO harus berupa kontainer penuh dengan kelipatan '.number_format(EpoService::KARTON_PER_KONTAINER, 0, ',', '.').' karton.'],
            ]);
        }

        $order = DB::transaction(function () use ($values, $items, $user, $kirim) {
            $forecast = Forecast::query()->whereKey($values['id_forecast'])->lockForUpdate()
                ->with('detailForecastRecords')->firstOrFail();
            abort_unless((int) $forecast->id_distributor === (int) $user->id_distributor && $user->distributor?->status_aktif,
                403, 'Forecast bukan milik perusahaan Anda.');
            if ($forecast->status !== 'Disetujui') {
                throw ValidationException::withMessages(['id_forecast' => ['PO hanya dapat dibuat dari forecast yang sudah disetujui.']]);
            }
            if (! EpoService::periodeEpoDiizinkan($forecast->periode)) {
                throw ValidationException::withMessages(['id_forecast' => ['Forecast ini berada di luar window pengajuan E-PO.']]);
            }

            $sisaKuota = EpoService::sisaKuota($forecast);
            foreach ($items as $item) {
                $sisa = (int) ($sisaKuota[$item['id_produk']] ?? 0);
                abort_if($sisa < 1, 422, 'Produk PO harus memiliki kuota disetujui yang masih tersedia pada tahun fiskal ini.');
                if ($item['jumlah_karton'] > $sisa) {
                    throw ValidationException::withMessages(['items' => ['Jumlah PO tidak boleh melebihi sisa kuota kumulatif produk yang disetujui.']]);
                }
            }

            $order = $forecast->purchaseOrderRecords()->where('status', 'Draft')->first();
            if (! $order) {
                $order = PurchaseOrder::query()->create([
                    'nomor_po' => 'TMP-'.(string) Str::ulid(),
                    'id_forecast' => $forecast->id_forecast,
                    'tanggal_pengajuan' => now(),
                    'status' => 'Draft',
                ]);
                $order->update(['nomor_po' => 'PO-YFI-'.now()->format('Y').'-'.str_pad((string) $order->id_po, 6, '0', STR_PAD_LEFT)]);
            }
            $order->fill([
                'tanggal_pengajuan' => now(),
                'status' => $kirim ? 'Diajukan' : 'Draft',
            ])->save();
            DetailPo::query()->where('id_po', $order->id_po)->delete();
            foreach ($items as $item) {
                DetailPo::query()->create([
                    'id_po' => $order->id_po,
                    'id_produk' => $item['id_produk'],
                    'jumlah_karton' => $item['jumlah_karton'],
                ]);
            }

            $this->recordActivity($user, 'E-PO', $kirim ? 'Ajukan PO' : 'Simpan draft PO');

            return $order;
        });

        return (new PurchaseOrderResource($order->load(['forecast.distributor', 'penyetuju', 'detailPoRecordsAsPo.produk'])))
            ->response()->setStatusCode($order->status === 'Diajukan' ? 201 : 200);
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $user = $request->user();
        $forecast = Forecast::query()->findOrFail($purchaseOrder->id_forecast);
        DB::transaction(function () use ($purchaseOrder, $forecast, $user) {
            EpoService::lockForecastsForPeriod($forecast->periode);
            $forecast = Forecast::query()->whereKey($forecast->id_forecast)->lockForUpdate()
                ->with(['distributor', 'detailForecastRecords'])->firstOrFail();
            $order = PurchaseOrder::query()->whereKey($purchaseOrder->id_po)->lockForUpdate()
                ->with('detailPoRecordsAsPo')->firstOrFail();
            if ((int) $order->id_forecast !== (int) $forecast->id_forecast
                || $order->status !== 'Diajukan'
                || $forecast->status !== 'Disetujui') {
                throw ValidationException::withMessages(['status' => ['PO ini belum memenuhi status untuk disetujui.']]);
            }
            if (! $forecast->distributor->status_aktif || ! filled($forecast->distributor->nomor_mou)) {
                throw ValidationException::withMessages(['status' => ['Distributor harus aktif dan memiliki nomor MoU.']]);
            }
            if (! EpoService::periodeEpoDiizinkan($forecast->periode)) {
                throw ValidationException::withMessages(['status' => ['Forecast ini berada di luar window pemrosesan E-PO.']]);
            }

            $sisaKuota = EpoService::sisaKuota($forecast, $order->id_po);
            if (! EpoService::isFullContainerOrder((int) $order->detailPoRecordsAsPo->sum('jumlah_karton'))) {
                throw ValidationException::withMessages(['items' => ['Total PO harus berupa kelipatan kontainer penuh sebesar '.number_format(EpoService::KARTON_PER_KONTAINER, 0, ',', '.').' karton.']]);
            }
            foreach ($order->detailPoRecordsAsPo as $line) {
                $sisa = (int) ($sisaKuota[$line->id_produk] ?? 0);
                if ($line->jumlah_karton > $sisa) {
                    throw ValidationException::withMessages(['items' => ['Jumlah PO melebihi sisa kuota kumulatif yang disetujui.']]);
                }
            }
            $order->update([
                'status' => 'Disetujui',
                'tanggal_disetujui' => now(),
                'id_penyetuju' => $user->id_pengguna,
            ]);
            $this->recordActivity($user, 'E-PO', 'Setujui PO');
        });

        return (new PurchaseOrderResource($purchaseOrder->refresh()->load(['forecast.distributor', 'penyetuju', 'detailPoRecordsAsPo.produk'])))->response();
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
