<?php

namespace App\Http\Resources\Api\V1;

use App\Services\KlaimService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClaimResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_klaim,
            'status' => $this->status,
            'submitted_at' => $this->tanggal_pengajuan,
            'completed_at' => $this->tanggal_penyelesaian,
            'visit_date' => $this->jadwal_kunjungan?->toDateString(),
            'return_note' => $this->catatan_pengembalian,
            'resolution_type' => $this->bentuk_penyelesaian,
            'resolution_note' => $this->catatan_penyelesaian,
            'receipt' => $this->whenLoaded('penerimaan', fn () => [
                'id' => $this->penerimaan->id_penerimaan,
                'received_at' => $this->penerimaan->tanggal_terima,
                'shipment' => $this->penerimaan->pengiriman ? [
                    'id' => $this->penerimaan->pengiriman->id_pengiriman,
                    'container_number' => $this->penerimaan->pengiriman->nomor_kontainer,
                    'purchase_order' => $this->penerimaan->pengiriman->po?->nomor_po,
                    'distributor' => $this->penerimaan->pengiriman->po?->forecast?->distributor?->nama,
                ] : null,
            ]),
            'items' => $this->whenLoaded('detailKlaimRecords', fn () => $this->detailKlaimRecords->map(fn ($item) => [
                'id' => $item->id_detail_klaim,
                'receipt_item_id' => $item->id_detail_penerimaan,
                'product' => $item->detailPenerimaan?->detailPengiriman?->detailPo?->produk?->nama_produk,
                'sku' => $item->detailPenerimaan?->detailPengiriman?->detailPo?->produk?->kode_sku,
                'damage_type' => $item->jenis_kerusakan,
                'quantity' => $item->jumlah,
                'responsible_party' => $item->penanggung_jawab,
                'verification_status' => $item->status_verifikasi,
                'verified_quantity' => $item->jumlah_terverifikasi,
                'verification_note' => $item->catatan_verifikasi,
                'photos' => $item->fotoBuktiRecords->map(fn ($photo) => [
                    'id' => $photo->id_foto,
                    'source' => $photo->sumber ?? 'Distributor',
                    'url' => route('api.v1.claims.photos.show', [$this->id_klaim, $photo->id_foto]),
                ])->values(),
            ])->values()),
            'certificate' => $this->whenLoaded('beritaAcaraKerusakanRecord', fn () => $this->beritaAcaraKerusakanRecord ? [
                'id' => $this->beritaAcaraKerusakanRecord->id_bak,
                'number' => $this->beritaAcaraKerusakanRecord->nomor_bak,
                'status' => $this->beritaAcaraKerusakanRecord->status,
                'signed_at' => $this->beritaAcaraKerusakanRecord->tanggal_pengesahan,
                'signature_url' => route('api.v1.claims.signature', [$this->id_klaim, $this->beritaAcaraKerusakanRecord->id_bak]),
                'approver' => $this->beritaAcaraKerusakanRecord->pengesah?->nama,
                'distributor_signer' => $this->beritaAcaraKerusakanRecord->nama_penandatangan_distributor,
                'distributor_signature_url' => $this->beritaAcaraKerusakanRecord->tanda_tangan_distributor
                    ? route('api.v1.claims.signature', [$this->id_klaim, $this->beritaAcaraKerusakanRecord->id_bak, 'party' => 'distributor'])
                    : null,
            ] : null),
            'write_off_value' => $this->whenLoaded('detailKlaimRecords', fn () => $this->beritaAcaraKerusakanRecord
                ? KlaimService::nilaiWriteOff($this->resource)
                : null),
        ];
    }
}
