<?php

namespace Tests\Feature;

use App\Models\DetailForecast;
use App\Models\Distributor;
use App\Models\Forecast;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\SellOut;
use App\Models\TahunFiskal;
use App\Services\TahunFiskalService;
use App\Support\PasswordPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MembangunSkemaYoke;
use Tests\TestCase;

class AdminPortalTest extends TestCase
{
    use MembangunSkemaYoke;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->bangunSkemaYoke();
    }

    protected function tearDown(): void
    {
        $this->bongkarSkemaYoke();
        parent::tearDown();
    }

    public function test_distributor_account_requires_a_company_not_assigned_to_another_account(): void
    {
        $admin = $this->buatPengguna('Admin');
        $company = Distributor::factory()->create();
        $this->buatPengguna('Distributor', ['id_distributor' => $company->id_distributor]);

        $this->followingRedirects()->from(route('admin.pengguna'))->actingAs($admin)->post(route('admin.pengguna.store'), [
            'nama' => 'Distributor Baru',
            'email' => 'distributor-baru@example.test',
            'peran' => 'Distributor',
            'id_distributor' => $company->id_distributor,
        ])->assertOk()
            ->assertSee('Setiap perusahaan hanya dapat memiliki satu akun distributor.')
            ->assertSee('Satu perusahaan distributor hanya dapat memiliki satu akun.');

        $this->assertDatabaseMissing('pengguna', ['email' => 'distributor-baru@example.test']);
    }

    public function test_distributor_account_requires_a_linked_company(): void
    {
        $admin = $this->buatPengguna('Admin');

        $this->from(route('admin.pengguna'))->actingAs($admin)->post(route('admin.pengguna.store'), [
            'nama' => 'Distributor Tanpa Perusahaan',
            'email' => 'tanpa-perusahaan@example.test',
            'peran' => 'Distributor',
        ])->assertSessionHasErrors('id_distributor');

        $this->assertDatabaseMissing('pengguna', ['email' => 'tanpa-perusahaan@example.test']);
    }

    public function test_account_with_audit_history_cannot_be_deleted(): void
    {
        $admin = $this->buatPengguna('Admin');
        $target = $this->buatPengguna('SAM');
        LogAktivitas::factory()->create(['id_pengguna' => $target->id_pengguna]);

        $this->from(route('admin.pengguna'))->actingAs($admin)
            ->delete(route('admin.pengguna.delete', $target))
            ->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('error', "Akun '{$target->nama}' sudah tercatat dalam riwayat aktivitas atau transaksi. Nonaktifkan akun agar riwayat tetap utuh.");

        $this->assertModelExists($target);
    }

    public function test_distributor_in_use_cannot_be_deleted(): void
    {
        $admin = $this->buatPengguna('Admin');
        $company = Distributor::factory()->create();
        $this->buatPengguna('Distributor', ['id_distributor' => $company->id_distributor]);

        $this->from(route('admin.distributor'))->actingAs($admin)
            ->delete(route('admin.distributor.delete', $company))
            ->assertRedirect(route('admin.distributor'))
            ->assertSessionHas('error');

        $this->assertModelExists($company);
    }

    public function test_product_in_use_cannot_be_deleted(): void
    {
        $admin = $this->buatPengguna('Admin');
        $product = Produk::factory()->create();
        SellOut::factory()->create(['id_produk' => $product->id_produk]);

        $this->from(route('admin.produk'))->actingAs($admin)
            ->delete(route('admin.produk.delete', $product))
            ->assertRedirect(route('admin.produk'))
            ->assertSessionHas('error');

        $this->assertModelExists($product);
    }

    public function test_admin_can_store_product_without_container_input(): void
    {
        $admin = $this->buatPengguna('Admin');

        $this->actingAs($admin)->post(route('admin.produk.store'), [
            'kode_sku' => 'SKU-999',
            'nama_produk' => 'Yoke Tea 500ml',
            'harga' => 175000,
        ])->assertRedirect(route('admin.produk'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('produk', [
            'kode_sku' => 'SKU-999',
            'nama_produk' => 'Yoke Tea 500ml',
            'harga' => 175000,
            'karton_per_kontainer' => 2000,
        ]);
    }

    public function test_admin_can_store_product_with_image(): void
    {
        $admin = $this->buatPengguna('Admin');
        $file = UploadedFile::fake()->image('tea.png', 200, 200);

        $this->actingAs($admin)->post(route('admin.produk.store'), [
            'kode_sku' => 'SKU-IMG-01',
            'nama_produk' => 'Yoke Green Tea 330ml',
            'harga' => 180000,
            'gambar_produk' => $file,
        ])->assertRedirect(route('admin.produk'))
            ->assertSessionHas('success');

        $produk = Produk::query()->where('kode_sku', 'SKU-IMG-01')->firstOrFail();
        $this->assertNotNull($produk->gambar_produk);
        $this->assertFileExists(public_path($produk->gambar_produk));
        $this->assertStringContainsString('sku_SKU-IMG-01_', $produk->gambar_produk);

        // Cleanup created test file
        if (file_exists(public_path($produk->gambar_produk))) {
            @unlink(public_path($produk->gambar_produk));
        }
    }

    public function test_new_user_creation_saves_the_account_and_activity_log(): void
    {
        $admin = $this->buatPengguna('Admin');
        $company = Distributor::factory()->create();

        $this->actingAs($admin)->post(route('admin.pengguna.store'), [
            'nama' => 'Distributor Baru',
            'email' => 'distributor-baru@example.test',
            'peran' => 'Distributor',
            'id_distributor' => $company->id_distributor,
            'kata_sandi' => 'Rahasia123',
        ])->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('success');

        $user = Pengguna::query()->where('email', 'distributor-baru@example.test')->firstOrFail();
        $this->assertSame($company->id_distributor, $user->id_distributor);
        $this->assertTrue(Hash::check('Rahasia123', $user->kata_sandi));
        $this->assertDatabaseHas('log_aktivitas', [
            'id_pengguna' => $admin->id_pengguna,
            'modul' => 'Kelola Pengguna',
            'aksi' => 'Tambah',
        ]);
    }

    public function test_admin_can_edit_the_same_distributor_account_without_changing_its_identity(): void
    {
        $admin = $this->buatPengguna('Admin');
        $company = Distributor::factory()->create();
        $account = $this->buatPengguna('Distributor', [
            'nama' => 'Pemegang Lama',
            'email' => 'pemegang-lama@example.test',
            'id_distributor' => $company->id_distributor,
        ]);
        $activity = LogAktivitas::factory()->create([
            'id_pengguna' => $account->id_pengguna,
        ]);

        $this->actingAs($admin)->get(route('admin.pengguna.edit', $account))
            ->assertOk()
            ->assertSee('Edit Pengguna')
            ->assertSee($company->nama)
            ->assertSee('Edit data pemegang yang sama');

        $this->put(route('admin.pengguna.update', $account), [
            'mode' => 'edit',
            'nama' => 'Pemegang Sama',
            'email' => 'pemegang-sama@example.test',
        ])->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('success');

        $account->refresh();
        $this->assertSame('Pemegang Sama', $account->nama);
        $this->assertSame('pemegang-sama@example.test', $account->email);
        $this->assertSame($company->id_distributor, $account->id_distributor);
        $this->assertTrue($account->status_aktif);
        $this->assertDatabaseHas('log_aktivitas', [
            'id_log' => $activity->id_log,
            'id_pengguna' => $account->id_pengguna,
        ]);
        $this->assertSame(1, Pengguna::query()->where('id_distributor', $company->id_distributor)->count());
    }

    public function test_distributor_replacement_archives_old_identity_and_creates_new_account(): void
    {
        $admin = $this->buatPengguna('Admin');
        $company = Distributor::factory()->create();
        $oldAccount = $this->buatPengguna('Distributor', [
            'id_distributor' => $company->id_distributor,
        ]);
        $oldActivity = LogAktivitas::factory()->create([
            'id_pengguna' => $oldAccount->id_pengguna,
        ]);

        $this->actingAs($admin)->get(route('admin.pengguna.edit', $oldAccount))
            ->assertOk()
            ->assertSee('Edit Pengguna')
            ->assertSee($company->nama)
            ->assertSee('Ganti pemegang (orang baru)');

        $this->actingAs($admin)->put(route('admin.pengguna.update', $oldAccount), [
            'mode' => 'ganti_pemegang',
            'nama' => 'Pemegang Baru',
            'email' => 'pemegang-baru@example.test',
            'kata_sandi' => 'PasswordBaru123',
            'kata_sandi_confirmation' => 'PasswordBaru123',
        ])->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('success');

        $oldAccount->refresh();
        $newAccount = Pengguna::query()->where('email', 'pemegang-baru@example.test')->firstOrFail();

        $this->assertFalse($oldAccount->status_aktif);
        $this->assertNull($oldAccount->id_distributor);
        $this->assertModelExists($oldAccount);
        $this->assertSame($company->id_distributor, $newAccount->id_distributor);
        $this->assertTrue($newAccount->status_aktif);
        $this->assertTrue(Hash::check('PasswordBaru123', $newAccount->kata_sandi));
        $this->assertDatabaseHas('log_aktivitas', [
            'id_log' => $oldActivity->id_log,
            'id_pengguna' => $oldAccount->id_pengguna,
        ]);
        $this->assertDatabaseHas('log_aktivitas', [
            'id_pengguna' => $admin->id_pengguna,
            'modul' => 'Kelola Pengguna',
            'aksi' => 'Ganti Akun',
        ]);

        $this->get(route('admin.pengguna'))
            ->assertOk()
            ->assertSee('Arsip')
            ->assertDontSee(route('admin.pengguna.edit', $oldAccount))
            ->assertDontSee(route('admin.pengguna.toggle', $oldAccount))
            ->assertDontSee(route('admin.pengguna.delete', $oldAccount));

        $this->from(route('admin.pengguna'))->post(route('admin.pengguna.toggle', $oldAccount))
            ->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('error', 'Akun distributor yang sudah diarsipkan tidak dapat diaktifkan kembali. Buat akun baru untuk pemegang berikutnya.');
        $this->assertFalse($oldAccount->fresh()->status_aktif);

        $this->delete(route('admin.pengguna.delete', $oldAccount))
            ->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('error');
        $this->assertModelExists($oldAccount);
    }

    public function test_non_distributor_account_cannot_be_replaced(): void
    {
        $admin = $this->buatPengguna('Admin');
        $target = $this->buatPengguna('SAM');

        $this->actingAs($admin)->put(route('admin.pengguna.update', $target), [
            'mode' => 'ganti_pemegang',
            'nama' => 'Pengguna Baru',
            'email' => 'pengguna-baru@example.test',
            'kata_sandi' => 'PasswordBaru123',
            'kata_sandi_confirmation' => 'PasswordBaru123',
        ])
            ->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('error', 'Akun ini tidak dapat diperbarui dengan pilihan tersebut.');

        $this->assertModelExists($target);
        $this->assertDatabaseMissing('pengguna', ['email' => 'pengguna-baru@example.test']);
    }

    public function test_replacement_validation_failure_leaves_the_existing_account_unchanged(): void
    {
        $admin = $this->buatPengguna('Admin');
        $company = Distributor::factory()->create();
        $oldAccount = $this->buatPengguna('Distributor', [
            'id_distributor' => $company->id_distributor,
        ]);

        $this->from(route('admin.pengguna.edit', $oldAccount))
            ->actingAs($admin)
            ->put(route('admin.pengguna.update', $oldAccount), [
                'mode' => 'ganti_pemegang',
                'nama' => 'Pemegang Baru',
                'email' => $admin->email,
                'kata_sandi' => 'PasswordBaru123',
                'kata_sandi_confirmation' => 'PasswordBaru123',
            ])->assertRedirect(route('admin.pengguna.edit', $oldAccount))
            ->assertSessionHasErrors('email');

        $oldAccount->refresh();
        $this->assertTrue($oldAccount->status_aktif);
        $this->assertSame($company->id_distributor, $oldAccount->id_distributor);
        $this->assertDatabaseMissing('pengguna', ['nama' => 'Pemegang Baru']);
    }

    public function test_deactivated_user_session_is_revoked_on_the_next_authenticated_request(): void
    {
        $company = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', [
            'id_distributor' => $company->id_distributor,
            'status_aktif' => false,
        ]);

        $this->actingAs($user)->get(route('e-po.distributor.hitung-forecast'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Akun Anda telah dinonaktifkan. Hubungi administrator.',
            ]);
    }

    public function test_administrator_cannot_deactivate_the_account_in_use(): void
    {
        $admin = $this->buatPengguna('Admin');

        $this->from(route('admin.pengguna'))->actingAs($admin)
            ->post(route('admin.pengguna.toggle', $admin))
            ->assertRedirect(route('admin.pengguna'))
            ->assertSessionHas('error', 'Anda tidak dapat menonaktifkan akun administrator yang sedang digunakan.');

        $this->assertTrue($admin->fresh()->status_aktif);
    }

    public function test_new_distributor_requires_and_stores_mou_number(): void
    {
        $admin = $this->buatPengguna('Admin');
        $data = ['nama' => 'PT Distributor Baru', 'kontak' => 'Budi Santoso', 'telepon' => '08123456789', 'wilayah' => 'Sumbar'];

        $this->actingAs($admin)->post(route('admin.distributor.store'), $data)->assertSessionHasErrors('nomor_mou');
        $this->assertDatabaseMissing('distributor', ['nama' => 'PT Distributor Baru']);

        $this->actingAs($admin)->post(route('admin.distributor.store'), $data + ['nomor_mou' => ' MOU-2026/010 '])
            ->assertRedirect(route('admin.distributor'))->assertSessionHas('success');
        $this->assertDatabaseHas('distributor', ['nama' => 'PT Distributor Baru', 'nomor_mou' => 'MOU-2026/010', 'status_aktif' => true]);
    }

    public function test_admin_can_update_distributor_data(): void
    {
        $admin = $this->buatPengguna('Admin');
        $distributor = Distributor::factory()->create([
            'nama' => 'PT Distributor Lama',
            'kontak' => 'Kontak Lama',
            'status_aktif' => true,
        ]);

        $this->actingAs($admin)->put(route('admin.distributor.update', $distributor), [
            'nama' => 'PT Distributor Baru Terupdate',
            'kontak' => 'Budi Santoso',
            'telepon' => '08123456789',
            'wilayah' => 'Riau',
            'alamat_gudang' => 'Jl. Sudirman No. 123',
            'nomor_mou' => 'MOU-2026/001',
            'status_aktif' => 0,
        ])->assertRedirect(route('admin.distributor'))
            ->assertSessionHas('success');

        $distributor->refresh();
        $this->assertSame('PT Distributor Baru Terupdate', $distributor->nama);
        $this->assertStringContainsString('Budi Santoso', $distributor->kontak);
        $this->assertStringContainsString('08123456789', $distributor->kontak);
        $this->assertSame('Riau', $distributor->wilayah->nama_wilayah);
        $this->assertSame('Jl. Sudirman No. 123', $distributor->alamat_gudang);
        $this->assertSame('MOU-2026/001', $distributor->nomor_mou);
        $this->assertFalse($distributor->status_aktif);

        $this->assertDatabaseHas('log_aktivitas', [
            'id_pengguna' => $admin->id_pengguna,
            'modul' => 'Master Distributor',
            'aksi' => 'Ubah',
        ]);
    }

    public function test_non_admin_cannot_update_distributor(): void
    {
        $distributorUser = $this->buatPengguna('Distributor');
        $distributor = Distributor::factory()->create();

        $this->actingAs($distributorUser)->put(route('admin.distributor.update', $distributor), [
            'nama' => 'Hack Nama',
            'kontak' => 'Hack Kontak',
            'wilayah' => 'Riau',
        ])->assertForbidden();
    }

    public function test_fiscal_year_uses_semester_seasonal_and_reguler_latest_estimate_phases(): void
    {
        $fy = TahunFiskal::factory()->create([
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2027-09-30',
            'status' => TahunFiskal::STATUS_AKTIF,
        ]);

        $s1 = $fy->semesterSatuRentang();
        $s2 = $fy->semesterDuaRentang();
        $this->assertSame('2026-10-01', $s1['mulai']->toDateString());
        $this->assertSame('2027-03-31', $s1['selesai']->toDateString());
        $this->assertSame('2027-04-01', $s2['mulai']->toDateString());
        $this->assertSame('2027-09-30', $s2['selesai']->toDateString());

        $desember = TahunFiskal::faseUntukTanggal(CarbonImmutable::parse('2026-12-01'));
        $this->assertSame(1, $desember['semester']);
        $this->assertSame('seasonal', $desember['kode']);
        $this->assertStringContainsString('80% – 90%', $desember['porsi_target']);

        $mei = TahunFiskal::faseUntukTanggal(CarbonImmutable::parse('2027-05-01'));
        $this->assertSame(2, $mei['semester']);
        $this->assertSame('reguler', $mei['kode']);
        $this->assertStringContainsString('10% – 20%', $mei['porsi_target']);
    }

    public function test_admin_tahun_fiskal_enforces_rules_and_displays_semester_breakdown(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00'));

        try {
            $admin = $this->buatPengguna('Admin');
            $distributor = Distributor::factory()->create();
            $produk = Produk::factory()->create();

            $fyLama = TahunFiskal::factory()->create([
                'tanggal_mulai' => '2025-10-01',
                'tanggal_selesai' => '2026-09-30',
                'status' => TahunFiskal::STATUS_AKTIF,
            ]);
            $forecastLama = Forecast::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_tahun_fiskal' => $fyLama->id_tahun_fiskal,
                'periode' => '2025-11-01',
                'status' => 'Disetujui',
            ]);
            DetailForecast::factory()->create([
                'id_forecast' => $forecastLama->id_forecast,
                'id_produk' => $produk->id_produk,
                'jumlah_karton' => 9000,
                'jumlah_disetujui' => 9000,
            ]);
            $poBerjalan = PurchaseOrder::factory()->create([
                'id_forecast' => $forecastLama->id_forecast,
                'status' => 'Diajukan',
            ]);

            $this->actingAs($admin)->get(route('admin.tahun-fiskal'))
                ->assertOk()
                ->assertSee('Semester 1')
                ->assertSee('Seasonal Time')
                ->assertSee('Semester 2')
                ->assertSee('Latest Estimate');

            // Simpan periode berjalan 2026/2027 sebagai Draf dan periode masa depan 2027/2028 sebagai Draf
            $this->post(route('admin.tahun-fiskal.store'), ['tahun_mulai' => 2026])
                ->assertRedirect(route('admin.tahun-fiskal'))
                ->assertSessionHas('success');
            $this->post(route('admin.tahun-fiskal.store'), ['tahun_mulai' => 2027])
                ->assertRedirect(route('admin.tahun-fiskal'))
                ->assertSessionHas('success');

            // Duplikat tahun mulai ditolak
            $this->from(route('admin.tahun-fiskal'))
                ->post(route('admin.tahun-fiskal.store'), ['tahun_mulai' => 2026])
                ->assertRedirect(route('admin.tahun-fiskal'))
                ->assertSessionHas('error');

            $fy2026 = TahunFiskal::query()->whereDate('tanggal_mulai', '2026-10-01')->firstOrFail();
            $fy2027 = TahunFiskal::query()->whereDate('tanggal_mulai', '2027-10-01')->firstOrFail();

            // Periode masa depan (2027/2028) belum bisa diaktifkan sebelum tanggal mulainya
            $this->from(route('admin.tahun-fiskal'))
                ->post(route('admin.tahun-fiskal.activate', $fy2027))
                ->assertRedirect(route('admin.tahun-fiskal'))
                ->assertSessionHas('error');
            $this->assertSame(TahunFiskal::STATUS_DRAF, $fy2027->fresh()->status);

            // Periode 2026/2027 sudah masuk tanggal mulai -> dapat diaktifkan, menutup FY lama tanpa mengubah status PO berjalan
            $this->from(route('admin.tahun-fiskal'))
                ->post(route('admin.tahun-fiskal.activate', $fy2026))
                ->assertRedirect(route('admin.tahun-fiskal'))
                ->assertSessionHas('success');
            $this->assertSame(TahunFiskal::STATUS_AKTIF, $fy2026->fresh()->status);
            $this->assertSame(TahunFiskal::STATUS_SELESAI, $fyLama->fresh()->status);
            $this->assertSame('Diajukan', $poBerjalan->fresh()->status);

            // FY yang sudah dipakai forecast tidak boleh dihapus, sedangkan draf 2027/2028 yang kosong boleh dihapus
            $this->from(route('admin.tahun-fiskal'))
                ->delete(route('admin.tahun-fiskal.delete', $fy2026))
                ->assertSessionHas('error');
            $this->delete(route('admin.tahun-fiskal.delete', $fy2027))
                ->assertSessionHas('success');
            $this->assertModelMissing($fy2027);
        } finally {
            $this->travelBack();
        }
    }

    public function test_admin_target_tahunan_and_dynamic_latest_estimate_use_actual_sales_and_handle_achieved_target(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-06-10 10:00:00'));

        try {
            $admin = $this->buatPengguna('Admin');
            $distributor = Distributor::factory()->create();
            $produk = Produk::factory()->create();

            // Buat periode aktif 2026/2027 dengan target tahunan 100.000 karton (acuan seasonal 85%)
            $this->actingAs($admin)->post(route('admin.tahun-fiskal.store'), [
                'tahun_mulai' => 2026,
                'target_tahunan' => 100000,
                'persen_seasonal' => 85,
            ])->assertRedirect(route('admin.tahun-fiskal'));

            $fy = TahunFiskal::query()->whereDate('tanggal_mulai', '2026-10-01')->firstOrFail();
            $this->post(route('admin.tahun-fiskal.activate', $fy))->assertSessionHas('success');

            // Realisasi aktual Semester 1 (Okt 2026 - Mar 2027): 90.000 karton (90% dari target)
            SellOut::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_produk' => $produk->id_produk,
                'tanggal' => '2026-12-15',
                'jumlah' => 90000,
            ]);
            // Perkembangan realisasi bulanan di Semester 2 yang sudah lewat: April 2.000 & Mei 3.000
            SellOut::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_produk' => $produk->id_produk,
                'tanggal' => '2027-04-20',
                'jumlah' => 2000,
            ]);
            SellOut::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_produk' => $produk->id_produk,
                'tanggal' => '2027-05-20',
                'jumlah' => 3000,
            ]);

            $service = app(TahunFiskalService::class);
            $ringkasan = $service->ringkasanSemester($fy->fresh(), null, CarbonImmutable::parse('2027-06-01'));
            $plan = $ringkasan['perencanaan'];

            $this->assertSame(100000, $plan['target_tahunan']);
            $this->assertSame(90000, $plan['realisasi_s1']);
            $this->assertSame(10000, $plan['sisa_target_setelah_s1']);
            $this->assertSame(5000, $plan['sisa_target_terkini']);
            $this->assertFalse($plan['target_tahunan_tercapai']);
            $this->assertSame(4, $plan['jumlah_bulan_tersisa_s2']);

            // Sisa 5.000 terdistribusi rata ke Jun, Jul, Agu, Sep (1.250/bulan)
            $bulanMap = collect($plan['bulan_semester_2'])->keyBy('periode');
            $this->assertSame('selesai', $bulanMap['2027-04']['status']);
            $this->assertSame('selesai', $bulanMap['2027-05']['status']);
            $this->assertSame(1250, $bulanMap['2027-06']['estimasi_le']);
            $this->assertSame(1250, $bulanMap['2027-09']['estimasi_le']);

            // Tambahkan penjualan aktual bulan Juni (2.000 karton) -> estimasi sisa bulan ikut diperbarui dinamis
            SellOut::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_produk' => $produk->id_produk,
                'tanggal' => '2027-06-08',
                'jumlah' => 2000,
            ]);

            $ringkasanTerbaru = $service->ringkasanSemester($fy->fresh(), null, CarbonImmutable::parse('2027-06-01'));
            $planTerbaru = $ringkasanTerbaru['perencanaan'];
            $bulanMapTerbaru = collect($planTerbaru['bulan_semester_2'])->keyBy('periode');
            $this->assertSame(3000, $planTerbaru['sisa_target_terkini']);
            $this->assertSame(0, $bulanMapTerbaru['2027-06']['estimasi_le']);
            $this->assertSame(1000, $bulanMapTerbaru['2027-07']['estimasi_le']);
            $this->assertSame(1000, $bulanMapTerbaru['2027-09']['estimasi_le']);

            // Perbarui target menjadi 85.000 sehingga realisasi S1 (90.000) sudah melampaui target tahunan -> mode Buffer Stock
            $this->put(route('admin.tahun-fiskal.update-target', $fy), [
                'target_tahunan' => 85000,
                'persen_seasonal' => 88,
            ])->assertRedirect();

            $this->assertDatabaseHas('log_aktivitas', [
                'id_pengguna' => $admin->id_pengguna,
                'modul' => 'Tahun Fiskal',
                'aksi' => 'Perbarui Target',
            ]);

            $this->get(route('admin.tahun-fiskal', ['acuan' => '2027-06']))
                ->assertOk()
                ->assertSee('Target Penjualan Tahunan Sudah Tercapai pada Semester 1 (Seasonal Time)!')
                ->assertSee('Buffer Stock');

            // Tahun fiskal berstatus Selesai tidak dapat diubah targetnya
            $fy->update(['status' => TahunFiskal::STATUS_SELESAI]);
            $this->from(route('admin.tahun-fiskal'))
                ->put(route('admin.tahun-fiskal.update-target', $fy), ['target_tahunan' => 95000])
                ->assertSessionHas('error');
            $this->assertSame(85000, $fy->fresh()->target_tahunan);
        } finally {
            $this->travelBack();
        }
    }

    public function test_admin_fiscal_year_api_validates_target_and_immutability_rules(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00'));

        try {
            $admin = $this->buatPengguna('Admin');
            $distributor = Distributor::factory()->create();

            $this->actingAs($admin)->postJson('/api/v1/admin/fiscal-years', [
                'tanggal_mulai' => '2026-10-01',
                'tanggal_selesai' => '2027-09-30',
                'status' => TahunFiskal::STATUS_AKTIF,
                'target_tahunan' => 120000,
                'persen_seasonal' => 85,
            ])->assertCreated()
                ->assertJsonPath('data.target_tahunan', 120000)
                ->assertJsonPath('data.persen_seasonal', 85);

            $fy = TahunFiskal::query()->firstOrFail();

            $this->getJson('/api/v1/admin/fiscal-years')
                ->assertOk()
                ->assertJsonPath('data.0.target_tahunan', 120000)
                ->assertJsonPath('data.0.semester_1_mulai', '2026-10-01')
                ->assertJsonPath('data.0.semester_2_selesai', '2027-09-30');

            // Setelah dipakai forecast, tanggal mulai/selesai tidak boleh digeser
            Forecast::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_tahun_fiskal' => $fy->id_tahun_fiskal,
                'periode' => '2026-11-01',
                'status' => 'Draft',
            ]);

            $this->patchJson("/api/v1/admin/fiscal-years/{$fy->id_tahun_fiskal}", [
                'tanggal_mulai' => '2026-10-02',
            ])->assertUnprocessable();

            // Target masih bisa diperbarui selama belum Selesai
            $this->patchJson("/api/v1/admin/fiscal-years/{$fy->id_tahun_fiskal}", [
                'target_tahunan' => 130000,
            ])->assertOk()
                ->assertJsonPath('data.target_tahunan', 130000);

            // Periode Selesai terkunci
            $fy->update(['status' => TahunFiskal::STATUS_SELESAI]);
            $this->patchJson("/api/v1/admin/fiscal-years/{$fy->id_tahun_fiskal}", [
                'target_tahunan' => 140000,
            ])->assertUnprocessable();
        } finally {
            $this->travelBack();
        }
    }

    public function test_unified_password_policy_is_enforced_across_admin_profile_and_api_endpoints(): void
    {
        $admin = $this->buatPengguna('Admin');
        $samRole = Peran::factory()->create(['nama_peran' => 'SAM']);

        // 1. Admin tambah pengguna: sandi lemah ditolak, kosong pakai default kuat
        $this->from(route('admin.pengguna'))
            ->actingAs($admin)
            ->post(route('admin.pengguna.store'), [
                'nama' => 'User Lemah',
                'email' => 'lemah@example.test',
                'peran' => 'SAM',
                'kata_sandi' => 'lemah12',
            ])->assertSessionHasErrors('kata_sandi');

        $this->post(route('admin.pengguna.store'), [
            'nama' => 'User Default',
            'email' => 'default@example.test',
            'peran' => 'SAM',
        ])->assertRedirect(route('admin.pengguna'));

        $defaultUser = Pengguna::query()->where('email', 'default@example.test')->firstOrFail();
        $this->assertTrue(Hash::check(PasswordPolicy::DEFAULT_USER_PASSWORD, $defaultUser->kata_sandi));

        // 2. Profil pengguna: sandi lemah ditolak, sandi sesuai kebijakan diterima
        $this->from(route('admin.ringkasan'))
            ->post(route('profil.update'), [
                'nama' => $admin->nama,
                'kata_sandi' => 'abcd1234',
                'kata_sandi_confirmation' => 'abcd1234',
            ])->assertSessionHasErrors('kata_sandi');

        $this->post(route('profil.update'), [
            'nama' => $admin->nama,
            'kata_sandi' => 'ProfilKuat2026',
            'kata_sandi_confirmation' => 'ProfilKuat2026',
        ])->assertSessionHas('success');
        $this->assertTrue(Hash::check('ProfilKuat2026', $admin->fresh()->kata_sandi));

        // 3. API Admin users: mengikuti kebijakan yang sama (8+ karakter, huruf besar/kecil, angka)
        $this->postJson('/api/v1/admin/users', [
            'nama' => 'Api Lemah',
            'email' => 'apilemah@example.test',
            'kata_sandi' => 'semuakecil123',
            'id_peran' => $samRole->id_peran,
        ])->assertUnprocessable()->assertJsonValidationErrors('kata_sandi');

        $this->postJson('/api/v1/admin/users', [
            'nama' => 'Api Kuat',
            'email' => 'apikuat@example.test',
            'kata_sandi' => 'ApiKuat1',
            'id_peran' => $samRole->id_peran,
        ])->assertCreated();
    }

    public function test_all_admin_pages_render_with_shared_app_layout_and_sidebar(): void
    {
        $admin = $this->buatPengguna('Admin');
        $samUser = $this->buatPengguna('SAM');

        $pages = [
            route('admin.ringkasan'),
            route('admin.pengguna'),
            route('admin.pengguna.edit', $samUser),
            route('admin.distributor'),
            route('admin.produk'),
            route('admin.tahun-fiskal'),
            route('admin.log-aktivitas'),
        ];

        $this->actingAs($admin);

        foreach ($pages as $url) {
            $response = $this->get($url);

            $response->assertOk()
                ->assertSee('id="app-sidebar"', false)
                ->assertSee('Portal Admin', false)
                ->assertSee('Pengguna & Hak Akses', false)
                ->assertSee('Data Distributor', false)
                ->assertSee('Data Produk (SKU)', false)
                ->assertSee('Periode Tahun Fiskal', false)
                ->assertSee('Log Aktivitas', false)
                ->assertDontSee('Operasional Distributor')
                ->assertDontSee('Operasional Logistik')
                ->assertDontSee('Hitung Bersama & Stock Take', false)
                ->assertDontSee('Pelaporan & Stok', false);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function buatPengguna(string $namaPeran, array $attributes = []): Pengguna
    {
        $role = Peran::factory()->create(['nama_peran' => $namaPeran]);

        return Pengguna::factory()->create([
            'id_peran' => $role->id_peran,
            ...$attributes,
        ]);
    }
}
