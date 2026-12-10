<?php

namespace Tests\Feature;

use App\Models\BeritaAcaraKerusakan;
use App\Models\DetailKlaim;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengiriman;
use App\Models\DetailPo;
use App\Models\Distributor;
use App\Models\Forecast;
use App\Models\FotoBukti;
use App\Models\Klaim;
use App\Models\PenerimaanBarang;
use App\Models\Pengguna;
use App\Models\Pengiriman;
use App\Models\Peran;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Wilayah;
use App\Services\KlaimService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MembangunSkemaYoke;
use Tests\TestCase;

class KlaimAlurTest extends TestCase
{
    use MembangunSkemaYoke;

    private Distributor $distributor;

    private Pengguna $penggunaDistributor;

    private Pengguna $penggunaSam;

    private Pengguna $penggunaLogistik;

    private PenerimaanBarang $penerimaan;

    /** Baris penerimaan dengan 40 karton tidak layak jual; harga Rp100.000 per karton. */
    private DetailPenerimaan $barisRusak;

    /** Baris penerimaan dengan 20 karton kurang terhadap invoice; harga Rp50.000 per karton. */
    private DetailPenerimaan $barisKurang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(PreventRequestForgery::class);
        // Selasa; kedatangan uji diterima Jumat 20 November, batas sortir 7 hari kerja = Selasa 1 Desember.
        $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
        $this->bangunSkemaYoke();
        Storage::fake('local');

        $this->distributor = Distributor::factory()->create([
            'nama' => 'PT Uji Niaga', 'id_wilayah' => Wilayah::factory()->create(['nama_wilayah' => 'Sumatera Barat'])->id_wilayah,
        ]);
        $this->penggunaDistributor = Pengguna::factory()->create([
            'id_peran' => Peran::factory()->create(['nama_peran' => 'Distributor'])->id_peran, 'id_distributor' => $this->distributor->id_distributor,
        ]);
        $this->penggunaSam = Pengguna::factory()->create(['nama' => 'SAM Uji', 'id_peran' => Peran::factory()->create(['nama_peran' => 'SAM'])->id_peran]);
        $this->penggunaLogistik = Pengguna::factory()->create(['id_peran' => Peran::factory()->create(['nama_peran' => 'Logistik Pusat'])->id_peran]);

        $this->penerimaan = $this->buatKedatangan($this->distributor, 'UJIU 1234567', '2026-11-20 08:00:00');
        [$this->barisRusak, $this->barisKurang] = $this->penerimaan->detailPenerimaanRecordsAsPenerimaan()->orderBy('id_detail_penerimaan')->get()->all();
    }

    protected function tearDown(): void
    {
        $this->bongkarSkemaYoke();
        $this->travelBack();
        parent::tearDown();
    }

    public function test_full_claim_flow_from_sortir_to_receivable_deduction(): void
    {
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 40, 'foto' => [UploadedFile::fake()->image('penyok.jpg')]],
            ['id_detail_penerimaan' => $this->barisKurang->id_detail_penerimaan, 'jenis_kerusakan' => 'Kurang Jumlah', 'jumlah' => 20],
        ]))->assertRedirect()->assertSessionHas('success');

        $klaim = Klaim::query()->sole();
        $this->assertSame(KlaimService::STATUS_MENUNGGU_SAM, $klaim->status);
        [$rusak, $kurang] = $klaim->detailKlaimRecords()->orderBy('id_detail_klaim')->get()->all();
        $this->assertSame('Perusahaan', $rusak->penanggung_jawab);
        Storage::disk('local')->assertExists(FotoBukti::query()->sole()->path_berkas);

        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.jadwal', $klaim), ['jadwal_kunjungan' => '2026-11-24'])->assertSessionHasNoErrors();
        $this->actingAs($this->penggunaSam)->get(route('klaim.sam.antrean'))->assertOk()->assertViewHas('stats', fn (array $stats) => $stats['kunjungan_hari_ini'] === 1);

        $this->verifikasi($klaim, $rusak, $kurang)->assertRedirect(route('klaim.sam.pengesahan', $klaim));
        $this->assertSame([40, 15], [$rusak->fresh()->jumlah_terverifikasi, $kurang->fresh()->jumlah_terverifikasi]);
        $this->assertSame('SAM', FotoBukti::query()->latest('id_foto')->first()->sumber);

        // Stock Take Form ditandatangani dua pihak, lalu klaim menunggu pemusnahan.
        $this->sahkan($klaim)->assertRedirect(route('klaim.sam.pemusnahan', $klaim));
        $stf = BeritaAcaraKerusakan::query()->sole();
        $this->assertSame(['STF-00001', 'Rina Gudang'], [$stf->nomor_bak, $stf->nama_penandatangan_distributor]);
        Storage::disk('local')->assertExists([$stf->tanda_tangan_digital, $stf->tanda_tangan_distributor]);
        $this->assertSame(KlaimService::STATUS_PEMUSNAHAN, $klaim->fresh()->status);

        // Logistik belum bisa menyelesaikan klaim sebelum pemusnahan didokumentasikan.
        $this->actingAs($this->penggunaLogistik)->post(route('klaim.logistik.selesaikan', $klaim), ['bentuk_penyelesaian' => 'Potongan Piutang'])->assertSessionHasErrors('status');

        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.simpan-pemusnahan', $klaim), ['foto_pemusnahan' => []])->assertSessionHasErrors('foto_pemusnahan');
        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.simpan-pemusnahan', $klaim), ['foto_pemusnahan' => [UploadedFile::fake()->image('hancur.jpg')]])
            ->assertRedirect(route('klaim.sam.antrean'));
        $this->assertSame(KlaimService::STATUS_DI_LOGISTIK, $klaim->fresh()->status);
        $this->assertSame(1, FotoBukti::query()->where('sumber', KlaimService::SUMBER_PEMUSNAHAN)->count());

        // Logistik mengembalikan ke SAM; pengesahan ulang memperbarui dokumen yang sama dan tidak perlu memusnahkan ulang.
        $this->actingAs($this->penggunaLogistik)->post(route('klaim.logistik.kembalikan', $klaim), ['catatan' => 'Foto lokasi kurang jelas.'])->assertSessionHasNoErrors();
        $this->assertSame(KlaimService::STATUS_MENUNGGU_SAM, $klaim->fresh()->status);
        $this->assertSame(KlaimService::BAK_DIBATALKAN, $stf->fresh()->status);
        $this->assertSame(KlaimService::VERIFIKASI_MENUNGGU, $rusak->fresh()->status_verifikasi);
        $this->actingAs($this->penggunaSam)->get(route('klaim.sam.pengesahan', $klaim))->assertRedirect(route('klaim.sam.verifikasi', $klaim));

        $ttdLama = [$stf->tanda_tangan_digital, $stf->tanda_tangan_distributor];
        $this->verifikasi($klaim, $rusak, $kurang);
        $this->sahkan($klaim)->assertRedirect(route('klaim.sam.antrean'));
        $this->assertSame(1, BeritaAcaraKerusakan::query()->count());
        $this->assertSame(['STF-00001', KlaimService::BAK_DISAHKAN], [$stf->fresh()->nomor_bak, $stf->fresh()->status]);
        $this->assertSame(KlaimService::STATUS_DI_LOGISTIK, $klaim->fresh()->status);
        Storage::disk('local')->assertMissing($ttdLama);

        $this->actingAs($this->penggunaLogistik)->get(route('klaim.logistik.proses'))->assertOk()->assertSee('Rp 4.750.000');
        $this->actingAs($this->penggunaLogistik)->post(route('klaim.logistik.selesaikan', $klaim), ['bentuk_penyelesaian' => 'Ganti Rugi'])->assertSessionHasErrors('bentuk_penyelesaian');
        $this->actingAs($this->penggunaLogistik)->post(route('klaim.logistik.selesaikan', $klaim), ['bentuk_penyelesaian' => 'Potongan Piutang', 'catatan' => 'Dipotong pada tagihan Desember.'])
            ->assertRedirect(route('klaim.logistik.proses'));
        $klaim->refresh();
        $this->assertSame([KlaimService::STATUS_SELESAI, 'Potongan Piutang'], [$klaim->status, $klaim->bentuk_penyelesaian]);
        $this->assertNotNull($klaim->tanggal_penyelesaian);

        $this->sebagaiDistributor()->get(route('klaim.distributor.detail', $klaim))->assertOk()->assertSee('STF-00001')->assertSee('Potongan Piutang')->assertSee('Rp 4.750.000');
        $this->actingAs($this->penggunaSam)->get(route('klaim.bak', $klaim))->assertOk()->assertSee('Stock Take Form')->assertSee('SAM Uji')->assertSee('Rina Gudang')->assertSee('UJIU 1234567');
        $this->sebagaiDistributor()->get(route('klaim.good-return', $klaim))->assertOk()->assertSee('Good Return Advance');
        $this->actingAs($this->penggunaLogistik)->get(route('klaim.write-off', $klaim))->assertOk()->assertSee('Stock Disposal Write-off')->assertSee('Rp 4.750.000');
        $this->sebagaiDistributor()->get(route('klaim.tanda-tangan', [$klaim, 'pihak' => 'distributor']))->assertOk();
    }

    public function test_write_off_value_and_sortir_summary_use_verified_quantities(): void
    {
        $klaim = $this->klaimSiapTandaTangan();
        $klaim->load('detailKlaimRecords.detailPenerimaan.detailPengiriman.detailPo.produk');

        // 40 x Rp100.000 + 15 x Rp50.000
        $this->assertSame(4_750_000.0, KlaimService::nilaiWriteOff($klaim));
        $this->assertSame(
            [['rusak' => 40, 'tidak_layak' => 40, 'layak_jual' => 0, 'kurang' => 0], ['rusak' => 0, 'tidak_layak' => 0, 'layak_jual' => 0, 'kurang' => 15]],
            KlaimService::hasilSortir($klaim)->map(fn (array $s) => array_diff_key($s, ['produk' => true]))->all(),
        );
    }

    public function test_returned_claim_can_be_corrected_and_resubmitted_for_the_same_arrival(): void
    {
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Bocor', 'jumlah' => 10, 'foto' => [UploadedFile::fake()->image('lama.jpg')]],
        ]));
        $klaim = Klaim::query()->sole();
        $fotoLama = FotoBukti::query()->sole()->path_berkas;

        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.kembalikan', $klaim), ['catatan' => 'Jumlah tidak sesuai foto.'])->assertRedirect(route('klaim.sam.antrean'));
        $this->assertSame(KlaimService::STATUS_DIKEMBALIKAN, $klaim->fresh()->status);
        $this->sebagaiDistributor()->get(route('klaim.distributor.ajukan'))->assertOk()->assertSee('(perlu diperbaiki)');

        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 35],
        ]))->assertSessionHasNoErrors();

        $klaim->refresh();
        $this->assertSame(1, Klaim::query()->count());
        $this->assertSame(KlaimService::STATUS_MENUNGGU_SAM, $klaim->status);
        $this->assertNull($klaim->catatan_pengembalian);
        $this->assertSame([['Penyok', 35]], $klaim->detailKlaimRecords->map(fn (DetailKlaim $d) => [$d->jenis_kerusakan, $d->jumlah])->all());
        $this->assertSame(0, FotoBukti::query()->count());
        Storage::disk('local')->assertMissing($fotoLama);
    }

    public function test_claim_after_seven_working_days_is_rejected_but_returned_claim_can_be_resubmitted(): void
    {
        $baris = [['id_detail_penerimaan' => $this->barisKurang->id_detail_penerimaan, 'jenis_kerusakan' => 'Kurang Jumlah', 'jumlah' => 5]];
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim($baris))->assertSessionHasNoErrors();
        $klaim = Klaim::query()->sole();
        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.kembalikan', $klaim), ['catatan' => 'Lengkapi foto.']);

        // Rabu 2 Desember: lewat batas Selasa 1 Desember.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00:00'));
        $lama = $this->buatKedatangan($this->distributor, 'LAMA 7654321', '2026-11-20 08:00:00', '2026-10-01');
        $barisLama = $lama->detailPenerimaanRecordsAsPenerimaan()->orderBy('id_detail_penerimaan')->first();
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), [
            'id_penerimaan' => $lama->id_penerimaan,
            'baris' => [['id_detail_penerimaan' => $barisLama->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 5]],
        ])->assertSessionHasErrors('id_penerimaan');
        $this->sebagaiDistributor()->get(route('klaim.distributor.ajukan'))->assertOk()->assertSee('lewat batas');

        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim($baris))->assertSessionHasNoErrors();
        $this->assertSame(KlaimService::STATUS_MENUNGGU_SAM, $klaim->fresh()->status);
        $this->assertSame(1, Klaim::query()->count());
    }

    public function test_claim_above_damaged_or_missing_quantity_is_rejected(): void
    {
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 30],
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Bocor', 'jumlah' => 11],
        ]))->assertSessionHasErrors('baris');

        $this->assertSame(0, Klaim::query()->count());
    }

    public function test_store_expiry_returns_are_not_claimable(): void
    {
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Kedaluwarsa', 'jumlah' => 5],
        ]))->assertSessionHasErrors('baris.0.jenis_kerusakan');

        $this->assertSame(0, Klaim::query()->count());
    }

    public function test_arrival_with_claim_in_progress_cannot_be_claimed_again(): void
    {
        $baris = [['id_detail_penerimaan' => $this->barisKurang->id_detail_penerimaan, 'jenis_kerusakan' => 'Kurang Jumlah', 'jumlah' => 5]];
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim($baris))->assertSessionHasNoErrors();
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim($baris))->assertSessionHasErrors('id_penerimaan');

        $this->assertSame(1, Klaim::query()->count());
    }

    public function test_other_distributor_cannot_see_claim_files_or_claim_this_arrival(): void
    {
        $klaim = $this->klaimSiapTandaTangan();
        $this->sahkan($klaim);
        $foto = FotoBukti::query()->firstOrFail();
        $lain = Distributor::factory()->create(['id_wilayah' => $this->distributor->id_wilayah]);
        $penggunaLain = Pengguna::factory()->create([
            'id_peran' => Peran::factory()->create(['nama_peran' => 'Distributor'])->id_peran,
            'id_distributor' => $lain->id_distributor,
        ]);

        $this->actingAs($penggunaLain)->get(route('klaim.distributor.detail', $klaim))->assertNotFound();
        foreach (['klaim.bak', 'klaim.good-return', 'klaim.write-off', 'klaim.tanda-tangan'] as $route) {
            $this->actingAs($penggunaLain)->get(route($route, $klaim))->assertNotFound();
        }
        $this->actingAs($penggunaLain)->get(route('klaim.foto', $foto))->assertNotFound();
        $this->sebagaiDistributor()->get(route('klaim.foto', $foto))->assertOk();

        $this->actingAs($penggunaLain)->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 5],
        ]))->assertForbidden();

        // Akun berperan Distributor yang tidak terhubung ke perusahaan tidak boleh membuka dokumen siapa pun.
        $tanpaPerusahaan = Pengguna::factory()->create(['id_peran' => $penggunaLain->id_peran, 'id_distributor' => null]);
        foreach (['klaim.bak', 'klaim.good-return', 'klaim.write-off', 'klaim.tanda-tangan'] as $route) {
            $this->actingAs($tanpaPerusahaan)->get(route($route, $klaim))->assertNotFound();
        }
        $this->actingAs($tanpaPerusahaan)->get(route('klaim.foto', $foto))->assertNotFound();
        $this->actingAs($this->penggunaSam)->get(route('klaim.bak', $klaim))->assertOk();
    }

    public function test_stock_take_form_needs_counting_and_both_valid_signatures(): void
    {
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 5],
        ]));
        $klaim = Klaim::query()->sole();

        $this->sahkan($klaim)->assertSessionHasErrors('tanda_tangan');
        $detail = $klaim->detailKlaimRecords()->sole();
        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.simpan-verifikasi', $klaim), ['hasil' => [$detail->id_detail_klaim => ['status_verifikasi' => 'Disetujui']]]);

        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.sahkan', $klaim), ['tanda_tangan' => $this->tandaTangan()])
            ->assertSessionHasErrors(['tanda_tangan_distributor', 'nama_penandatangan_distributor']);
        $this->actingAs($this->penggunaSam)->post(route('klaim.sam.sahkan', $klaim), [
            'tanda_tangan' => $this->tandaTangan(),
            'tanda_tangan_distributor' => 'data:image/png;base64,'.base64_encode('bukan gambar'),
            'nama_penandatangan_distributor' => 'Rina Gudang',
        ])->assertSessionHasErrors('tanda_tangan_distributor');
        $this->assertSame(0, BeritaAcaraKerusakan::query()->count());
    }

    public function test_api_flow_computes_responsible_party_and_requires_disposal_before_resolution(): void
    {
        $this->actingAs($this->penggunaDistributor)->postJson(route('api.v1.claims.store'), [
            'id_penerimaan' => $this->penerimaan->id_penerimaan,
            'items' => [['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Kedaluwarsa', 'jumlah' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.jenis_kerusakan');

        $id = $this->actingAs($this->penggunaDistributor)->postJson(route('api.v1.claims.store'), [
            'id_penerimaan' => $this->penerimaan->id_penerimaan,
            'items' => [['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 5, 'penanggung_jawab' => 'Distributor']],
        ])->assertCreated()->assertJsonPath('data.items.0.responsible_party', 'Perusahaan')->json('data.id');
        $detail = DetailKlaim::query()->sole();

        $this->actingAs($this->penggunaSam)->post(route('api.v1.claims.verify', $id), [
            'items' => [['id_detail_klaim' => $detail->id_detail_klaim, 'status_verifikasi' => 'Disetujui']],
            'signature' => UploadedFile::fake()->image('sam.png'),
            'distributor_signer_name' => 'Rina Gudang',
            'distributor_signature' => UploadedFile::fake()->image('dist.png'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.status', KlaimService::STATUS_PEMUSNAHAN)
            ->assertJsonPath('data.certificate.distributor_signer', 'Rina Gudang')
            ->assertJsonPath('data.write_off_value', 500000);

        $this->actingAs($this->penggunaLogistik)->postJson(route('api.v1.claims.resolve', $id), ['hasil' => 'Selesai', 'bentuk_penyelesaian' => 'Potongan Piutang'])->assertUnprocessable();
        $this->actingAs($this->penggunaSam)->post(route('api.v1.claims.disposal', $id), ['photos' => [UploadedFile::fake()->image('hancur.jpg')]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', KlaimService::STATUS_DI_LOGISTIK);
        $this->actingAs($this->penggunaLogistik)->postJson(route('api.v1.claims.resolve', $id), ['hasil' => 'Selesai', 'bentuk_penyelesaian' => 'Potongan Piutang'])
            ->assertOk()->assertJsonPath('data.status', KlaimService::STATUS_SELESAI);
    }

    public function test_claim_pages_open_in_production_for_their_own_role_only(): void
    {
        $this->app->instance('env', 'production');

        $this->sebagaiDistributor()->get(route('klaim.distributor.beranda'))->assertOk();
        $this->actingAs($this->penggunaSam)->get(route('klaim.sam.antrean'))->assertOk();
        $this->actingAs($this->penggunaLogistik)->get(route('klaim.logistik.proses'))->assertOk();
        $this->sebagaiDistributor()->get(route('klaim.sam.antrean'))->assertForbidden();
    }

    private function sebagaiDistributor(): static
    {
        return $this->actingAs($this->penggunaDistributor);
    }

    /** @param  list<array<string, mixed>>  $baris */
    private function formKlaim(array $baris): array
    {
        return ['id_penerimaan' => $this->penerimaan->id_penerimaan, 'baris' => $baris];
    }

    /** Klaim dua baris yang sudah dihitung bersama SAM (40 penyok disetujui, 15 dari 20 kurang). */
    private function klaimSiapTandaTangan(): Klaim
    {
        $this->sebagaiDistributor()->post(route('klaim.distributor.simpan'), $this->formKlaim([
            ['id_detail_penerimaan' => $this->barisRusak->id_detail_penerimaan, 'jenis_kerusakan' => 'Penyok', 'jumlah' => 40, 'foto' => [UploadedFile::fake()->image('penyok.jpg')]],
            ['id_detail_penerimaan' => $this->barisKurang->id_detail_penerimaan, 'jenis_kerusakan' => 'Kurang Jumlah', 'jumlah' => 20],
        ]));
        $klaim = Klaim::query()->sole();
        [$rusak, $kurang] = $klaim->detailKlaimRecords()->orderBy('id_detail_klaim')->get()->all();
        $this->verifikasi($klaim, $rusak, $kurang);

        return $klaim->refresh();
    }

    private function verifikasi(Klaim $klaim, DetailKlaim $sesuai, DetailKlaim $tidakSesuai)
    {
        return $this->actingAs($this->penggunaSam)->post(route('klaim.sam.simpan-verifikasi', $klaim), [
            'hasil' => [
                $sesuai->id_detail_klaim => ['status_verifikasi' => 'Disetujui'],
                $tidakSesuai->id_detail_klaim => ['status_verifikasi' => 'Ditolak', 'jumlah_terverifikasi' => 15, 'catatan' => '5 karton ditemukan di palet lain.'],
            ],
            'foto_lokasi' => [$sesuai->id_detail_klaim => [UploadedFile::fake()->image('lokasi.jpg')]],
        ]);
    }

    private function sahkan(Klaim $klaim)
    {
        return $this->actingAs($this->penggunaSam)->post(route('klaim.sam.sahkan', $klaim), [
            'tanda_tangan' => $this->tandaTangan(),
            'tanda_tangan_distributor' => $this->tandaTangan(),
            'nama_penandatangan_distributor' => 'Rina Gudang',
        ]);
    }

    private function tandaTangan(): string
    {
        $gambar = imagecreatetruecolor(20, 10);
        ob_start();
        imagepng($gambar);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    private function buatKedatangan(Distributor $distributor, string $nomorKontainer, string $tanggalTerima, string $periode = '2026-11-01'): PenerimaanBarang
    {
        $po = PurchaseOrder::factory()->create(['id_forecast' => Forecast::factory()->create(['id_distributor' => $distributor->id_distributor, 'periode' => $periode])->id_forecast]);
        $pengiriman = Pengiriman::factory()->create(['id_po' => $po->id_po, 'nomor_kontainer' => $nomorKontainer]);
        $penerimaan = PenerimaanBarang::factory()->create(['id_pengiriman' => $pengiriman->id_pengiriman, 'tanggal_terima' => $tanggalTerima]);
        foreach ([[500, 500, 460, 100000], [500, 480, 480, 50000]] as [$dikirim, $diterima, $baik, $harga]) {
            $detailPengiriman = DetailPengiriman::factory()->create([
                'id_pengiriman' => $pengiriman->id_pengiriman,
                'id_detail_po' => DetailPo::factory()->create(['id_po' => $po->id_po, 'id_produk' => Produk::factory()->create(['harga' => $harga])->id_produk])->id_detail_po,
                'jumlah_dikirim' => $dikirim,
            ]);
            DetailPenerimaan::factory()->create([
                'id_penerimaan' => $penerimaan->id_penerimaan, 'id_detail_pengiriman' => $detailPengiriman->id_detail_pengiriman,
                'jumlah_diterima' => $diterima, 'jumlah_baik' => $baik, 'kondisi' => 'Uji',
            ]);
        }

        return $penerimaan;
    }
}
