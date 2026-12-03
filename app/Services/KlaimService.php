<?php

namespace App\Services;

use App\Models\BeritaAcaraKerusakan;
use App\Models\DetailKlaim;
use App\Models\DetailPenerimaan;
use App\Models\FotoBukti;
use App\Models\Klaim;
use App\Models\LogAktivitas;
use App\Models\PenerimaanBarang;
use App\Models\Pengguna;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aturan alur klaim barang rusak dalam perjalanan, dipakai bersama oleh halaman web dan API v1.
 *
 * Alur (wawancara lanjutan 28 Nov 2026): Distributor sortir & ajukan hasil hitung -> SAM hitung bersama di gudang
 * -> SAM dan distributor tanda tangani Stock Take Form -> pemusnahan disaksikan SAM & difoto
 * -> Logistik selesaikan sebagai potongan piutang distributor.
 * SAM dapat mengembalikan ke distributor; Logistik dapat mengembalikan ke SAM.
 * Retur kedaluwarsa dari toko tidak masuk sistem: sudah ditanggung lewat margin 1% bad stock.
 */
class KlaimService
{
    public const STATUS_MENUNGGU_SAM = 'Menunggu Verifikasi SAM';

    public const STATUS_PEMUSNAHAN = 'Menunggu Pemusnahan';

    public const STATUS_DI_LOGISTIK = 'Diteruskan ke Logistik';

    public const STATUS_SELESAI = 'Selesai';

    public const STATUS_DIKEMBALIKAN = 'Dikembalikan';

    public const VERIFIKASI_MENUNGGU = 'Menunggu Verifikasi';

    public const VERIFIKASI_SESUAI = 'Disetujui';

    public const VERIFIKASI_TIDAK_SESUAI = 'Ditolak';

    public const BAK_DISAHKAN = 'Disahkan';

    public const BAK_DIBATALKAN = 'Dibatalkan';

    /** Sumber foto_bukti untuk dokumentasi pemusnahan kaleng yang disaksikan SAM. */
    public const SUMBER_PEMUSNAHAN = 'Pemusnahan';

    /**
     * Sortir, hitung bersama, dan pengajuan klaim harus selesai dalam batas ini sejak barang diterima.
     *
     * Sementara: narasumber menyebut 7 hari kalender lalu 7 hari kerja; dipakai nilai yang lebih longgar sampai dikonfirmasi.
     */
    public const HARI_KERJA_SORTIR = 7;

    public const JENIS_KURANG = 'Kurang Jumlah';

    private const ALASAN_PERJALANAN = 'Kerusakan yang ditemukan saat sortir kedatangan terjadi selama Barang Dalam Perjalanan, dan dipastikan SAM saat penghitungan bersama.';

    /**
     * Jenis kerusakan beserta penanggung dan alasannya. Semua klaim yang masuk sistem ditanggung perusahaan.
     *
     * Sementara: daftar jenis resmi belum dikonfirmasi; narasumber hanya menyebut penyok dan kaleng bocor.
     * Karton sobek tidak dicantumkan karena isinya dikemas ulang dan tetap layak jual.
     *
     * @var array<string, array{penanggung: string, alasan: string}>
     */
    public const JENIS_KERUSAKAN = [
        'Penyok' => ['penanggung' => 'Perusahaan', 'alasan' => self::ALASAN_PERJALANAN],
        'Bocor' => ['penanggung' => 'Perusahaan', 'alasan' => self::ALASAN_PERJALANAN],
        'Basah' => ['penanggung' => 'Perusahaan', 'alasan' => self::ALASAN_PERJALANAN],
        self::JENIS_KURANG => ['penanggung' => 'Perusahaan', 'alasan' => 'Barang yang kurang terhadap invoice menjadi tanggungan perusahaan.'],
    ];

    /**
     * Bentuk penyelesaian klaim oleh Logistik Pusat: nilai klaim dipotongkan dari piutang distributor.
     *
     * @var list<string>
     */
    public const BENTUK_PENYELESAIAN = ['Potongan Piutang'];

    /** Batas akhir sortir dan pengajuan klaim untuk kedatangan yang diterima pada tanggal ini. */
    public static function batasSortir(CarbonInterface $diterima): CarbonInterface
    {
        // shortcut: hari libur nasional belum dikecualikan; tambahkan kalender libur bila tenggat hari kerja dipastikan.
        return $diterima->copy()->startOfDay()->addWeekdays(self::HARI_KERJA_SORTIR)->endOfDay();
    }

    /**
     * Hasil sortir per produk: barang rusak saat bongkar dipisah menjadi layak jual (dikemas ulang, tidak diklaim)
     * dan tidak layak jual (diklaim). Relasi detail penerimaan dan produk harus sudah dimuat.
     *
     * @return Collection<int, array{produk: string, rusak: int, tidak_layak: int, layak_jual: int, kurang: int}>
     */
    public static function hasilSortir(Klaim $klaim): Collection
    {
        return $klaim->detailKlaimRecords->groupBy('id_detail_penerimaan')->map(function (Collection $baris) {
            $penerimaan = $baris->first()->detailPenerimaan;
            $jumlah = fn (DetailKlaim $detail) => (int) ($detail->jumlah_terverifikasi ?? $detail->jumlah);
            $rusak = max(0, (int) $penerimaan->jumlah_diterima - (int) $penerimaan->jumlah_baik);
            $tidakLayak = (int) $baris->where('jenis_kerusakan', '!==', self::JENIS_KURANG)->sum($jumlah);

            return [
                'produk' => $penerimaan->detailPengiriman->detailPo->produk->nama_produk,
                'rusak' => $rusak,
                'tidak_layak' => $tidakLayak,
                'layak_jual' => max(0, $rusak - $tidakLayak),
                'kurang' => (int) $baris->where('jenis_kerusakan', self::JENIS_KURANG)->sum($jumlah),
            ];
        })->values();
    }

    /** Nilai Stock Disposal Write-off: jumlah terverifikasi x harga produk per karton. Relasi produk harus sudah dimuat. */
    public static function nilaiWriteOff(Klaim $klaim): float
    {
        return (float) $klaim->detailKlaimRecords->sum(
            fn (DetailKlaim $detail) => (int) $detail->jumlah_terverifikasi * (float) $detail->detailPenerimaan->detailPengiriman->detailPo->produk->harga
        );
    }

    /** Jumlah karton yang paling banyak bisa diklaim dari satu baris penerimaan: barang kurang + barang tidak layak jual. */
    public static function maksimumKlaim(DetailPenerimaan $baris): int
    {
        return max(0, (int) $baris->detailPengiriman->jumlah_dikirim - (int) $baris->jumlah_baik);
    }

    /**
     * Ajukan klaim baru, atau ajukan ulang klaim yang dikembalikan untuk kedatangan yang sama.
     *
     * @param  list<array{id_detail_penerimaan: int, jenis_kerusakan: string, jumlah: int, foto?: list<UploadedFile>}>  $baris
     */
    public function ajukan(int $idPenerimaan, int $idDistributor, array $baris, ?Pengguna $pelaku): Klaim
    {
        $berkasLama = [];
        $klaim = DB::transaction(function () use ($idPenerimaan, $idDistributor, $baris, $pelaku, &$berkasLama) {
            $penerimaan = PenerimaanBarang::query()->whereKey($idPenerimaan)->lockForUpdate()
                ->with(['pengiriman.po.forecast', 'detailPenerimaanRecordsAsPenerimaan.detailPengiriman.detailPo.produk'])
                ->firstOrFail();
            abort_unless((int) $penerimaan->pengiriman->po->forecast->id_distributor === $idDistributor, 403, 'Penerimaan bukan milik perusahaan Anda.');

            $klaim = Klaim::query()->where('id_penerimaan', $idPenerimaan)->lockForUpdate()->with('detailKlaimRecords.fotoBuktiRecords')->first();
            if ($klaim && $klaim->status !== self::STATUS_DIKEMBALIKAN) {
                throw ValidationException::withMessages(['id_penerimaan' => 'Kedatangan ini sudah memiliki klaim yang sedang diproses.']);
            }
            // Pengajuan ulang klaim yang dikembalikan tetap boleh walau lewat tenggat, karena sortirnya sudah dilaporkan tepat waktu.
            if (! $klaim && now()->greaterThan(self::batasSortir($penerimaan->tanggal_terima))) {
                throw ValidationException::withMessages(['id_penerimaan' => 'Batas sortir dan pengajuan klaim ('.self::HARI_KERJA_SORTIR.' hari kerja sejak barang diterima) sudah lewat.']);
            }
            $this->pastikanJumlahDalamBatas($penerimaan, $baris);
            $diajukanUlang = $klaim !== null;

            if ($klaim) {
                foreach ($klaim->detailKlaimRecords as $detail) {
                    $berkasLama = [...$berkasLama, ...$detail->fotoBuktiRecords->pluck('path_berkas')->all()];
                    $detail->fotoBuktiRecords()->delete();
                    $detail->delete();
                }
                // Catatan dihapus agar catatan yang tersisa di antrean SAM selalu berasal dari Logistik.
                $klaim->update(['status' => self::STATUS_MENUNGGU_SAM, 'tanggal_pengajuan' => now(), 'catatan_pengembalian' => null]);
            } else {
                $klaim = Klaim::query()->create([
                    'id_penerimaan' => $idPenerimaan,
                    'tanggal_pengajuan' => now(),
                    'status' => self::STATUS_MENUNGGU_SAM,
                ]);
            }

            foreach ($baris as $item) {
                $detail = DetailKlaim::query()->create([
                    'id_klaim' => $klaim->id_klaim,
                    'id_detail_penerimaan' => $item['id_detail_penerimaan'],
                    'jenis_kerusakan' => $item['jenis_kerusakan'],
                    'jumlah' => $item['jumlah'],
                    'penanggung_jawab' => self::JENIS_KERUSAKAN[$item['jenis_kerusakan']]['penanggung'],
                    'status_verifikasi' => self::VERIFIKASI_MENUNGGU,
                ]);
                $this->simpanFoto($detail, $item['foto'] ?? [], 'Distributor');
            }
            $this->catat($pelaku, ($diajukanUlang ? 'Ajukan ulang klaim #' : 'Ajukan klaim #').$klaim->id_klaim);

            return $klaim;
        });
        Storage::disk('local')->delete($berkasLama);

        return $klaim;
    }

    public function jadwalkanKunjungan(Klaim $klaim, string $tanggal, Pengguna $sam): void
    {
        DB::transaction(function () use ($klaim, $tanggal, $sam) {
            $this->kunciDenganStatus($klaim, self::STATUS_MENUNGGU_SAM)->update(['jadwal_kunjungan' => $tanggal]);
            $this->catat($sam, 'Jadwalkan kunjungan klaim #'.$klaim->id_klaim);
        });
    }

    /**
     * Simpan hasil pemeriksaan fisik SAM untuk setiap baris klaim.
     *
     * @param  array<int, array{status_verifikasi: string, jumlah_terverifikasi?: int|null, catatan?: string|null}>  $hasil  Kunci: id_detail_klaim.
     * @param  array<int, list<UploadedFile>>  $fotoLokasi  Kunci: id_detail_klaim.
     */
    public function simpanVerifikasi(Klaim $klaim, array $hasil, array $fotoLokasi, Pengguna $sam): void
    {
        DB::transaction(function () use ($klaim, $hasil, $fotoLokasi, $sam) {
            $terkunci = $this->kunciDenganStatus($klaim, self::STATUS_MENUNGGU_SAM);
            $details = $terkunci->detailKlaimRecords()->get()->keyBy('id_detail_klaim');
            if (collect(array_keys($hasil))->map(fn ($id) => (int) $id)->sort()->values()->all() !== $details->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['hasil' => 'Setiap baris klaim harus diperiksa.']);
            }

            foreach ($hasil as $id => $item) {
                $detail = $details[(int) $id];
                $sesuai = $item['status_verifikasi'] === self::VERIFIKASI_SESUAI;
                $jumlah = $sesuai ? $detail->jumlah : (isset($item['jumlah_terverifikasi']) ? (int) $item['jumlah_terverifikasi'] : null);
                if ($jumlah === null || $jumlah < 0 || $jumlah > $detail->jumlah) {
                    throw ValidationException::withMessages(["hasil.$id.jumlah_terverifikasi" => "Jumlah terverifikasi harus antara 0 dan {$detail->jumlah} karton."]);
                }
                $detail->update([
                    'status_verifikasi' => $sesuai ? self::VERIFIKASI_SESUAI : self::VERIFIKASI_TIDAK_SESUAI,
                    'jumlah_terverifikasi' => $jumlah,
                    'catatan_verifikasi' => filled($item['catatan'] ?? null) ? $item['catatan'] : null,
                ]);
                $this->simpanFoto($detail, $fotoLokasi[(int) $id] ?? [], 'SAM');
            }
            $this->catat($sam, 'Verifikasi fisik klaim #'.$klaim->id_klaim);
        });
    }

    /**
     * Sahkan Stock Take Form dengan tanda tangan SAM dan perwakilan distributor.
     *
     * Klaim lanjut ke pemusnahan, atau langsung ke Logistik bila pemusnahan sudah didokumentasikan sebelumnya.
     */
    public function sahkan(Klaim $klaim, string $tandaTanganSamPng, string $namaDistributor, string $tandaTanganDistributorPng, Pengguna $sam): BeritaAcaraKerusakan
    {
        $berkasLama = [];
        $berkasBaru = [];
        try {
            $bak = DB::transaction(function () use ($klaim, $tandaTanganSamPng, $namaDistributor, $tandaTanganDistributorPng, $sam, &$berkasLama, &$berkasBaru) {
                $terkunci = $this->kunciDenganStatus($klaim, self::STATUS_MENUNGGU_SAM);
                if ($terkunci->detailKlaimRecords()->where('status_verifikasi', self::VERIFIKASI_MENUNGGU)->exists()) {
                    throw ValidationException::withMessages(['tanda_tangan' => 'Selesaikan penghitungan bersama semua baris sebelum menandatangani Stock Take Form.']);
                }
                $berkasBaru = [$this->simpanTandaTangan($tandaTanganSamPng), $this->simpanTandaTangan($tandaTanganDistributorPng)];

                $nilai = [
                    'id_pengesah' => $sam->id_pengguna,
                    'tanggal_pengesahan' => now(),
                    'tanda_tangan_digital' => $berkasBaru[0],
                    'nama_penandatangan_distributor' => $namaDistributor,
                    'tanda_tangan_distributor' => $berkasBaru[1],
                    'status' => self::BAK_DISAHKAN,
                ];
                $bak = BeritaAcaraKerusakan::query()->where('id_klaim', $terkunci->id_klaim)->lockForUpdate()->first();
                if ($bak) {
                    // Klaim yang dikembalikan Logistik disahkan ulang pada dokumen yang sama; nomornya tetap.
                    $berkasLama = array_filter([$bak->tanda_tangan_digital, $bak->tanda_tangan_distributor]);
                    $bak->update($nilai);
                } else {
                    $bak = BeritaAcaraKerusakan::query()->create($nilai + ['id_klaim' => $terkunci->id_klaim, 'nomor_bak' => 'TMP-'.Str::ulid()]);
                    $bak->update(['nomor_bak' => self::kodeBak($bak)]);
                }
                $sudahDimusnahkan = $this->adaFotoPemusnahan($terkunci);
                $terkunci->update(['status' => $sudahDimusnahkan ? self::STATUS_DI_LOGISTIK : self::STATUS_PEMUSNAHAN, 'catatan_pengembalian' => null]);
                $this->catat($sam, 'Sahkan '.$bak->nomor_bak);

                return $bak;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($berkasBaru);
            throw $e;
        }
        Storage::disk('local')->delete($berkasLama);

        return $bak;
    }

    /**
     * Catat pemusnahan kaleng rusak yang disaksikan SAM, lalu teruskan klaim ke Logistik Pusat.
     *
     * @param  list<UploadedFile>  $foto
     */
    public function catatPemusnahan(Klaim $klaim, array $foto, Pengguna $sam): void
    {
        if ($foto === []) {
            throw ValidationException::withMessages(['foto_pemusnahan' => 'Unggah minimal satu foto pemusnahan.']);
        }
        DB::transaction(function () use ($klaim, $foto, $sam) {
            $terkunci = $this->kunciDenganStatus($klaim, self::STATUS_PEMUSNAHAN);
            // shortcut: foto_bukti terikat ke baris klaim, jadi foto pemusnahan seluruh klaim disimpan pada baris pertama.
            $this->simpanFoto($terkunci->detailKlaimRecords()->orderBy('id_detail_klaim')->firstOrFail(), $foto, self::SUMBER_PEMUSNAHAN);
            $terkunci->update(['status' => self::STATUS_DI_LOGISTIK]);
            $this->catat($sam, 'Catat pemusnahan klaim #'.$klaim->id_klaim);
        });
    }

    public function kembalikanKeDistributor(Klaim $klaim, string $catatan, Pengguna $sam): void
    {
        DB::transaction(function () use ($klaim, $catatan, $sam) {
            $this->kunciDenganStatus($klaim, self::STATUS_MENUNGGU_SAM)
                ->update(['status' => self::STATUS_DIKEMBALIKAN, 'catatan_pengembalian' => $catatan]);
            $this->catat($sam, 'Kembalikan klaim #'.$klaim->id_klaim.' ke distributor');
        });
    }

    public function selesaikan(Klaim $klaim, string $bentuk, ?string $catatan, Pengguna $logistik): void
    {
        DB::transaction(function () use ($klaim, $bentuk, $catatan, $logistik) {
            $this->kunciDenganStatus($klaim, self::STATUS_DI_LOGISTIK)->update([
                'status' => self::STATUS_SELESAI,
                'tanggal_penyelesaian' => now(),
                'bentuk_penyelesaian' => $bentuk,
                'catatan_penyelesaian' => filled($catatan) ? $catatan : null,
            ]);
            $this->catat($logistik, 'Selesaikan klaim #'.$klaim->id_klaim);
        });
    }

    public function kembalikanKeSam(Klaim $klaim, string $catatan, Pengguna $logistik): void
    {
        DB::transaction(function () use ($klaim, $catatan, $logistik) {
            $terkunci = $this->kunciDenganStatus($klaim, self::STATUS_DI_LOGISTIK);
            $terkunci->update(['status' => self::STATUS_MENUNGGU_SAM, 'catatan_pengembalian' => $catatan]);
            // Hasil pemeriksaan lama tetap tersimpan sebagai isian awal, tetapi SAM wajib memeriksa ulang.
            $terkunci->detailKlaimRecords()->update(['status_verifikasi' => self::VERIFIKASI_MENUNGGU]);
            BeritaAcaraKerusakan::query()->where('id_klaim', $terkunci->id_klaim)->update(['status' => self::BAK_DIBATALKAN]);
            $this->catat($logistik, 'Kembalikan klaim #'.$klaim->id_klaim.' ke SAM');
        });
    }

    public static function kodeKlaim(Klaim $klaim): string
    {
        return 'KLM-'.str_pad((string) $klaim->id_klaim, 5, '0', STR_PAD_LEFT);
    }

    /** Nomor Stock Take Form; tabelnya tetap bernama berita_acara_kerusakan. */
    public static function kodeBak(BeritaAcaraKerusakan $bak): string
    {
        return 'STF-'.str_pad((string) $bak->id_bak, 5, '0', STR_PAD_LEFT);
    }

    public function adaFotoPemusnahan(Klaim $klaim): bool
    {
        return FotoBukti::query()->where('sumber', self::SUMBER_PEMUSNAHAN)
            ->whereHas('detailKlaim', fn ($query) => $query->where('id_klaim', $klaim->id_klaim))->exists();
    }

    /** @param  list<array{id_detail_penerimaan: int, jenis_kerusakan: string, jumlah: int}>  $baris */
    private function pastikanJumlahDalamBatas(PenerimaanBarang $penerimaan, array $baris): void
    {
        $barisPenerimaan = $penerimaan->detailPenerimaanRecordsAsPenerimaan->keyBy('id_detail_penerimaan');
        $total = [];
        foreach ($baris as $i => $item) {
            if (! $barisPenerimaan->has($item['id_detail_penerimaan'])) {
                throw ValidationException::withMessages(["baris.$i.id_detail_penerimaan" => 'Produk harus berasal dari kedatangan yang dipilih.']);
            }
            $total[$item['id_detail_penerimaan']] = ($total[$item['id_detail_penerimaan']] ?? 0) + (int) $item['jumlah'];
        }
        foreach ($total as $id => $jumlah) {
            $maksimum = self::maksimumKlaim($barisPenerimaan[$id]);
            if ($jumlah > $maksimum) {
                $produk = $barisPenerimaan[$id]->detailPengiriman->detailPo->produk->nama_produk;
                throw ValidationException::withMessages(['baris' => "Klaim {$produk} ({$jumlah} karton) melebihi barang kurang atau rusak pada penerimaan ({$maksimum} karton)."]);
            }
        }
    }

    private function kunciDenganStatus(Klaim $klaim, string $status): Klaim
    {
        $terkunci = Klaim::query()->whereKey($klaim->id_klaim)->lockForUpdate()->firstOrFail();
        if ($terkunci->status !== $status) {
            throw ValidationException::withMessages(['status' => "Klaim ini berstatus {$terkunci->status}, bukan {$status}."]);
        }

        return $terkunci;
    }

    /** @param  list<UploadedFile>  $berkas */
    private function simpanFoto(DetailKlaim $detail, array $berkas, string $sumber): void
    {
        foreach ($berkas as $foto) {
            $path = $foto->store('klaim/bukti', 'local');
            abort_unless($path, 500, 'Berkas foto bukti gagal disimpan.');
            FotoBukti::query()->create([
                'id_detail_klaim' => $detail->id_detail_klaim,
                'path_berkas' => $path,
                'tanggal_unggah' => now(),
                'sumber' => $sumber,
            ]);
        }
    }

    private function simpanTandaTangan(string $png): string
    {
        $path = 'klaim/tanda-tangan/'.Str::ulid().'.png';
        abort_unless(Storage::disk('local')->put($path, $png), 500, 'Berkas tanda tangan gagal disimpan.');

        return $path;
    }

    private function catat(?Pengguna $pelaku, string $aksi): void
    {
        if (! $pelaku) {
            return;
        }
        LogAktivitas::query()->create([
            'id_pengguna' => $pelaku->id_pengguna,
            'modul' => 'Klaim',
            'aksi' => Str::limit($aksi, 60, ''),
            'waktu' => now(),
        ]);
    }
}
