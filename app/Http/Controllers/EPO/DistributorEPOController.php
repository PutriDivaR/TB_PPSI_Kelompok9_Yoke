<?php

namespace App\Http\Controllers\EPO;

use App\Http\Controllers\Controller;
use App\Models\DetailForecast;
use App\Models\DetailPo;
use App\Models\Distributor;
use App\Models\Forecast;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\TahunFiskal;
use App\Services\EpoService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * E-PO sisi Distributor.
 *
 * SATUAN: seluruh angka forecast, kuota, dan pesanan di modul ini adalah KARTON.
 * Kolom detail_forecast.jumlah_karton, detail_forecast.jumlah_disetujui, dan
 * detail_po.jumlah_karton menyimpan jumlah KARTON.
 * Estimasi kontainer hanya dihitung untuk tampilan: total karton / KARTON_PER_KONTAINER.
 */
class DistributorEPOController extends Controller
{
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_DIAJUKAN = 'Diajukan';

    public const STATUS_DIPROSES = 'Diproses';

    public const STATUS_DISETUJUI = 'Disetujui';

    /** Isi 1 kontainer (karton). Dipakai untuk "Estimasi Kontainer". */
    private const KARTON_PER_KONTAINER = EpoService::KARTON_PER_KONTAINER;

    /** Minimum total pesanan 1 E-PO (karton) = 1 kontainer. Ubah di sini bila aturan berubah. */
    private const MINIMUM_ORDER_KARTON = EpoService::MINIMUM_ORDER_KARTON;

    private const AWALAN_PO = 'PO-YFI';

    private const PABRIK = [
        'nama' => 'PT Yoke Food Industries Indonesia',
        'alamat' => 'Kawasan Industri Jababeka Blok F-12, Cikarang, Bekasi, Jawa Barat 17530',
        'plant' => 'Plant Cikarang #02',
        'termin' => '30 Hari Kalender - Bank Transfer',
    ];

    // ------------------------------------------------------------------
    // LAYAR 1 - Hitung Forecast (beranda distributor)
    // ------------------------------------------------------------------
    public function hitungForecast(Request $request): View
    {
        $konteks = $this->konteksDistributor($request);
        if (! $konteks) {
            return view('pages.e-po.distributor.hitung-forecast', $this->helperTampilan());
        }
        $request->validate(['periode' => ['nullable', 'date_format:Y-m']]);
        $distributor = $konteks['distributor'];
        $periode = $this->periodeTarget($request->query('periode'));
        $tahunFiskal = $this->tahunFiskalUntuk($periode);
        $bisaMengajukanPeriode = $tahunFiskal
            && $periode->betweenIncluded($this->periodeMinimumForecast(), $this->periodeMaximumForecast());

        $forecastTarget = Forecast::query()->where('id_distributor', $distributor->id_distributor)
            ->whereDate('periode', $periode->toDateString())->with('purchaseOrderRecords')->first();
        $riwayat = Forecast::query()->where('id_distributor', $distributor->id_distributor)
            ->withSum('detailForecastRecords as total_usulan', 'jumlah_karton')
            ->withSum('detailForecastRecords as total_disetujui', 'jumlah_disetujui')
            ->with('purchaseOrderRecords')->orderByDesc('periode')->limit(8)->get();
        $poSelesaiIds = EpoService::purchaseOrderSelesaiIds($distributor->id_distributor);
        $relasiRiwayatPo = [
            'forecast',
            'detailPoRecordsAsPo.produk',
            'detailPoRecordsAsPo.detailPengirimanRecords.detailPenerimaanRecords',
        ];
        $poDistributor = PurchaseOrder::query()
            ->whereHas('forecast', fn ($query) => $query->where('id_distributor', $distributor->id_distributor));
        $ringkasPo = function (PurchaseOrder $po): void {
            $po->setAttribute('total_karton', (int) $po->detailPoRecordsAsPo->sum('jumlah_karton'));
            $po->setAttribute('total_nilai', (float) $po->detailPoRecordsAsPo->sum(
                fn (DetailPo $detail) => $detail->jumlah_karton * (float) $detail->produk->harga
            ));
            $po->setAttribute('penerimaan', EpoService::ringkasanPenerimaanPo($po));
        };
        $riwayatEpo = (clone $poDistributor)->whereNotIn('id_po', $poSelesaiIds)
            ->with($relasiRiwayatPo)
            ->orderByRaw("CASE status WHEN 'Diajukan' THEN 0 WHEN 'Diproses' THEN 1 WHEN 'Disetujui' THEN 2 ELSE 3 END")
            ->orderByDesc('tanggal_pengajuan')
            ->limit(20)
            ->get()->each($ringkasPo);
        $riwayatEpoSelesai = (clone $poDistributor)->whereIn('id_po', $poSelesaiIds)
            ->with($relasiRiwayatPo)->orderByDesc('tanggal_pengajuan')->limit(20)->get()->each($ringkasPo);
        $poTerakhir = (clone $poDistributor)->where('status', self::STATUS_DISETUJUI)
            ->with('forecast')->withSum('detailPoRecordsAsPo as total_karton', 'jumlah_karton')
            ->orderByDesc('tanggal_pengajuan')->first();

        $periodePilihan = collect(range(-6, EpoService::ROLLING_PLANNING_MAX_MONTHS))
            ->map(fn (int $offset) => CarbonImmutable::now()->startOfMonth()->addMonthsNoOverflow($offset))
            ->filter(fn (CarbonImmutable $kandidat) => $this->tahunFiskalUntuk($kandidat))
            ->values();

        return view('pages.e-po.distributor.hitung-forecast', $konteks + $this->helperTampilan() + [
            'periode' => $periode,
            'forecastTarget' => $forecastTarget,
            'riwayat' => $riwayat,
            'riwayatEpo' => $riwayatEpo,
            'riwayatEpoSelesai' => $riwayatEpoSelesai,
            'tahunFiskal' => $tahunFiskal,
            'siapInputEpo' => $this->forecastSiapPo($distributor, $periode),
            'saldoKuotaTarget' => $forecastTarget?->status === self::STATUS_DISETUJUI
                ? (int) EpoService::sisaKuota($forecastTarget)->sum()
                : 0,
            'dapatRevisiForecastTarget' => $forecastTarget
                && EpoService::revisiForecastDiizinkan($periode)
                && in_array($forecastTarget->status, [self::STATUS_DIAJUKAN, self::STATUS_DISETUJUI], true)
                && $forecastTarget->purchaseOrderRecords->isEmpty(),
            'poTerakhir' => $poTerakhir,
            'periodePilihan' => $periodePilihan,
            'bisaMengajukanPeriode' => $bisaMengajukanPeriode,
            'periodeMinimumForecast' => $this->periodeMinimumForecast(),
            'periodeMaximumForecast' => $this->periodeMaximumForecast(),
        ]);
    }

    // ------------------------------------------------------------------
    // LAYAR 2 - Ajukan Forecast per periode bulan
    // ------------------------------------------------------------------
    public function ajukanForecast(Request $request): View
    {
        $konteks = $this->konteksDistributor($request);
        if (! $konteks) {
            return view('pages.e-po.distributor.hitung-forecast', $this->helperTampilan());
        }
        $request->validate(['periode' => ['nullable', 'date_format:Y-m']]);
        $distributor = $konteks['distributor'];
        $periode = $this->periodeTarget($request->query('periode'));
        $tahunFiskal = $this->tahunFiskalUntuk($periode);
        abort_unless($tahunFiskal, 422, 'Target bulan ini belum termasuk dalam tahun fiskal yang terdaftar.');
        $forecast = Forecast::query()
            ->where('id_distributor', $distributor->id_distributor)
            ->with(['detailForecastRecords', 'purchaseOrderRecords'])
            ->whereDate('periode', $periode->toDateString())
            ->first();
        $dalamJendela = EpoService::periodeForecastDiizinkan($periode);
        $dapatRevisi = $forecast
            && EpoService::revisiForecastDiizinkan($periode)
            && in_array($forecast->status, [self::STATUS_DIAJUKAN, self::STATUS_DISETUJUI], true)
            && $forecast->purchaseOrderRecords->isEmpty();
        $editable = $dalamJendela
            && (! $forecast || $forecast->status === self::STATUS_DRAFT || $dapatRevisi);
        $prediksi = EpoService::hitungPrediksiBulanan($distributor->id_distributor, $tahunFiskal, $periode);
        $tersimpan = $forecast?->detailForecastRecords->keyBy('id_produk') ?? collect();
        $usulanLama = is_array(old('usulan')) ? old('usulan') : [];
        $baris = Produk::query()->orderBy('kode_sku')->get()->map(function (Produk $produk) use (
            $prediksi,
            $tersimpan,
            $usulanLama
        ) {
            $rek = $prediksi['produk'][$produk->id_produk];

            return [
                'id' => $produk->id_produk,
                'kode' => $produk->kode_sku,
                'nama' => $produk->nama_produk,
                'kategori' => $produk->kategori,
                'harga' => (float) $produk->harga,
                'histori_bulan' => $rek['histori_bulan'],
                'prediksi' => $rek['prediksi'],
                'sumber' => $rek['sumber'],
                'usulan' => (int) ($usulanLama[$produk->id_produk]
                    ?? $tersimpan[$produk->id_produk]->jumlah_karton
                    ?? $rek['prediksi']
                    ?? 0),
            ];
        })->sortByDesc(fn (array $row) => $row['prediksi'] ?? -1)->values();

        return view('pages.e-po.distributor.ajukan-forecast', $konteks + $this->helperTampilan() + [
            'periode' => $periode,
            'tahunHistoris' => $prediksi['tahun_historis'],
            'forecast' => $forecast,
            'editable' => $editable,
            'pratinjau' => ! $forecast && ! $dalamJendela,
            'historiDihitungUlang' => $forecast && $periode->lessThan(now()->startOfMonth()),
            'baris' => $baris,
            'revisiDiajukan' => $dapatRevisi,
            'kartonPerKontainer' => self::KARTON_PER_KONTAINER,
            'bisaDibatalkan' => $forecast
                && in_array($forecast->status, [self::STATUS_DRAFT, self::STATUS_DIAJUKAN], true)
                && ($forecast->status === self::STATUS_DRAFT || EpoService::revisiForecastDiizinkan($periode))
                && $forecast->purchaseOrderRecords->isEmpty(),
        ]);
    }

    public function submitForecast(Request $request): RedirectResponse
    {
        $nilai = $request->validate([
            'periode' => ['required', 'date_format:Y-m'],
            'aksi' => ['required', 'in:draft,kirim'],
            'usulan' => ['nullable', 'array'],
            'usulan.*' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'konfirmasi' => ['nullable', 'accepted_if:aksi,kirim'],
        ], [
            'konfirmasi.accepted_if' => 'Centang konfirmasi kebenaran data cabang sebelum mengajukan forecast.',
            'usulan.*.integer' => 'Jumlah usulan harus berupa bilangan bulat (karton).',
        ]);
        $distributor = $this->distributorAktif($request);
        abort_unless($distributor?->penggunaRecord, 422, 'Distributor belum memiliki akun pengguna.');

        $periode = $this->periodeTarget($nilai['periode']);
        if ($periode->lessThan($this->periodeMinimumForecast()) || $periode->greaterThan($this->periodeMaximumForecast())) {
            throw ValidationException::withMessages(['periode' => 'Forecast hanya boleh ditujukan '.$this->tanggal($this->periodeMinimumForecast(), 'F Y').' sampai '.$this->tanggal($this->periodeMaximumForecast(), 'F Y').' dalam horizon perencanaan 2–7 bulan ke depan.']);
        }
        $tahunFiskal = $this->tahunFiskalUntuk($periode);
        if (! $tahunFiskal) {
            throw ValidationException::withMessages(['periode' => 'Periode ini belum berada dalam tahun fiskal yang terdaftar.']);
        }
        $usulan = collect($nilai['usulan'] ?? [])->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0);
        if (Produk::query()->whereIn('id_produk', $usulan->keys())->count() !== $usulan->count()) {
            throw ValidationException::withMessages(['usulan' => 'Terdapat produk yang tidak dikenal.']);
        }
        $kirim = $nilai['aksi'] === 'kirim';
        if ($kirim && $usulan->isEmpty()) {
            throw ValidationException::withMessages(['usulan' => 'Isi minimal satu SKU dengan jumlah lebih dari 0 karton.']);
        }

        DB::transaction(function () use ($distributor, $periode, $tahunFiskal, $usulan, $kirim) {
            $forecast = Forecast::query()->where('id_distributor', $distributor->id_distributor)
                ->whereDate('periode', $periode->toDateString())->lockForUpdate()->first();
            $revisiTerbuka = EpoService::revisiForecastDiizinkan($periode);
            if ($forecast && $forecast->status !== self::STATUS_DRAFT
                && (! $revisiTerbuka || ! in_array($forecast->status, [self::STATUS_DIAJUKAN, self::STATUS_DISETUJUI], true))) {
                throw ValidationException::withMessages(['periode' => 'Forecast yang sudah diajukan hanya dapat direvisi pada jendela revisi dua-plus-satu.']);
            }
            if ($forecast && $forecast->purchaseOrderRecords()->exists()) {
                throw ValidationException::withMessages(['periode' => 'Forecast tidak dapat direvisi karena sudah memiliki E-PO. Hapus draft E-PO terlebih dahulu atau ajukan perubahan kepada Logistik.']);
            }
            if ($forecast && $forecast->status !== self::STATUS_DRAFT && ! $kirim) {
                throw ValidationException::withMessages(['aksi' => 'Revisi forecast yang sudah diajukan harus dikirim kembali ke Logistik untuk ditinjau.']);
            }
            $perluPersetujuanUlang = $forecast?->status === self::STATUS_DISETUJUI;
            $forecast ??= new Forecast([
                'id_distributor' => $distributor->id_distributor,
                'periode' => $periode->toDateString(),
            ]);
            $forecast->fill([
                'id_tahun_fiskal' => $tahunFiskal->id_tahun_fiskal,
                'tanggal_pengajuan' => now(),
                'status' => ($kirim || ($forecast->exists && $forecast->status === self::STATUS_DIAJUKAN))
                    ? self::STATUS_DIAJUKAN
                    : self::STATUS_DRAFT,
                'tanggal_disetujui' => $perluPersetujuanUlang ? null : $forecast->tanggal_disetujui,
                'id_penyetuju' => $perluPersetujuanUlang ? null : $forecast->id_penyetuju])->save();

            DetailForecast::query()->where('id_forecast', $forecast->id_forecast)->delete();
            foreach ($usulan as $idProduk => $karton) {
                DetailForecast::query()->create(['id_forecast' => $forecast->id_forecast, 'id_produk' => $idProduk, 'jumlah_karton' => $karton]);
            }
            $this->catat($distributor->penggunaRecord, ($kirim ? 'Ajukan' : 'Simpan draft').' forecast '.$periode->format('Y-m'));
        });

        if ($kirim) {
            return redirect()->route('e-po.distributor.hitung-forecast', ['periode' => $periode->format('Y-m')])
                ->with('success', 'Forecast '.$this->tanggal($periode, 'F Y').' berhasil diajukan. Menunggu penetapan kuota Logistik Pusat.');
        }

        return redirect()->route('e-po.distributor.ajukan-forecast', ['periode' => $periode->format('Y-m')])->with('success', 'Draft forecast tersimpan.');
    }

    /** Hapus draft / tarik pengajuan forecast selama Logistik belum memprosesnya dan belum ada E-PO. */
    public function hapusForecast(Request $request, Forecast $forecast): RedirectResponse
    {
        $distributor = $this->distributorAktif($request);
        abort_unless($distributor && $forecast->id_distributor === $distributor->id_distributor, 403, 'Forecast bukan milik distributor aktif.');
        abort_if($forecast->periode->lessThan($this->periodeMinimumForecast()) || $forecast->periode->greaterThan($this->periodeMaximumForecast()), 422,
            'Forecast di luar horizon rolling lead time 2-3 bulan tidak dapat diubah atau dibatalkan.');
        abort_unless(in_array($forecast->status, [self::STATUS_DRAFT, self::STATUS_DIAJUKAN], true), 422,
            'Forecast yang sudah diproses atau disetujui Logistik tidak dapat dihapus.');
        abort_if($forecast->status === self::STATUS_DIAJUKAN && ! EpoService::revisiForecastDiizinkan($forecast->periode), 422,
            'Forecast terkunci di luar jendela revisi dua-plus-satu.');
        abort_if($forecast->purchaseOrderRecords()->exists(), 422, 'Forecast sudah memiliki E-PO sehingga tidak dapat dihapus.');

        DB::transaction(function () use ($forecast, $distributor) {
            $forecast->detailForecastRecords()->delete();
            $forecast->delete();
            $this->catat($distributor->penggunaRecord, 'Hapus forecast '.$forecast->periode->format('Y-m'));
        });

        return redirect()->route('e-po.distributor.hitung-forecast')->with('success', 'Forecast '.$this->tanggal($forecast->periode, 'F Y').' berhasil dihapus.');
    }

    // ------------------------------------------------------------------
    // LAYAR 5 - Input E-PO (keranjang pesanan; mode valid & over-quota dalam 1 view)
    // ------------------------------------------------------------------
    public function inputEpo(Request $request): View
    {
        $konteks = $this->konteksDistributor($request);
        if (! $konteks) {
            return view('pages.e-po.distributor.hitung-forecast', $this->helperTampilan());
        }
        $distributor = $konteks['distributor'];
        $idForecastDipilih = $request->integer('forecast');
        $forecast = $idForecastDipilih > 0
            ? Forecast::query()
                ->whereKey($idForecastDipilih)
                ->where('id_distributor', $distributor->id_distributor)
                ->where('status', self::STATUS_DISETUJUI)
                ->whereDate('periode', '>=', $this->periodeMinimumForecast()->toDateString())
                ->whereDate('periode', '<=', $this->periodeMaximumEpo()->toDateString())
                ->with(['detailForecastRecords.produk', 'purchaseOrderRecords.detailPoRecordsAsPo'])
                ->first()
            : $this->forecastUntukInputEpo($distributor);
        $katalog = collect();
        $keranjang = [];
        $draft = null;

        if ($forecast) {
            $sisa = $this->sisaKuota($forecast);
            $draft = $forecast->purchaseOrderRecords->firstWhere('status', self::STATUS_DRAFT);
            $kuotaProduk = $forecast->detailForecastRecords->keyBy('id_produk');

            $katalog = Produk::query()->whereIn('id_produk', $sisa->keys())->get()
                ->map(fn (Produk $produk) => [
                    'id' => $produk->id_produk,
                    'kode' => $produk->kode_sku,
                    'nama' => $produk->nama_produk,
                    'kategori' => $produk->kategori,
                    'harga' => (float) $produk->harga,
                    'kuota' => (int) ($kuotaProduk[$produk->id_produk]->jumlah_disetujui ?? 0),
                    'prioritas' => (int) ($kuotaProduk[$produk->id_produk]->jumlah_disetujui
                        ?? $kuotaProduk[$produk->id_produk]->jumlah_karton
                        ?? 0),
                    'sisa' => (int) ($sisa[$produk->id_produk] ?? 0),
                    'gambar' => $produk->url_gambar,
                ])->sortByDesc('prioritas')->values();

            // Isi keranjang: input terakhir (saat validasi gagal) > draft tersimpan > kosong.
            $lama = old('qty');
            $sumber = is_array($lama)
                ? collect($lama)->map(fn ($qty) => (int) $qty)
                : ($draft?->detailPoRecordsAsPo->pluck('jumlah_karton', 'id_produk') ?? collect());
            $keranjang = $sumber->filter(fn ($qty, $id) => $katalog->contains('id', (int) $id))
                ->map(fn ($qty, $id) => ['id' => (int) $id, 'qty' => (int) $qty])->values()->all();
        }
        $daftarForecastEpo = Forecast::query()
            ->where('id_distributor', $distributor->id_distributor)
            ->where('status', self::STATUS_DISETUJUI)
            ->whereDate('periode', '>=', $this->periodeMinimumForecast()->toDateString())
            ->whereDate('periode', '<=', $this->periodeMaximumEpo()->toDateString())
            ->with(['detailForecastRecords', 'purchaseOrderRecords.detailPoRecordsAsPo'])
            ->orderBy('periode')
            ->get()
            ->each(function (Forecast $item): void {
                $saldo = $this->sisaKuota($item);
                $item->setAttribute('saldo_tersedia', (int) $saldo->sum());
                $item->setAttribute('bisa_po', $this->dapatDipesan($saldo));
            })
            ->values();

        return view('pages.e-po.distributor.input-epo', $konteks + $this->helperTampilan() + [
            'forecast' => $forecast, 'draft' => $draft, 'katalog' => $katalog, 'keranjang' => $keranjang,
            'minimumOrder' => self::MINIMUM_ORDER_KARTON, 'kartonPerKontainer' => self::KARTON_PER_KONTAINER,
            'pabrik' => self::PABRIK,
            'daftarForecastEpo' => $daftarForecastEpo,
        ]);
    }

    public function submitEpo(Request $request): RedirectResponse
    {
        $nilai = $request->validate([
            'id_forecast' => ['required', 'integer', 'exists:forecast,id_forecast'],
            'aksi' => ['required', 'in:draft,kirim'],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ], ['qty.*.integer' => 'Kuantitas pesanan harus berupa bilangan bulat (karton).']);
        $distributor = $this->distributorAktif($request);
        abort_unless($distributor?->penggunaRecord, 422, 'Distributor belum memiliki akun pengguna.');
        $kirim = $nilai['aksi'] === 'kirim';

        $po = DB::transaction(function () use ($nilai, $distributor, $kirim) {
            $forecast = Forecast::query()->whereKey($nilai['id_forecast'])->where('id_distributor', $distributor->id_distributor)
                ->where('status', self::STATUS_DISETUJUI)->lockForUpdate()
                ->with(['detailForecastRecords.produk', 'purchaseOrderRecords.detailPoRecordsAsPo'])->first();
            if (! $forecast) {
                throw ValidationException::withMessages(['id_forecast' => 'Forecast tidak ditemukan atau kuotanya belum ditetapkan.']);
            }
            if ($forecast->periode->lessThan($this->periodeMinimumForecast()) || $forecast->periode->greaterThan($this->periodeMaximumEpo())) {
                throw ValidationException::withMessages(['id_forecast' => 'E-PO hanya dapat dibuat untuk forecast yang sudah masuk window pemrosesan 2-3 bulan mendatang.']);
            }

            // Auto-lock sisi server: pesanan per SKU tidak boleh melebihi sisa kuota.
            $sisa = $this->sisaKuota($forecast);
            $kodeSkuKuota = Produk::query()->whereIn('id_produk', $sisa->keys())->pluck('kode_sku', 'id_produk');
            $jumlah = [];
            $galat = [];
            foreach ($nilai['qty'] ?? [] as $idProduk => $jumlahDiminta) {
                $qty = (int) $jumlahDiminta;
                $batas = (int) ($sisa[$idProduk] ?? 0);
                if ($qty > $batas) {
                    $kodeSku = $kodeSkuKuota[$idProduk] ?? 'SKU';
                    $galat['qty.'.$idProduk] = $kodeSku.': pesanan '.number_format($qty, 0, ',', '.').' karton melebihi saldo kuota '.number_format($batas, 0, ',', '.').' karton.';
                }
                if ($qty > 0) {
                    $jumlah[$idProduk] = $qty;
                }
            }
            $produkAsing = collect($nilai['qty'] ?? [])->filter(fn ($q) => (int) $q > 0)->keys()->diff($sisa->keys());
            if ($produkAsing->isNotEmpty()) {
                $galat['qty'] = 'Terdapat produk yang tidak memiliki kuota pada forecast ini.';
            }
            if ($kirim && ! $jumlah) {
                $galat['qty'] = 'Tambahkan minimal satu produk ke daftar pesanan.';
            }
            if ($kirim && $jumlah && ! EpoService::isFullContainerOrder(array_sum($jumlah))) {
                $totalKarton = array_sum($jumlah);
                $galat['qty'] = $totalKarton < self::MINIMUM_ORDER_KARTON
                    ? 'Minimum order '.number_format(self::MINIMUM_ORDER_KARTON, 0, ',', '.').' karton (1 kontainer). Total pesanan Anda baru '.number_format($totalKarton, 0, ',', '.').' karton.'
                    : 'Total E-PO harus berupa kontainer penuh. Pesan dalam kelipatan '.number_format(self::KARTON_PER_KONTAINER, 0, ',', '.').' karton; total saat ini '.number_format($totalKarton, 0, ',', '.').' karton.';
            }
            if ($galat) {
                throw ValidationException::withMessages($galat);
            }

            $po = $forecast->purchaseOrderRecords->firstWhere('status', self::STATUS_DRAFT)
                ?? new PurchaseOrder(['id_forecast' => $forecast->id_forecast, 'nomor_po' => $this->nomorPoBaru()]);
            $po->fill(['tanggal_pengajuan' => now(), 'status' => $kirim ? self::STATUS_DIAJUKAN : self::STATUS_DRAFT])->save();
            DetailPo::query()->where('id_po', $po->id_po)->delete();
            foreach ($jumlah as $idProduk => $karton) {
                DetailPo::query()->create(['id_po' => $po->id_po, 'id_produk' => $idProduk, 'jumlah_karton' => $karton]);
            }
            $this->catat($distributor->penggunaRecord, ($kirim ? 'Kirim' : 'Simpan draft').' E-PO '.$po->nomor_po);

            return $po;
        });

        if ($kirim) {
            return redirect()->route('e-po.distributor.epo-selesai', $po)->with('success', 'E-PO '.$po->nomor_po.' terkirim ke Logistik Pusat untuk diverifikasi.');
        }

        return redirect()->route('e-po.distributor.input-epo')->with('success', 'Draft E-PO '.$po->nomor_po.' tersimpan.');
    }

    /** Hapus draft / tarik E-PO yang belum diproses Logistik. Sisa kuota otomatis kembali. */
    public function hapusEpo(Request $request, PurchaseOrder $po): RedirectResponse
    {
        $distributor = $this->distributorAktif($request);
        $po->load('forecast');
        abort_unless($distributor && $po->forecast->id_distributor === $distributor->id_distributor, 403, 'E-PO bukan milik distributor aktif.');
        abort_unless(in_array($po->status, [self::STATUS_DRAFT, self::STATUS_DIAJUKAN], true), 422,
            'E-PO yang sudah diproses atau disetujui Logistik tidak dapat dihapus.');

        DB::transaction(function () use ($po, $distributor) {
            $po->detailPoRecordsAsPo()->delete();
            $po->delete();
            $this->catat($distributor->penggunaRecord, 'Hapus E-PO '.$po->nomor_po);
        });

        return redirect()->route('e-po.distributor.input-epo')->with('success', 'E-PO '.$po->nomor_po.' dihapus. Sisa kuota dikembalikan.');
    }

    // ------------------------------------------------------------------
    // LAYAR 7 - Dokumen PO resmi (siap cetak)
    // ------------------------------------------------------------------
    public function epoSelesai(Request $request, ?PurchaseOrder $po = null): View
    {
        $roleName = mb_strtolower(trim((string) $request->user()?->peran?->nama_peran));
        $samReadOnly = in_array($roleName, ['sam', 'sales area manager'], true);
        $relasi = ['forecast.distributor.wilayah', 'forecast.distributor.penggunaRecord', 'detailPoRecordsAsPo.produk', 'penyetuju', 'pengirimanRecordsAsPo'];

        if ($samReadOnly) {
            abort_unless($po, 404);
            $po->load($relasi);
            abort_unless($po->status === self::STATUS_DISETUJUI, 404);
            $distributor = $po->forecast->distributor;
            $konteks = ['distributor' => $distributor];
        } else {
            $konteks = $this->konteksDistributor($request);
            if (! $konteks) {
                return view('pages.e-po.distributor.hitung-forecast', $this->helperTampilan());
            }
            $distributor = $konteks['distributor'];

            if ($po) {
                $po->load($relasi);
            } else {
                $po = PurchaseOrder::query()->whereHas('forecast', fn ($q) => $q->where('id_distributor', $distributor->id_distributor))
                    ->where('status', '!=', self::STATUS_DRAFT)->with($relasi)
                    ->orderByRaw("CASE status WHEN 'Disetujui' THEN 0 ELSE 1 END")->orderByDesc('tanggal_pengajuan')->first();
            }
        }

        if ($po && ! $samReadOnly) {
            abort_unless($po->forecast->id_distributor === $distributor->id_distributor, 403, 'PO bukan milik distributor aktif.');
            abort_if($po->status === self::STATUS_DRAFT, 404);
        }

        return view('pages.e-po.distributor.epo-selesai', $konteks + $this->helperTampilan() + [
            'distributor' => $distributor,
            'samReadOnly' => $samReadOnly,
            'po' => $po,
            'dok' => $po ? $this->dokumenPo($po) : null,
            'pabrik' => self::PABRIK,
            'penerimaanPo' => $po ? EpoService::ringkasanPenerimaanPo($po) : null,
        ]);
    }

    // ------------------------------------------------------------------
    // Helper privat
    // ------------------------------------------------------------------
    private function distributorAktif(Request $request): ?Distributor
    {
        $pengguna = $request->user();
        if (! $pengguna instanceof Pengguna || ! $pengguna->distributor?->status_aktif) {
            return null;
        }

        return $pengguna->distributor->loadMissing('wilayah', 'penggunaRecord');
    }

    /** @return array{distributor: Distributor}|null */
    private function konteksDistributor(Request $request): ?array
    {
        $distributor = $this->distributorAktif($request);

        return $distributor ? ['distributor' => $distributor] : null;
    }

    /** Closure pembantu untuk Blade: $badge($status, 'forecast'|'po'). Tanggal memakai $tanggalEpo dari AppServiceProvider. */
    private function helperTampilan(): array
    {
        return ['badge' => $this->badge(...)];
    }

    /** Forecast Disetujui paling awal yang masih menyediakan minimal satu kontainer penuh. */
    private function forecastSiapPo(Distributor $distributor, ?CarbonInterface $periode = null): ?Forecast
    {
        return Forecast::query()->where('id_distributor', $distributor->id_distributor)
            ->where('status', self::STATUS_DISETUJUI)
            ->whereDate('periode', '>=', $this->periodeMinimumForecast()->toDateString())
            ->whereDate('periode', '<=', $this->periodeMaximumEpo()->toDateString())
            ->when($periode, fn ($query) => $query->whereDate('periode', CarbonImmutable::instance($periode)->toDateString()))
            ->with(['detailForecastRecords.produk', 'purchaseOrderRecords.detailPoRecordsAsPo'])
            ->orderBy('periode')->get()
            ->first(fn (Forecast $forecast) => $this->dapatDipesan($this->sisaKuota($forecast)));
    }

    /** Keep a low or empty balance selectable so the distributor can see why a PO cannot be sent yet. */
    private function forecastUntukInputEpo(Distributor $distributor): ?Forecast
    {
        $forecasts = Forecast::query()->where('id_distributor', $distributor->id_distributor)
            ->where('status', self::STATUS_DISETUJUI)
            ->whereDate('periode', '>=', $this->periodeMinimumForecast()->toDateString())
            ->whereDate('periode', '<=', $this->periodeMaximumEpo()->toDateString())
            ->with(['detailForecastRecords.produk', 'purchaseOrderRecords.detailPoRecordsAsPo'])
            ->orderBy('periode')->get();

        return $forecasts->first(fn (Forecast $forecast) => $this->sisaKuota($forecast)->sum() > 0)
            ?? $forecasts->first();
    }

    private function dapatDipesan(Collection $saldo): bool
    {
        return $saldo->sum() >= self::MINIMUM_ORDER_KARTON;
    }

    /** Kuota kumulatif per SKU pada tahun fiskal terpilih; saldo bulan sebelumnya ikut tersedia. */
    private function sisaKuota(Forecast $forecast): Collection
    {
        return EpoService::sisaKuota($forecast);
    }

    private function periodeTarget(?string $input = null): CarbonImmutable
    {
        if ($input && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $input)) {
            return CarbonImmutable::createFromFormat('!Y-m', $input);
        }

        return $this->periodeMinimumForecast();
    }

    private function periodeMinimumForecast(): CarbonImmutable
    {
        return EpoService::periodeMinimumForecast();
    }

    private function periodeMaximumForecast(): CarbonImmutable
    {
        return EpoService::periodeMaximumForecast();
    }

    private function periodeMaximumEpo(): CarbonImmutable
    {
        return EpoService::periodeMaximumEpo();
    }

    private function tahunFiskalUntuk(CarbonInterface $tanggal): ?TahunFiskal
    {
        return TahunFiskal::query()->whereDate('tanggal_mulai', '<=', $tanggal->toDateString())
            ->whereDate('tanggal_selesai', '>=', $tanggal->toDateString())->orderByDesc('tanggal_mulai')->first();
    }

    /** @return array{rows: list<array<string, mixed>>, total_karton: int, total_kontainer: float, total_nilai: float, kode_verifikasi: ?string} */
    private function dokumenPo(PurchaseOrder $po): array
    {
        $rows = $po->detailPoRecordsAsPo->sortBy(fn ($d) => $d->produk->kode_sku)->values()->map(fn ($detail, $i) => [
            'no' => $i + 1, 'kode' => $detail->produk->kode_sku, 'nama' => $detail->produk->nama_produk,
            'kategori' => $detail->produk->kategori, 'karton' => (int) $detail->jumlah_karton,
            'harga' => (float) $detail->produk->harga, 'subtotal' => $detail->jumlah_karton * (float) $detail->produk->harga,
            'gambar' => $detail->produk->url_gambar,
        ]);
        $totalKarton = (int) $rows->sum('karton');

        return [
            'rows' => $rows->all(), 'total_karton' => $totalKarton,
            'total_kontainer' => $totalKarton / self::KARTON_PER_KONTAINER, 'total_nilai' => (float) $rows->sum('subtotal'),
            'kode_verifikasi' => $po->status === self::STATUS_DISETUJUI
                ? implode('-', str_split(strtoupper(substr(hash('sha256', $po->nomor_po.'|'.$po->id_po.'|'.$po->tanggal_disetujui), 0, 12)), 4))
                : null,
        ];
    }

    private function nomorPoBaru(): string
    {
        $awalan = self::AWALAN_PO.'-'.now()->year.'-';
        $terakhir = PurchaseOrder::query()->where('nomor_po', 'like', $awalan.'%')->lockForUpdate()->orderByDesc('nomor_po')->value('nomor_po');

        return $awalan.str_pad((string) ($terakhir ? ((int) Str::afterLast($terakhir, '-')) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }

    private function catat(Pengguna $pengguna, string $aksi): void
    {
        LogAktivitas::query()->create(['id_pengguna' => $pengguna->id_pengguna, 'modul' => 'E-PO',
            'aksi' => Str::limit($aksi, 60, ''), 'waktu' => now()]);
    }

    private function tanggal(?CarbonInterface $tanggal, string $format = 'd F Y'): string
    {
        return $tanggal ? $tanggal->copy()->locale('id')->translatedFormat($format) : '-';
    }

    /** @return array{label: string, class: string} */
    private function badge(string $status, string $jenis = 'forecast'): array
    {
        $po = $jenis === 'po';

        return match ($status) {
            self::STATUS_DRAFT => ['label' => 'Draft', 'class' => 'bg-slate-100 text-slate-600'],
            self::STATUS_DIAJUKAN => ['label' => $po ? 'Menunggu Verifikasi' : 'Menunggu Penetapan Kuota', 'class' => 'bg-amber-50 text-amber-700'],
            self::STATUS_DIPROSES => ['label' => 'Sedang Diproses', 'class' => 'bg-blue-50 text-blue-700'],
            self::STATUS_DISETUJUI => ['label' => $po ? 'PO Terbit' : 'Kuota Ditetapkan', 'class' => 'bg-emerald-50 text-emerald-700'],
            default => ['label' => $status, 'class' => 'bg-slate-100 text-slate-600'],
        };
    }
}
