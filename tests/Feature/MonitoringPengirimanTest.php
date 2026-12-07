<?php

namespace Tests\Feature;

use App\Models\DetailPengiriman;
use App\Models\DetailPo;
use App\Models\Distributor;
use App\Models\Forecast;
use App\Models\MilestonePengiriman;
use App\Models\Pengguna;
use App\Models\Pengiriman;
use App\Models\Peran;
use App\Models\PurchaseOrder;
use App\Models\Wilayah;
use Illuminate\Support\Str;
use Tests\Concerns\MembangunSkemaYoke;
use Tests\TestCase;

class MonitoringPengirimanTest extends TestCase
{
    use MembangunSkemaYoke;

    protected Wilayah $wilayah;

    protected Distributor $distributor;

    protected Pengguna $userDistributor;

    protected Pengguna $userLogistik;

    protected Pengguna $userSam;

    protected PurchaseOrder $po;

    protected Pengiriman $pengiriman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->bangunSkemaYoke();

        $this->wilayah = Wilayah::factory()->create(['nama_wilayah' => 'Sumatera Barat']);
        $this->distributor = Distributor::factory()->create([
            'nama' => 'PT Minang Niaga Jaya',
            'id_wilayah' => $this->wilayah->id_wilayah,
        ]);

        $peranDistributor = Peran::firstOrCreate(['nama_peran' => 'Distributor']);
        $peranLogistik = Peran::firstOrCreate(['nama_peran' => 'Logistik Pusat']);
        $peranSam = Peran::firstOrCreate(['nama_peran' => 'SAM']);

        $this->userDistributor = Pengguna::factory()->create([
            'nama' => 'Fajar Distributor',
            'email' => 'distributor@yoke.test',
            'id_peran' => $peranDistributor->id_peran,
            'id_distributor' => $this->distributor->id_distributor,
            'status_aktif' => true,
        ]);

        $this->userLogistik = Pengguna::factory()->create([
            'nama' => 'Budi Logistik',
            'email' => 'logistik@yoke.test',
            'id_peran' => $peranLogistik->id_peran,
            'status_aktif' => true,
        ]);

        $this->userSam = Pengguna::factory()->create([
            'nama' => 'Dedi SAM',
            'email' => 'sam@yoke.test',
            'id_peran' => $peranSam->id_peran,
            'status_aktif' => true,
        ]);

        $forecast = Forecast::factory()->create([
            'id_distributor' => $this->distributor->id_distributor,
            'periode' => '2026-12-01',
            'status' => 'Disetujui',
        ]);

        $this->po = PurchaseOrder::factory()->create([
            'id_forecast' => $forecast->id_forecast,
            'nomor_po' => 'PO-YFI-2026-0041',
            'status' => 'Disetujui',
        ]);

        $this->pengiriman = Pengiriman::factory()->create([
            'id_po' => $this->po->id_po,
            'nomor_kontainer' => 'CNTR-2026-001',
            'status' => 'Dalam Perjalanan',
            'eta_awal' => '2026-12-01',
            'eta_terkini' => '2026-12-01',
        ]);

        MilestonePengiriman::create([
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'urutan' => 1,
            'nama_tahap' => 'Booking Dikonfirmasi',
            'tanggal_pembaruan' => now(),
            'keterangan' => 'Booking kontainer terkonfirmasi',
        ]);
    }

    protected function tearDown(): void
    {
        $this->bongkarSkemaYoke();
        parent::tearDown();
    }

    public function test_monitoring_dashboard_renders_for_distributor(): void
    {
        $response = $this->actingAs($this->userDistributor)->get('/monitoring');

        $response->assertOk()
            ->assertSee('Monitoring Pengiriman')
            ->assertSee('Ringkasan Status Pengiriman')
            ->assertSee('Daftar Kontainer Aktif');
    }

    public function test_monitoring_dashboard_escapes_untrusted_destination_names_in_delay_alerts(): void
    {
        $payload = '<img src=x onerror=alert(1)>';
        $this->wilayah->update(['nama_wilayah' => $payload]);
        $this->pengiriman->update([
            'eta_awal' => '2000-01-01',
            'eta_terkini' => '2000-01-01',
        ]);

        $html = $this->actingAs($this->userDistributor)->get('/monitoring')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString($payload, $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_monitoring_dashboard_renders_for_logistik(): void
    {
        $response = $this->actingAs($this->userLogistik)->get('/monitoring');

        $response->assertOk()
            ->assertSee('Monitoring Pengiriman')
            ->assertSee('Update Status Kontainer')
            ->assertSee('Input Pengiriman Baru')
            ->assertSee('Input Pengiriman Kontainer Baru');
    }

    public function test_logistik_can_store_new_shipment(): void
    {
        $uniqueContainer = 'CNTR-TEST-'.uniqid();
        $poBaru = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'nomor_po' => 'PO-YFI-2026-9001',
            'status' => 'Disetujui',
            'tanggal_disetujui' => '2026-11-15 10:00:00',
        ]);
        $detailPo = DetailPo::factory()->create(['id_po' => $poBaru->id_po, 'jumlah_karton' => 2000]);

        $response = $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $poBaru->id_po,
            'nomor_kontainer' => $uniqueContainer,
            'nama_vessel' => 'MV Test Vessel V.1',
            'eta_awal' => '2026-12-05',
            'eta_terkini' => '2026-12-05',
            'status' => 'Menunggu Muat',
            'keterangan' => 'Test pendaftaran pengiriman baru',
        ]);

        $response->assertRedirect('/monitoring?role=logistik');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pengiriman', [
            'id_po' => $poBaru->id_po,
            'nomor_kontainer' => $uniqueContainer,
            'status' => 'Menunggu Muat',
        ]);

        $this->assertDatabaseHas('milestone_pengiriman', [
            'nama_tahap' => 'Booking Dikonfirmasi',
            'urutan' => 1,
        ]);
        $this->assertDatabaseHas('detail_pengiriman', [
            'id_detail_po' => $detailPo->id_detail_po,
            'jumlah_dikirim' => 2000,
        ]);

        // Setelah semua karton PO didaftarkan, PO baru tidak boleh muncul lagi di pilihan dropdown input pengiriman
        $dashboardHtml = $this->actingAs($this->userLogistik)->get('/monitoring')->assertOk()->getContent();
        $this->assertStringContainsString('Seluruh E-PO yang disetujui sudah habis dikirim ke kontainer.', $dashboardHtml);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*name="id_po"[^>]*>.*?'.preg_quote($poBaru->nomor_po, '/').'.*?<\/select>/s', $dashboardHtml);
    }

    public function test_logistik_can_split_multi_container_po_and_hides_po_when_remaining_is_zero(): void
    {
        // 1. PO 4.000 karton (2 kontainer @ 2.000 karton)
        $poBesar = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'nomor_po' => 'PO-BESAR-4000',
            'status' => 'Disetujui',
        ]);
        $detailPoBesar = DetailPo::factory()->create(['id_po' => $poBesar->id_po, 'jumlah_karton' => 4000]);

        // Kirim kontainer ke-1 sebanyak 2.000 karton
        $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $poBesar->id_po,
            'nomor_kontainer' => 'CNTR-SPLIT-01',
            'eta_awal' => '2026-12-05',
            'eta_terkini' => '2026-12-05',
            'status' => 'Menunggu Muat',
            'items' => [[
                'id_detail_po' => $detailPoBesar->id_detail_po,
                'jumlah_dikirim' => 2000,
            ]],
        ])->assertRedirect('/monitoring?role=logistik');

        // Karena sisa masih 2.000 karton, PO masih muncul di dropdown dengan sisa 2.000 karton
        $htmlAfterFirst = $this->actingAs($this->userLogistik)->get('/monitoring')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<select[^>]*name="id_po"[^>]*>.*?'.preg_quote($poBesar->nomor_po, '/').'.*?Sisa 2\.000 karton.*?<\/select>/s', $htmlAfterFirst);

        // Tidak boleh mengirim melebihi sisa (misal coba kirim 2.500 padahal sisa 2.000)
        $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $poBesar->id_po,
            'nomor_kontainer' => 'CNTR-OVER-01',
            'eta_awal' => '2026-12-06',
            'eta_terkini' => '2026-12-06',
            'status' => 'Menunggu Muat',
            'items' => [[
                'id_detail_po' => $detailPoBesar->id_detail_po,
                'jumlah_dikirim' => 2500,
            ]],
        ])->assertSessionHasErrors('items');

        // Kirim kontainer ke-2 untuk sisa 2.000 karton
        $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $poBesar->id_po,
            'nomor_kontainer' => 'CNTR-SPLIT-02',
            'eta_awal' => '2026-12-07',
            'eta_terkini' => '2026-12-07',
            'status' => 'Menunggu Muat',
            'items' => [[
                'id_detail_po' => $detailPoBesar->id_detail_po,
                'jumlah_dikirim' => 2000,
            ]],
        ])->assertRedirect('/monitoring?role=logistik');

        // Setelah sisa = 0, PO otomatis hilang dari dropdown dan ditolak bila diinput lagi
        $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $poBesar->id_po,
            'nomor_kontainer' => 'CNTR-SPLIT-03',
            'eta_awal' => '2026-12-08',
            'eta_terkini' => '2026-12-08',
            'status' => 'Menunggu Muat',
        ])->assertSessionHasErrors('id_po');

        // 2. PO yang sudah habis dikirim & berstatus Selesai juga tidak muncul di dropdown dan ditolak
        $poSelesai = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'nomor_po' => 'PO-SELESAI-8888',
            'status' => 'Disetujui',
        ]);
        $detailSelesai = DetailPo::factory()->create(['id_po' => $poSelesai->id_po, 'jumlah_karton' => 2000]);
        $shipSelesai = Pengiriman::factory()->create([
            'id_po' => $poSelesai->id_po,
            'nomor_kontainer' => 'CNTR-DONE-888',
            'status' => 'Selesai',
            'eta_awal' => '2026-12-05',
            'eta_terkini' => '2026-12-05',
        ]);
        DetailPengiriman::factory()->create([
            'id_pengiriman' => $shipSelesai->id_pengiriman,
            'id_detail_po' => $detailSelesai->id_detail_po,
            'jumlah_dikirim' => 2000,
        ]);

        // Tambah 1 PO tersedia agar dropdown tetap ter-render untuk diverifikasi
        $poTersedia = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'nomor_po' => 'PO-TERSEDIA-7777',
            'status' => 'Disetujui',
        ]);
        DetailPo::factory()->create(['id_po' => $poTersedia->id_po, 'jumlah_karton' => 2000]);

        $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $poSelesai->id_po,
            'nomor_kontainer' => 'CNTR-DUPLIKAT-SELESAI',
            'eta_awal' => '2026-12-05',
            'eta_terkini' => '2026-12-05',
            'status' => 'Menunggu Muat',
        ])->assertSessionHasErrors('id_po');

        $dashboardHtml = $this->actingAs($this->userLogistik)->get('/monitoring')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<select[^>]*name="id_po"[^>]*>.*?'.preg_quote($poTersedia->nomor_po, '/').'.*?<\/select>/s', $dashboardHtml);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*name="id_po"[^>]*>.*?'.preg_quote($poBesar->nomor_po, '/').'.*?<\/select>/s', $dashboardHtml);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*name="id_po"[^>]*>.*?'.preg_quote($poSelesai->nomor_po, '/').'.*?<\/select>/s', $dashboardHtml);
    }

    public function test_logistik_cannot_register_a_shipment_for_an_unapproved_po(): void
    {
        $po = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'status' => 'Diajukan',
        ]);

        $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $po->id_po,
            'nomor_kontainer' => 'CNTR-PENDING-001',
            'eta_awal' => '2026-12-05',
            'eta_terkini' => '2026-12-05',
            'status' => 'Menunggu Muat',
        ])->assertSessionHasErrors('id_po');

        $this->assertDatabaseMissing('pengiriman', ['nomor_kontainer' => 'CNTR-PENDING-001']);
    }

    public function test_logistik_cannot_register_an_eta_outside_the_forecast_month(): void
    {
        $poBaru = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'status' => 'Disetujui',
        ]);
        DetailPo::factory()->create(['id_po' => $poBaru->id_po, 'jumlah_karton' => 500]);

        $this->actingAs($this->userLogistik)->post('/monitoring/store', [
            'id_po' => $poBaru->id_po,
            'nomor_kontainer' => 'CNTR-WRONG-MONTH-001',
            'eta_awal' => '2027-01-05',
            'eta_terkini' => '2027-01-05',
            'status' => 'Menunggu Muat',
        ])->assertSessionHasErrors('eta_awal');

        $this->assertDatabaseMissing('pengiriman', ['nomor_kontainer' => 'CNTR-WRONG-MONTH-001']);
    }

    public function test_distributor_cannot_register_a_shipment(): void
    {
        $this->actingAs($this->userDistributor)->post('/monitoring/store', [
            'id_po' => $this->po->id_po,
            'nomor_kontainer' => 'CNTR-DISTRIBUTOR-001',
            'eta_awal' => '2026-12-05',
            'eta_terkini' => '2026-12-05',
            'status' => 'Menunggu Muat',
        ])->assertForbidden();

        $this->assertDatabaseMissing('pengiriman', ['nomor_kontainer' => 'CNTR-DISTRIBUTOR-001']);
    }

    public function test_unauthenticated_request_cannot_impersonate_logistics_to_register_a_shipment(): void
    {
        $this->post('/monitoring/store?role=logistik', [
            'id_po' => $this->po->id_po,
            'nomor_kontainer' => 'CNTR-UNAUTHENTICATED-001',
            'eta_awal' => '2026-12-05',
            'eta_terkini' => '2026-12-05',
            'status' => 'Menunggu Muat',
        ])->assertRedirect();

        $this->assertDatabaseMissing('pengiriman', ['nomor_kontainer' => 'CNTR-UNAUTHENTICATED-001']);
    }

    public function test_api_rejects_an_initial_eta_outside_the_forecast_month(): void
    {
        $detailPo = DetailPo::factory()->create(['id_po' => $this->po->id_po, 'jumlah_karton' => 2000]);

        $this->actingAs($this->userLogistik)->postJson('/api/v1/shipments', [
            'id_po' => $this->po->id_po,
            'nomor_kontainer' => 'CNTR-API-WRONG-MONTH-001',
            'eta_awal' => '2027-01-05',
            'eta_terkini' => '2027-01-05',
            'items' => [[
                'id_detail_po' => $detailPo->id_detail_po,
                'jumlah_dikirim' => 1000,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('eta_awal');

        $this->assertDatabaseMissing('pengiriman', ['nomor_kontainer' => 'CNTR-API-WRONG-MONTH-001']);
    }

    public function test_monitoring_dashboard_renders_for_sam(): void
    {
        $response = $this->actingAs($this->userSam)->get('/monitoring');

        $response->assertOk()
            ->assertSee('Monitoring Pengiriman')
            ->assertSee('Lihat Detail');
    }

    public function test_monitoring_detail_renders_successfully(): void
    {
        $response = $this->actingAs($this->userDistributor)->get('/monitoring/detail/'.$this->pengiriman->id_pengiriman);

        $response->assertOk()
            ->assertSee('Detail Pengiriman Kontainer')
            ->assertSee('Timeline Milestone Perjalanan')
            ->assertSee('Daftar Barang dalam Kontainer');
    }

    public function test_monitoring_update_page_renders_for_logistik(): void
    {
        $response = $this->actingAs($this->userLogistik)->get('/monitoring/update/'.$this->pengiriman->id_pengiriman);

        $response->assertOk()
            ->assertSee('Pembaruan Status Pengiriman')
            ->assertSee('Progres Pengiriman')
            ->assertDontSee('name="nomor_invoice"', false)
            ->assertDontSee('name="nomor_do"', false)
            ->assertSee('Simpan Pembaruan Status');
    }

    public function test_monitoring_konfirmasi_page_renders_for_distributor(): void
    {
        $this->pengiriman->update(['status' => 'Sampai di Gudang']);
        $response = $this->actingAs($this->userDistributor)->get('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman);

        $response->assertOk()
            ->assertSee('Konfirmasi Penerimaan Barang')
            ->assertSee('Jumlah Penerimaan Aktual per Produk');
    }

    public function test_cannot_update_to_past_or_current_milestone(): void
    {
        // $this->pengiriman already has milestone 1: 'Booking Dikonfirmasi'
        $response = $this->actingAs($this->userLogistik)->post('/monitoring/milestone/'.$this->pengiriman->id_pengiriman, [
            'nama_tahap' => 'Booking Dikonfirmasi',
            'tanggal_pembaruan' => '2026-12-01',
        ]);

        $response->assertSessionHas('error', 'Tidak dapat memperbarui ke milestone yang sudah selesai atau sama dengan status saat ini.');
    }

    public function test_cannot_skip_milestone_sequence(): void
    {
        // Next should be 2 ('Muat di Pelabuhan Asal'), but try 4 ('Tiba di Pelabuhan Tujuan')
        $response = $this->actingAs($this->userLogistik)->post('/monitoring/milestone/'.$this->pengiriman->id_pengiriman, [
            'nama_tahap' => 'Tiba di Pelabuhan Tujuan',
            'tanggal_pembaruan' => '2026-12-01',
        ]);

        $response->assertSessionHas('error');
    }

    public function test_can_update_to_next_sequential_milestone(): void
    {
        $response = $this->actingAs($this->userLogistik)->post('/monitoring/milestone/'.$this->pengiriman->id_pengiriman, [
            'nama_tahap' => 'Muat di Pelabuhan Asal',
            'tanggal_pembaruan' => '2026-12-01',
            'nomor_invoice' => 'INV-YFI-2026-001',
            'nomor_do' => 'DO-YFI-2026-001',
        ]);

        $response->assertRedirect('/monitoring/detail/'.$this->pengiriman->id_pengiriman);
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('milestone_pengiriman', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'urutan' => 2,
            'nama_tahap' => 'Muat di Pelabuhan Asal',
        ]);
    }

    public function test_milestone_update_exceeding_eta_automatically_marks_shipment_as_terlambat(): void
    {
        // ETA awal/terkini = 2026-12-01, namun milestone 2 terjadi 2026-12-04 (lewat ETA)
        $response = $this->actingAs($this->userLogistik)->post('/monitoring/milestone/'.$this->pengiriman->id_pengiriman, [
            'nama_tahap' => 'Muat di Pelabuhan Asal',
            'tanggal_pembaruan' => '2026-12-04',
            'nomor_invoice' => 'INV-YFI-2026-LATE',
            'nomor_do' => 'DO-YFI-2026-LATE',
        ]);

        $response->assertRedirect('/monitoring/detail/'.$this->pengiriman->id_pengiriman);
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pengiriman', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'status' => 'Terlambat',
        ]);
    }

    public function test_milestone_update_exceeding_stage_sla_automatically_marks_shipment_as_terlambat(): void
    {
        // Buat pengiriman baru dengan ETA jauh (2026-12-28) agar belum lewat ETA,
        // namun milestone 1 tanggal 2026-12-01 dan milestone 2 tanggal 2026-12-09 (8 hari > SLA 5 hari)
        $poSla = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'status' => 'Disetujui',
        ]);
        $shipmentSla = Pengiriman::factory()->create([
            'id_po' => $poSla->id_po,
            'nomor_kontainer' => 'CNTR-SLA-CHECK-01',
            'status' => 'Menunggu Muat',
            'eta_awal' => '2026-12-28',
            'eta_terkini' => '2026-12-28',
        ]);
        MilestonePengiriman::create([
            'id_pengiriman' => $shipmentSla->id_pengiriman,
            'urutan' => 1,
            'nama_tahap' => 'Booking Dikonfirmasi',
            'tanggal_pembaruan' => '2026-12-01 08:00:00',
        ]);

        $response = $this->actingAs($this->userLogistik)->post('/monitoring/milestone/'.$shipmentSla->id_pengiriman, [
            'nama_tahap' => 'Muat di Pelabuhan Asal',
            'tanggal_pembaruan' => '2026-12-09',
            'nomor_invoice' => 'INV-SLA-01',
            'nomor_do' => 'DO-SLA-01',
        ]);

        $response->assertRedirect('/monitoring/detail/'.$shipmentSla->id_pengiriman);
        $this->assertDatabaseHas('pengiriman', [
            'id_pengiriman' => $shipmentSla->id_pengiriman,
            'status' => 'Terlambat',
        ]);
    }

    public function test_dashboard_detects_active_container_past_eta_or_stage_sla_as_terlambat_in_real_time(): void
    {
        // ETA sudah lewat hari ini namun status DB masih "Dalam Perjalanan"
        $poPast = PurchaseOrder::factory()->create([
            'id_forecast' => $this->po->id_forecast,
            'status' => 'Disetujui',
        ]);
        Pengiriman::factory()->create([
            'id_po' => $poPast->id_po,
            'nomor_kontainer' => 'CNTR-REALTIME-LATE',
            'status' => 'Dalam Perjalanan',
            'eta_awal' => now()->subDays(2)->toDateString(),
            'eta_terkini' => now()->subDays(2)->toDateString(),
        ]);

        $response = $this->actingAs($this->userLogistik)->get('/monitoring?status=Terlambat');
        $response->assertOk()
            ->assertSee('CNTR-REALTIME-LATE')
            ->assertSee('Terlambat');
    }

    public function test_distributor_only_sees_their_own_containers_and_no_distributor_filter(): void
    {
        // Buat distributor lain dengan kontainernya sendiri
        $distributorLain = Distributor::factory()->create([
            'nama' => 'PT Sumber Segar Distribusi',
            'id_wilayah' => $this->wilayah->id_wilayah,
        ]);
        $forecastLain = Forecast::factory()->create([
            'id_distributor' => $distributorLain->id_distributor,
            'status' => 'Disetujui',
        ]);
        $poLain = PurchaseOrder::factory()->create([
            'id_forecast' => $forecastLain->id_forecast,
            'nomor_po' => 'PO-OTHER-9999',
            'status' => 'Disetujui',
        ]);
        $pengirimanLain = Pengiriman::factory()->create([
            'id_po' => $poLain->id_po,
            'nomor_kontainer' => 'CNTR-OTHER-999',
            'status' => 'Dalam Perjalanan',
            'eta_awal' => '2026-12-01',
            'eta_terkini' => '2026-12-01',
        ]);

        $response = $this->actingAs($this->userDistributor)->get('/monitoring');

        $response->assertOk();
        // Distributor melihat kontainernya sendiri
        $response->assertSee($this->pengiriman->nomor_kontainer);
        // Distributor TIDAK melihat kontainer distributor lain
        $response->assertDontSee($pengirimanLain->nomor_kontainer);
        // Distributor TIDAK memiliki filter dropdown distributor
        $response->assertDontSee('name="distributor"', false);
    }

    public function test_logistik_cannot_update_milestone_to_selesai(): void
    {
        // Coba langsung update ke Selesai dari form Logistik
        $response = $this->actingAs($this->userLogistik)->post('/monitoring/milestone/'.$this->pengiriman->id_pengiriman, [
            'nama_tahap' => 'Selesai',
            'tanggal_pembaruan' => '2026-12-01',
        ]);

        $response->assertSessionHas('error', 'Pembaruan status Selesai hanya dapat dilakukan oleh Distributor melalui Formulir Konfirmasi Penerimaan Barang.');
    }

    public function test_distributor_can_confirm_receipt_and_milestone_selesai_is_automatically_completed(): void
    {
        // 1. Logistik update bertahap sampai tahap 6 (Barang Sudah Sampai)
        $stages = [
            2 => 'Muat di Pelabuhan Asal',
            3 => 'Dalam Perjalanan',
            4 => 'Tiba di Pelabuhan Tujuan',
            5 => 'Barang Diantar Jalur Darat',
            6 => 'Barang Sudah Sampai',
        ];

        foreach ($stages as $urutan => $namaTahap) {
            MilestonePengiriman::create([
                'id_pengiriman' => $this->pengiriman->id_pengiriman,
                'urutan' => $urutan,
                'nama_tahap' => $namaTahap,
                'tanggal_pembaruan' => now(),
                'keterangan' => "Update {$namaTahap}",
            ]);
        }
        $this->pengiriman->update(['status' => 'Sampai di Gudang']);
        $detailPo = DetailPo::factory()->create([
            'id_po' => $this->po->id_po,
            'jumlah_karton' => 100,
        ]);
        $detailPengiriman = DetailPengiriman::factory()->create([
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'id_detail_po' => $detailPo->id_detail_po,
            'jumlah_dikirim' => 100,
        ]);

        $items = [[
            'id_detail_pengiriman' => $detailPengiriman->id_detail_pengiriman,
            'jumlah_diterima' => 100,
            'jumlah_baik' => 100,
        ]];
        $this->actingAs($this->userDistributor)->post('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman, [
            'tanggal_pembaruan' => '2026-12-02',
            'items' => [[
                'id_detail_pengiriman' => $detailPengiriman->id_detail_pengiriman,
                'jumlah_diterima' => 101,
                'jumlah_baik' => 101,
            ]],
        ])->assertSessionHasErrors('items');
        $this->assertDatabaseMissing('penerimaan_barang', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
        ]);

        // 2. Distributor records partial quantities; the shipment remains open for later updates.
        $response = $this->actingAs($this->userDistributor)->post('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman, [
            'tanggal_pembaruan' => '2026-12-02',
            'items' => [[
                'id_detail_pengiriman' => $detailPengiriman->id_detail_pengiriman,
                'jumlah_diterima' => 50,
                'jumlah_baik' => 45,
            ]],
            'keterangan' => 'Penerimaan tahap pertama.',
        ]);

        $response->assertRedirect('/monitoring/detail/'.$this->pengiriman->id_pengiriman);
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('pengiriman', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'status' => 'Diterima Sebagian',
        ]);
        $this->assertDatabaseMissing('milestone_pengiriman', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'urutan' => 7,
        ]);
        $this->assertDatabaseHas('detail_penerimaan', [
            'id_detail_pengiriman' => $detailPengiriman->id_detail_pengiriman,
            'jumlah_diterima' => 50,
            'jumlah_baik' => 45,
            'kondisi' => 'Rusak Sebagian',
        ]);
        $this->actingAs($this->userDistributor)->get('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman)
            ->assertOk()->assertSee('value="50"', false);

        // 3. Cumulative full receipt closes the shipment without inserting a second receipt record.
        $response = $this->actingAs($this->userDistributor)->post('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman, [
            'tanggal_pembaruan' => '2026-12-02',
            'items' => $items,
            'keterangan' => 'Seluruh barang telah diterima.',
        ]);
        $response->assertRedirect('/monitoring/detail/'.$this->pengiriman->id_pengiriman);
        $response->assertSessionHas('success');
        $this->assertDatabaseCount('penerimaan_barang', 1);
        $this->assertDatabaseHas('detail_penerimaan', [
            'id_detail_pengiriman' => $detailPengiriman->id_detail_pengiriman,
            'jumlah_diterima' => 100,
            'jumlah_baik' => 100,
            'kondisi' => 'Diterima Baik',
        ]);

        // Pastikan milestone 7 (Selesai) hanya tercatat setelah semua karton diterima.
        $this->assertDatabaseHas('milestone_pengiriman', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'urutan' => 7,
            'nama_tahap' => 'Selesai',
        ]);

        // Pastikan penerimaan barang tercatat di tabel penerimaan_barang
        $this->assertDatabaseHas('penerimaan_barang', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
        ]);

        // Pastikan status pengiriman berubah menjadi Selesai
        $this->assertDatabaseHas('pengiriman', [
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'status' => 'Selesai',
        ]);

        // 4. Logistik melihat status pengiriman sudah selesai, tampil rekap penutupan BAST, dan tidak ada form update lagi
        $logistikUpdateView = $this->actingAs($this->userLogistik)->get('/monitoring/update/'.$this->pengiriman->id_pengiriman);
        $logistikUpdateView->assertOk()
            ->assertSee('Seluruh Tahapan Milestone Telah Selesai')
            ->assertSee('Tahapan Sudah Lengkap')
            ->assertSee('Rekapitulasi Penutupan Pengiriman')
            ->assertSee('Berita Acara Serah Terima')
            ->assertDontSee('Simpan Pembaruan Status');

        // 5. Distributor melihat status Selesai & Diterima pada halaman detail dan tidak memiliki akses ke form update Logistik
        $this->actingAs($this->userDistributor)
            ->get('/monitoring/update/'.$this->pengiriman->id_pengiriman)
            ->assertForbidden();

        $this->actingAs($this->userDistributor)
            ->get('/monitoring/detail/'.$this->pengiriman->id_pengiriman)
            ->assertOk()
            ->assertSee('Selesai & Diterima', false)
            ->assertSee('Tanda Terima Barang Elektronik (Electronic GRN)')
            ->assertSee('GRN-')
            ->assertDontSee('Simpan Pembaruan Status');
        $otherDistributor = Pengguna::factory()->create([
            'id_peran' => $this->userDistributor->id_peran,
            'id_distributor' => Distributor::factory()->create()->getKey(),
        ]);
        $this->actingAs($otherDistributor)->get('/monitoring/detail/'.$this->pengiriman->id_pengiriman)->assertForbidden();
    }

    public function test_konfirmasi_terima_button_only_appears_after_shipment_reaches_sampai_di_gudang(): void
    {
        // Saat masih di pelabuhan / dalam perjalanan (milestone < 6), tombol Konfirmasi Terima TIDAK boleh muncul
        $this->actingAs($this->userDistributor)
            ->get('/monitoring')
            ->assertOk()
            ->assertSee($this->pengiriman->nomor_kontainer)
            ->assertDontSee('Konfirmasi Terima');

        // Setelah milestone 6 (Barang Sudah Sampai) tercatat, tombol Konfirmasi Terima muncul
        MilestonePengiriman::create([
            'id_pengiriman' => $this->pengiriman->id_pengiriman,
            'urutan' => 6,
            'nama_tahap' => 'Barang Sudah Sampai',
            'tanggal_pembaruan' => now(),
        ]);
        $this->pengiriman->update(['status' => 'Sampai di Gudang']);

        $this->actingAs($this->userDistributor)
            ->get('/monitoring')
            ->assertOk()
            ->assertSee('Konfirmasi Terima');
    }

    public function test_dashboard_filters_by_periode_and_sampai_di_gudang_status_accurately(): void
    {
        $forecastOktober = Forecast::factory()->create([
            'id_distributor' => $this->distributor->id_distributor,
            'periode' => '2026-10-01',
            'status' => 'Disetujui',
        ]);
        $poOktober = PurchaseOrder::factory()->create([
            'id_forecast' => $forecastOktober->id_forecast,
            'status' => 'Disetujui',
        ]);
        Pengiriman::factory()->create([
            'id_po' => $poOktober->id_po,
            'nomor_kontainer' => 'CNTR-OKT-001',
            'status' => 'Sampai di Gudang',
            'eta_awal' => '2026-10-15',
            'eta_terkini' => '2026-10-15',
        ]);

        // Filter periode 2026-10 hanya menampilkan CNTR-OKT-001 di tabel, tidak menampilkan CNTR-2026-001 (Des 2026)
        $htmlPeriode = $this->actingAs($this->userLogistik)
            ->get('/monitoring?periode=2026-10')
            ->assertOk()
            ->getContent();
        $tbodyPeriode = Str::before(Str::after($htmlPeriode, '<tbody class="divide-y divide-slate-200/80 font-medium">'), '</tbody>');
        $this->assertStringContainsString('CNTR-OKT-001', $tbodyPeriode);
        $this->assertStringNotContainsString($this->pengiriman->nomor_kontainer, $tbodyPeriode);

        // Filter status "Sampai di Gudang" menampilkan CNTR-OKT-001 di tabel, tidak menampilkan CNTR-2026-001
        $htmlStatus = $this->actingAs($this->userLogistik)
            ->get('/monitoring?status=Sampai+di+Gudang')
            ->assertOk()
            ->getContent();
        $tbodyStatus = Str::before(Str::after($htmlStatus, '<tbody class="divide-y divide-slate-200/80 font-medium">'), '</tbody>');
        $this->assertStringContainsString('CNTR-OKT-001', $tbodyStatus);
        $this->assertStringNotContainsString($this->pengiriman->nomor_kontainer, $tbodyStatus);
    }

    public function test_konfirmasi_redirects_cleanly_when_shipment_is_not_arrived_or_already_completed(): void
    {
        // Saat pengiriman masih di tahap 1 (belum sampai di gudang), halaman konfirmasi redirect ke detail dengan error
        $this->actingAs($this->userDistributor)
            ->get('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman)
            ->assertRedirect('/monitoring/detail/'.$this->pengiriman->id_pengiriman)
            ->assertSessionHas('error', 'Konfirmasi penerimaan tersedia setelah barang tercatat sampai di gudang.');

        // Distributor lain tidak boleh mengakses halaman konfirmasi pengiriman milik distributor ini
        $otherDistributor = Pengguna::factory()->create([
            'id_peran' => $this->userDistributor->id_peran,
            'id_distributor' => Distributor::factory()->create()->getKey(),
        ]);
        $this->actingAs($otherDistributor)
            ->get('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman)
            ->assertForbidden();

        // Saat pengiriman sudah berstatus Selesai, halaman konfirmasi redirect ke detail dengan info
        $this->pengiriman->update(['status' => 'Selesai']);
        $this->actingAs($this->userDistributor)
            ->get('/monitoring/konfirmasi/'.$this->pengiriman->id_pengiriman)
            ->assertRedirect('/monitoring/detail/'.$this->pengiriman->id_pengiriman)
            ->assertSessionHas('info', 'Seluruh jumlah pengiriman sudah tercatat diterima.');
    }
}
