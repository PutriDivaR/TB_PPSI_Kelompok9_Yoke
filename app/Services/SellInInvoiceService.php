<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Pengiriman;
use App\Models\SellIn;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SellInInvoiceService
{
    public function rules(): array
    {
        return [
            'nomor_invoice' => ['required', 'string', 'max:60'],
            'nomor_do' => ['required', 'string', 'max:60'],
            'tanggal_invoice' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_detail_pengiriman' => ['required', 'integer', 'distinct'],
            'items.*.jumlah_ditagih' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    /** @return Collection<int, SellIn> */
    public function record(int $shipmentId, array $invoice, Pengguna $user): Collection
    {
        return DB::transaction(function () use ($shipmentId, $invoice, $user) {
            $shipment = Pengiriman::query()->whereKey($shipmentId)->lockForUpdate()
                ->with(['detailPengirimanRecords.sellInRecords', 'penerimaanBarangRecord.detailPenerimaanRecordsAsPenerimaan'])
                ->firstOrFail();
            $receipt = $shipment->penerimaanBarangRecord;
            if ($shipment->status !== 'Selesai' || ! $receipt) {
                throw ValidationException::withMessages(['nomor_invoice' => 'Invoice hanya bisa dicatat setelah Distributor menyelesaikan konfirmasi penerimaan.']);
            }
            if ($shipment->detailPengirimanRecords->contains(fn ($item) => $item->sellInRecords->isNotEmpty())) {
                throw ValidationException::withMessages(['nomor_invoice' => 'Pengiriman ini sudah memiliki catatan Sell-In.']);
            }
            if ($invoice['tanggal_invoice'] < $receipt->tanggal_terima->toDateString()) {
                throw ValidationException::withMessages(['tanggal_invoice' => 'Tanggal invoice tidak boleh sebelum tanggal penerimaan.']);
            }

            $received = $receipt->detailPenerimaanRecordsAsPenerimaan->keyBy('id_detail_pengiriman');
            $billed = collect($invoice['items'])->filter(fn (array $item) => (int) $item['jumlah_ditagih'] > 0);
            if ($billed->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Isi jumlah yang ditagihkan untuk minimal satu produk.']);
            }
            foreach ($invoice['items'] as $item) {
                $line = $received->get($item['id_detail_pengiriman']);
                if (! $line || (int) $item['jumlah_ditagih'] > $line->jumlah_diterima) {
                    throw ValidationException::withMessages(['items' => 'Produk harus berasal dari penerimaan ini dan jumlah ditagihkan tidak boleh melebihi jumlah diterima.']);
                }
            }

            $records = $billed->map(fn (array $item) => SellIn::query()->create([
                'id_detail_pengiriman' => $item['id_detail_pengiriman'],
                'nomor_invoice' => $invoice['nomor_invoice'],
                'nomor_do' => $invoice['nomor_do'],
                'tanggal' => $invoice['tanggal_invoice'],
                'jumlah' => $item['jumlah_ditagih'],
            ]))->values();
            LogAktivitas::query()->create([
                'id_pengguna' => $user->id_pengguna,
                'modul' => 'Monitoring',
                'aksi' => 'Catat invoice Sell-In',
                'waktu' => now(),
            ]);

            return $records;
        });
    }
}
