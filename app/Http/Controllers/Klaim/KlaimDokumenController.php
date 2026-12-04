<?php

namespace App\Http\Controllers\Klaim;

use App\Http\Controllers\Controller;
use App\Models\DetailKlaim;
use App\Models\FotoBukti;
use App\Models\Klaim;
use App\Models\Pengguna;
use App\Services\KlaimService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Berkas modul klaim yang tersimpan di disk privat: foto bukti, tanda tangan, dan tiga dokumen klaim
 * (Stock Take Form, Good Return Advance, Stock Disposal Write-off).
 * Distributor hanya dapat membuka berkas klaim miliknya sendiri.
 */
class KlaimDokumenController extends Controller implements HasMiddleware
{
    private const RELASI_DOKUMEN = [
        'penerimaan.pengiriman.po.forecast.distributor.wilayah',
        'detailKlaimRecords.detailPenerimaan.detailPengiriman.detailPo.produk',
        'detailKlaimRecords.fotoBuktiRecords',
        'beritaAcaraKerusakanRecord.pengesah',
    ];

    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless(app()->environment(['local', 'testing']), 403, 'Modul Klaim belum memakai autentikasi produksi.');

            return $next($request);
        }];
    }

    public function foto(Request $request, FotoBukti $foto): BinaryFileResponse
    {
        $this->pastikanBolehMembuka($request, $foto->detailKlaim->klaim);

        return $this->berkas($foto->path_berkas);
    }

    public function tandaTangan(Request $request, Klaim $klaim): BinaryFileResponse
    {
        $this->pastikanBolehMembuka($request, $klaim);
        $bak = $klaim->beritaAcaraKerusakanRecord;
        abort_unless($bak, 404);
        $path = $request->query('pihak') === 'distributor' ? $bak->tanda_tangan_distributor : $bak->tanda_tangan_digital;
        abort_unless($path, 404);

        return $this->berkas($path);
    }

    /** Stock Take Form siap cetak; tombol Unduh membuka dialog cetak browser untuk disimpan sebagai PDF. */
    public function bak(Request $request, Klaim $klaim): View
    {
        return view('pages.klaim.bak', $this->dataDokumen($request, $klaim) + [
            'hasilSortir' => KlaimService::hasilSortir($klaim),
        ]);
    }

    public function goodReturn(Request $request, Klaim $klaim): View
    {
        return view('pages.klaim.good-return', $this->dataDokumen($request, $klaim));
    }

    public function writeOff(Request $request, Klaim $klaim): View
    {
        $data = $this->dataDokumen($request, $klaim);

        return view('pages.klaim.write-off', $data + [
            'nilaiTotal' => KlaimService::nilaiWriteOff($klaim),
            'fotoPemusnahan' => $klaim->detailKlaimRecords->flatMap->fotoBuktiRecords
                ->where('sumber', KlaimService::SUMBER_PEMUSNAHAN)->map(fn (FotoBukti $foto) => route('klaim.foto', $foto))->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function dataDokumen(Request $request, Klaim $klaim): array
    {
        $this->pastikanBolehMembuka($request, $klaim);
        $klaim->load(self::RELASI_DOKUMEN);
        $bak = $klaim->beritaAcaraKerusakanRecord;
        abort_unless($bak, 404);

        return [
            'klaim' => $klaim,
            'kodeKlaim' => KlaimService::kodeKlaim($klaim),
            'bak' => $bak,
            'distributor' => $klaim->penerimaan->pengiriman->po->forecast->distributor,
            'baris' => $klaim->detailKlaimRecords->map(fn (DetailKlaim $detail) => [
                'kode' => $detail->detailPenerimaan->detailPengiriman->detailPo->produk->kode_sku,
                'produk' => $detail->detailPenerimaan->detailPengiriman->detailPo->produk->nama_produk,
                'harga' => (float) $detail->detailPenerimaan->detailPengiriman->detailPo->produk->harga,
                'jenis' => $detail->jenis_kerusakan,
                'diajukan' => $detail->jumlah,
                'terverifikasi' => (int) $detail->jumlah_terverifikasi,
                'catatan' => $detail->catatan_verifikasi,
                'penanggung' => $detail->penanggung_jawab,
            ]),
            'adaTandaTangan' => Storage::disk('local')->exists($bak->tanda_tangan_digital),
            'adaTandaTanganDistributor' => $bak->tanda_tangan_distributor && Storage::disk('local')->exists($bak->tanda_tangan_distributor),
            'cetak' => $request->boolean('cetak'),
        ];
    }

    private function pastikanBolehMembuka(Request $request, Klaim $klaim): void
    {
        $pengguna = $request->user();
        if ($pengguna instanceof Pengguna && $pengguna->id_distributor) {
            abort_unless(Klaim::query()->whereKey($klaim->id_klaim)->milikDistributor((int) $pengguna->id_distributor)->exists(), 404);
        }
    }

    private function berkas(string $path): BinaryFileResponse
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }
}
