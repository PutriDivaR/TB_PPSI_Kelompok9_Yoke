<?php

namespace Tests\Feature;

use App\Models\DetailForecast;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengiriman;
use App\Models\DetailPo;
use App\Models\Distributor;
use App\Models\Forecast;
use App\Models\LogAktivitas;
use App\Models\PenerimaanBarang;
use App\Models\Pengguna;
use App\Models\Pengiriman;
use App\Models\Peran;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\SellOut;
use App\Models\StokGudang;
use App\Models\TahunFiskal;
use App\Services\EpoService;
use Carbon\CarbonImmutable;
use Tests\Concerns\MembangunSkemaYoke;
use Tests\TestCase;

class EpoWorkflowTest extends TestCase
{
    use MembangunSkemaYoke;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
        $this->bangunSkemaYoke();
    }

    protected function tearDown(): void
    {
        $this->bongkarSkemaYoke();
        $this->travelBack();
        parent::tearDown();
    }

    public function test_forecast_and_po_windows_do_not_change_at_a_day_cutoff(): void
    {
        $beforeFormerCutoff = CarbonImmutable::parse('2026-11-15');
        $afterFormerCutoff = CarbonImmutable::parse('2026-11-16');

        $this->assertSame('2027-01-01', EpoService::periodeMinimumForecast($beforeFormerCutoff)->toDateString());
        $this->assertSame('2027-01-01', EpoService::periodeMinimumForecast($afterFormerCutoff)->toDateString());
        $this->assertSame('2027-02-01', EpoService::periodeMaximumEpo($beforeFormerCutoff)->toDateString());
        $this->assertSame('2027-02-01', EpoService::periodeMaximumEpo($afterFormerCutoff)->toDateString());
    }

    public function test_forecast_api_rejects_approved_quantity_above_the_distributor_request(): void
    {
        [$forecast, $detail] = $this->buatForecast('Diajukan', 1500);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $this->actingAs($logistik)->postJson('/api/v1/forecasts/'.$forecast->id_forecast.'/approval', [
            'items' => [['id_detail_forecast' => $detail->id_detail_forecast, 'jumlah_disetujui' => 1501]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseHas('forecast', ['id_forecast' => $forecast->id_forecast, 'status' => 'Diajukan']);
        $this->assertDatabaseHas('detail_forecast', [
            'id_detail_forecast' => $detail->id_detail_forecast,
            'jumlah_disetujui' => null,
        ]);
    }

    public function test_web_forecast_revision_is_available_for_the_third_target_month(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 3000, 3000);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);

        $this->actingAs($user)->post(route('e-po.distributor.submit-forecast'), [
            'periode' => '2027-02',
            'aksi' => 'kirim',
            'usulan' => [$detail->id_produk => 2500],
            'konfirmasi' => '1',
        ])->assertRedirect(route('e-po.distributor.hitung-forecast', ['periode' => '2027-02']));

        $this->assertDatabaseHas('forecast', [
            'id_forecast' => $forecast->id_forecast,
            'status' => 'Diajukan',
            'tanggal_disetujui' => null,
            'id_penyetuju' => null,
        ]);
        $this->assertDatabaseHas('detail_forecast', [
            'id_forecast' => $forecast->id_forecast,
            'id_produk' => $detail->id_produk,
            'jumlah_karton' => 2500,
        ]);
    }

    public function test_forecast_revision_is_rejected_for_one_of_the_two_nearest_target_months(): void
    {
        [$forecast, $detail] = $this->buatForecast('Diajukan', 3000);
        $forecast->update(['periode' => '2027-01-01']);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);

        $this->actingAs($user)->post(route('e-po.distributor.submit-forecast'), [
            'periode' => '2027-01',
            'aksi' => 'kirim',
            'usulan' => [$detail->id_produk => 2500],
            'konfirmasi' => '1',
        ])->assertRedirect()->assertSessionHasErrors('periode');

        $this->assertDatabaseHas('detail_forecast', [
            'id_detail_forecast' => $detail->id_detail_forecast,
            'jumlah_karton' => 3000,
        ]);
    }

    public function test_forecast_api_revision_resubmits_approved_quota_for_logistics_review(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 3000, 3000);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);

        $this->actingAs($user)->postJson('/api/v1/forecasts', [
            'periode' => '2027-02',
            'items' => [['id_produk' => $detail->id_produk, 'jumlah_karton' => 2500]],
            'submit' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'Diajukan')
            ->assertJsonPath('data.items.0.requested_cartons', 2500)
            ->assertJsonPath('data.items.0.approved_cartons', null);

        $this->assertDatabaseHas('forecast', [
            'id_forecast' => $forecast->id_forecast,
            'status' => 'Diajukan',
            'tanggal_disetujui' => null,
            'id_penyetuju' => null,
        ]);
    }

    public function test_forecast_api_requires_an_explicit_carton_quantity(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        Produk::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/forecasts', [
            'periode' => '2027-02',
            'items' => [['id_produk' => Produk::query()->value('id_produk')]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.jumlah_karton');

        $this->assertSame(0, Forecast::query()->count());
    }

    public function test_forecast_and_purchase_order_apis_reject_the_legacy_container_quantity_alias(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        $product = Produk::factory()->create();
        $fiscalYear = TahunFiskal::factory()->create();
        $forecast = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-02-01',
            'status' => 'Disetujui',
        ]);
        DetailForecast::factory()->create([
            'id_forecast' => $forecast->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 4000,
            'jumlah_disetujui' => 4000,
        ]);

        $this->actingAs($user)->postJson('/api/v1/forecasts', [
            'periode' => '2027-02',
            'items' => [['id_produk' => $product->id_produk, 'jumlah_kontainer' => 2000]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.jumlah_karton');

        $this->actingAs($user)->postJson('/api/v1/purchase-orders', [
            'id_forecast' => $forecast->id_forecast,
            'items' => [['id_produk' => $product->id_produk, 'jumlah_kontainer' => 2000]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.jumlah_karton');

        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_distributor_submits_forecast_for_one_selected_arrival_month(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        $fiscalYear = TahunFiskal::factory()->create();
        $product = Produk::factory()->create();

        $this->actingAs($user)->post(route('e-po.distributor.submit-forecast'), [
            'periode' => '2027-02',
            'aksi' => 'kirim',
            'konfirmasi' => '1',
            'usulan' => [$product->id_produk => 1800],
        ])->assertRedirect(route('e-po.distributor.hitung-forecast', ['periode' => '2027-02']));

        $this->assertDatabaseHas('forecast', [
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-02-01 00:00:00',
            'status' => 'Diajukan',
        ]);
        $this->assertDatabaseHas('detail_forecast', [
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 1800,
        ]);
        $this->assertDatabaseMissing('forecast', [
            'id_distributor' => $distributor->id_distributor,
            'periode' => '2027-03-01',
        ]);
    }

    public function test_saving_a_forecast_draft_does_not_require_confirmation(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        TahunFiskal::factory()->create();
        $product = Produk::factory()->create();

        $this->actingAs($user)->from(route('e-po.distributor.ajukan-forecast', ['periode' => '2027-02']))
            ->post(route('e-po.distributor.submit-forecast'), [
                'periode' => '2027-02',
                'aksi' => 'draft',
                'usulan' => [$product->id_produk => 1800],
            ])->assertRedirect(route('e-po.distributor.ajukan-forecast', ['periode' => '2027-02']))
            ->assertSessionHas('success', 'Draft forecast tersimpan.');

        $forecast = Forecast::query()->where('id_distributor', $distributor->id_distributor)->firstOrFail();
        $this->assertSame('Draft', $forecast->status);

        $response = $this->actingAs($user)->from(route('e-po.distributor.ajukan-forecast', ['periode' => '2027-02']))
            ->post(route('e-po.distributor.submit-forecast'), [
                'periode' => '2027-02',
                'aksi' => 'kirim',
                'usulan' => [$product->id_produk => 1800],
            ]);
        $response->assertRedirect(route('e-po.distributor.ajukan-forecast', ['periode' => '2027-02']))
            ->assertSessionHasErrors('konfirmasi');
        $this->assertSame(
            'Centang konfirmasi kebenaran data cabang sebelum mengajukan forecast.',
            session('errors')->getBag('default')->first('konfirmasi')
        );

        $this->assertDatabaseHas('forecast', [
            'id_forecast' => $forecast->id_forecast,
            'status' => 'Draft',
        ]);
    }

    public function test_forecast_approval_has_no_unsupported_monthly_capacity_ceiling(): void
    {
        [$existingForecast, $existingDetail] = $this->buatForecast('Disetujui', 29000, 29000);
        [$forecast, $detail] = $this->buatForecast('Diajukan', 2000);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $this->actingAs($logistik)->postJson('/api/v1/forecasts/'.$forecast->id_forecast.'/approval', [
            'items' => [['id_detail_forecast' => $detail->id_detail_forecast, 'jumlah_disetujui' => 2000]],
        ])->assertOk()->assertJsonPath('data.status', 'Disetujui');

        $this->assertDatabaseHas('detail_forecast', [
            'id_detail_forecast' => $existingDetail->id_detail_forecast,
            'jumlah_disetujui' => 29000,
        ]);
        $this->assertDatabaseHas('forecast', ['id_forecast' => $forecast->id_forecast, 'status' => 'Disetujui']);
        $this->assertSame('Disetujui', $existingForecast->fresh()->status);
    }

    public function test_forecast_api_requires_an_adjustment_note_when_quota_is_reduced(): void
    {
        [$forecast, $detail] = $this->buatForecast('Diajukan', 3000);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $this->actingAs($logistik)->postJson('/api/v1/forecasts/'.$forecast->id_forecast.'/approval', [
            'items' => [['id_detail_forecast' => $detail->id_detail_forecast, 'jumlah_disetujui' => 2500]],
        ])->assertUnprocessable()->assertJsonValidationErrors('catatan');

        $this->assertDatabaseHas('forecast', ['id_forecast' => $forecast->id_forecast, 'status' => 'Diajukan']);
    }

    public function test_forecast_api_approval_persists_quota_and_authenticated_approver(): void
    {
        [$forecast, $detail] = $this->buatForecast('Diajukan', 2500);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $this->actingAs($logistik)->postJson('/api/v1/forecasts/'.$forecast->id_forecast.'/approval', [
            'items' => [['id_detail_forecast' => $detail->id_detail_forecast, 'jumlah_disetujui' => 2500]],
        ])->assertOk()->assertJsonPath('data.status', 'Disetujui');

        $this->assertDatabaseHas('forecast', [
            'id_forecast' => $forecast->id_forecast,
            'status' => 'Disetujui',
            'id_penyetuju' => $logistik->id_pengguna,
        ]);
        $this->assertDatabaseHas('detail_forecast', [
            'id_detail_forecast' => $detail->id_detail_forecast,
            'jumlah_disetujui' => 2500,
        ]);
    }

    public function test_purchase_order_api_rejects_submission_below_minimum_order(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 3000, 3000);
        $distributor = $forecast->distributor;
        $user = $this->buatPengguna('Distributor', $distributor);

        $this->actingAs($user)->postJson('/api/v1/purchase-orders', [
            'id_forecast' => $forecast->id_forecast,
            'items' => [['id_produk' => $detail->id_produk, 'jumlah_karton' => 1500]],
            'submit' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseMissing('purchase_order', ['id_forecast' => $forecast->id_forecast]);
    }

    public function test_web_purchase_order_rejects_a_partial_extra_container(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 5000, 5000);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);

        $this->actingAs($user)->from(route('e-po.distributor.input-epo'))->post(route('e-po.distributor.submit-epo'), [
            'id_forecast' => $forecast->id_forecast,
            'aksi' => 'kirim',
            'qty' => [$detail->id_produk => 2300],
        ])->assertRedirect(route('e-po.distributor.input-epo'))->assertSessionHasErrors('qty');

        $this->assertDatabaseMissing('purchase_order', ['id_forecast' => $forecast->id_forecast]);
    }

    public function test_purchase_order_api_rejects_a_partial_extra_container(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 5000, 5000);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);

        $this->actingAs($user)->postJson('/api/v1/purchase-orders', [
            'id_forecast' => $forecast->id_forecast,
            'items' => [['id_produk' => $detail->id_produk, 'jumlah_karton' => 2300]],
            'submit' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseMissing('purchase_order', ['id_forecast' => $forecast->id_forecast]);
    }

    public function test_remaining_quota_carries_forward_within_its_fiscal_year_and_ignores_drafts(): void
    {
        $distributor = Distributor::factory()->create();
        $fiscalYear = TahunFiskal::factory()->create();
        $product = Produk::factory()->create();
        $january = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-01-01',
            'status' => 'Disetujui',
        ]);
        $januaryDetail = DetailForecast::factory()->create([
            'id_forecast' => $january->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 3000,
            'jumlah_disetujui' => 3000,
        ]);
        $february = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-02-01',
            'status' => 'Disetujui',
        ]);
        DetailForecast::factory()->create([
            'id_forecast' => $february->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 2500,
            'jumlah_disetujui' => 2500,
        ]);
        $march = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-03-01',
            'status' => 'Disetujui',
        ]);
        $marchDetail = DetailForecast::factory()->create([
            'id_forecast' => $march->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 2500,
            'jumlah_disetujui' => 2500,
        ]);
        $this->buatPo($january, $januaryDetail, 2000);
        $draft = $this->buatPo($january, $januaryDetail, 1000);
        $draft->update(['status' => 'Draft']);
        $this->buatPo($march, $marchDetail, 2000);

        $nextFiscalYear = TahunFiskal::factory()->create([
            'tanggal_mulai' => '2027-10-01',
            'tanggal_selesai' => '2028-09-30',
        ]);
        $nextYearForecast = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $nextFiscalYear->id_tahun_fiskal,
            'periode' => '2028-01-01',
            'status' => 'Disetujui',
        ]);
        DetailForecast::factory()->create([
            'id_forecast' => $nextYearForecast->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 4000,
            'jumlah_disetujui' => 4000,
        ]);

        $this->assertSame(3500, EpoService::sisaKuota($february)->get($product->id_produk));
        $this->assertSame(4000, EpoService::sisaKuota($march)->get($product->id_produk));
    }

    public function test_earlier_po_approval_ignores_committed_orders_for_later_forecast_periods(): void
    {
        $distributor = Distributor::factory()->create(['nomor_mou' => 'MOU-UJI']);
        $fiscalYear = TahunFiskal::factory()->create();
        $product = Produk::factory()->create();
        $february = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-02-01',
            'status' => 'Disetujui',
        ]);
        $februaryDetail = DetailForecast::factory()->create([
            'id_forecast' => $february->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 4000,
            'jumlah_disetujui' => 4000,
        ]);
        $march = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-03-01',
            'status' => 'Disetujui',
        ]);
        $marchDetail = DetailForecast::factory()->create([
            'id_forecast' => $march->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 4000,
            'jumlah_disetujui' => 4000,
        ]);
        $februaryPo = $this->buatPo($february, $februaryDetail, 2000);
        $this->buatPo($march, $marchDetail, 4000);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $this->actingAs($logistik)->post(route('e-po.logistik.setujui-epo', $februaryPo), [
            'konfirmasi' => '1',
        ])->assertRedirect(route('e-po.logistik.verifikasi-epo', $februaryPo));

        $this->assertDatabaseHas('purchase_order', [
            'id_po' => $februaryPo->id_po,
            'status' => 'Disetujui',
        ]);
    }

    public function test_monthly_forecast_uses_completed_months_from_an_active_fiscal_year(): void
    {
        $distributor = Distributor::factory()->create();
        $product = Produk::factory()->create();
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
        ]);
        $targetYear = TahunFiskal::factory()->create([
            'tanggal_mulai' => '2027-01-01',
            'tanggal_selesai' => '2027-12-31',
        ]);
        SellOut::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_produk' => $product->id_produk,
            'tanggal' => '2026-02-15',
            'jumlah' => 330,
        ]);

        $prediction = EpoService::hitungPrediksiBulanan(
            $distributor->id_distributor,
            $targetYear,
            CarbonImmutable::parse('2027-02-01'),
        );

        $this->assertSame([330], $prediction['produk'][$product->id_produk]['histori_bulan']);
        $this->assertSame(330, $prediction['produk'][$product->id_produk]['prediksi']);
    }

    public function test_monthly_forecast_page_shows_same_month_fiscal_year_history_and_weighted_prediction(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        $product = Produk::factory()->create(['harga' => 14500]);
        $targetYear = TahunFiskal::factory()->create();
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2023-10-01',
            'tanggal_selesai' => '2024-09-30',
        ]);
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2024-10-01',
            'tanggal_selesai' => '2025-09-30',
        ]);
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2025-10-01',
            'tanggal_selesai' => '2026-09-30',
        ]);
        foreach ([
            ['tanggal' => '2024-02-15', 'jumlah' => 400],
            ['tanggal' => '2025-02-15', 'jumlah' => 200],
            ['tanggal' => '2026-02-15', 'jumlah' => 1200],
            ['tanggal' => '2024-03-15', 'jumlah' => 400],
            ['tanggal' => '2025-03-15', 'jumlah' => 200],
            ['tanggal' => '2026-03-15', 'jumlah' => 1200],
        ] as $sale) {
            SellOut::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_produk' => $product->id_produk,
                'tanggal' => $sale['tanggal'],
                'jumlah' => $sale['jumlah'],
            ]);
        }

        $forecast = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $targetYear->id_tahun_fiskal,
            'periode' => '2027-02-01',
            'status' => 'Disetujui',
        ]);
        $detailForecast = DetailForecast::factory()->create([
            'id_forecast' => $forecast->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 4000,
            'jumlah_disetujui' => 4000,
        ]);
        $this->buatPo($forecast, $detailForecast, 2000);

        $completedForecast = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $targetYear->id_tahun_fiskal,
            'periode' => '2027-03-01',
            'status' => 'Disetujui',
        ]);
        $completedDetailForecast = DetailForecast::factory()->create([
            'id_forecast' => $completedForecast->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 2000,
            'jumlah_disetujui' => 2000,
        ]);
        $completedPo = $this->buatPo($completedForecast, $completedDetailForecast, 2000);
        $completedPo->update(['status' => 'Disetujui']);
        $shipment = Pengiriman::factory()->create([
            'id_po' => $completedPo->id_po,
            'status' => 'Selesai',
        ]);
        $shipmentDetail = DetailPengiriman::factory()->create([
            'id_pengiriman' => $shipment->id_pengiriman,
            'id_detail_po' => $completedPo->detailPoRecordsAsPo->first()->id_detail_po,
            'jumlah_dikirim' => 2000,
        ]);
        $receipt = PenerimaanBarang::factory()->create([
            'id_pengiriman' => $shipment->id_pengiriman,
        ]);
        DetailPenerimaan::factory()->create([
            'id_penerimaan' => $receipt->id_penerimaan,
            'id_detail_pengiriman' => $shipmentDetail->id_detail_pengiriman,
            'jumlah_diterima' => 2000,
            'jumlah_baik' => 2000,
        ]);

        $this->actingAs($user)->get(route('e-po.distributor.ajukan-forecast', ['periode' => '2027-02']))
            ->assertOk()
            ->assertSee('Forecast Bulanan')
            ->assertSee('Target kedatangan: Februari 2027')
            ->assertSee('Cara menghitung prediksi Februari 2027')
            ->assertSee('3 × sell-out Februari 2026', false)
            ->assertDontSee('Lihat rumus SKU')
            ->assertSee('Harga / karton')
            ->assertViewHas('baris', fn ($baris) => $baris->first()['histori_bulan'] === [1200, 200, 400]
                && $baris->first()['harga'] === 14500.0
                && $baris->first()['prediksi'] === 734)
            ->assertViewHas('tahunHistoris', fn ($tahun) => $tahun[0]['label'] === 'FY 2025/2026');

        $this->actingAs($user)->get(route('e-po.distributor.hitung-forecast'))
            ->assertOk()
            ->assertSee('.includes(q.toLowerCase())', false)
            ->assertDontSee('->includes', false);

        $this->actingAs($user)->get(route('e-po.distributor.ajukan-forecast', ['periode' => '2027-03']))
            ->assertOk()
            ->assertSee('Cara menghitung prediksi Maret 2027')
            ->assertSee('3 × sell-out Maret 2026', false);
    }

    public function test_past_forecast_period_without_a_saved_request_is_read_only_preview(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        $product = Produk::factory()->create();
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2025-01-01',
            'tanggal_selesai' => '2025-12-31',
        ]);
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
        ]);
        SellOut::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_produk' => $product->id_produk,
            'tanggal' => '2025-02-15',
            'jumlah' => 250,
        ]);

        $this->actingAs($user)->get(route('e-po.distributor.ajukan-forecast', ['periode' => '2026-02']))
            ->assertOk()
            ->assertSee('Target kedatangan: Februari 2026')
            ->assertSee('Pratinjau ini memakai histori yang tersedia saat ini')
            ->assertDontSee('Ajukan Forecast Bulan Ini')
            ->assertDontSee('Simpan Draft')
            ->assertViewHas('pratinjau', true)
            ->assertViewHas('editable', false)
            ->assertViewHas('baris', fn ($baris) => $baris->first()['prediksi'] === 250
                && $baris->first()['histori_bulan'] === [250]);
    }

    public function test_past_saved_forecast_distinguishes_its_request_from_the_recalculated_prediction(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        $product = Produk::factory()->create();
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2025-01-01',
            'tanggal_selesai' => '2025-12-31',
        ]);
        $targetYear = TahunFiskal::factory()->create([
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
        ]);
        $forecast = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $targetYear->id_tahun_fiskal,
            'periode' => '2026-02-01',
            'status' => 'Diajukan',
        ]);
        DetailForecast::factory()->create([
            'id_forecast' => $forecast->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 275,
        ]);
        SellOut::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_produk' => $product->id_produk,
            'tanggal' => '2025-02-15',
            'jumlah' => 250,
        ]);

        $this->actingAs($user)->get(route('e-po.distributor.ajukan-forecast', ['periode' => '2026-02']))
            ->assertOk()
            ->assertSee('Prediksi pada tabel dihitung ulang dari histori yang tersedia saat ini')
            ->assertSee('Status: Diajukan')
            ->assertViewHas('historiDihitungUlang', true)
            ->assertViewHas('baris', fn ($baris) => $baris->first()['prediksi'] === 250
                && $baris->first()['usulan'] === 275);
    }

    public function test_purchase_order_document_shows_monitoring_status_and_eta(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 3000, 3000);
        $po = $this->buatPo($forecast, $detail, 2000);
        $po->update(['status' => 'Disetujui']);
        $shipment = Pengiriman::factory()->create([
            'id_po' => $po->id_po,
            'status' => 'Dalam Perjalanan',
            'eta_awal' => '2027-02-10',
            'eta_terkini' => '2027-02-12',
        ]);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);

        $this->actingAs($user)->get(route('e-po.distributor.epo-selesai', $po))
            ->assertOk()
            ->assertSee('Dalam Perjalanan')
            ->assertSee(route('monitoring.detail', $shipment->id_pengiriman));
    }

    public function test_sales_area_manager_can_view_approved_purchase_order_document_read_only(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 3000, 3000);
        $po = $this->buatPo($forecast, $detail, 2000);
        $approver = $this->buatPengguna('Logistik Pusat');
        $po->update([
            'status' => 'Disetujui',
            'tanggal_disetujui' => now(),
            'id_penyetuju' => $approver->id_pengguna,
        ]);
        $sam = $this->buatPengguna('SAM');

        $this->actingAs($sam)->get(route('e-po.distributor.epo-selesai', $po))
            ->assertOk()
            ->assertSee($po->nomor_po)
            ->assertSee('Total Volume')
            ->assertSee('Kode verifikasi:')
            ->assertSee(route('klaim.sam.antrean'))
            ->assertDontSee('Batalkan Pengajuan E-PO');

        $this->actingAs($sam)->delete(route('e-po.distributor.hapus-epo', $po))
            ->assertForbidden();

        $this->actingAs($sam)->get(route('e-po.distributor.epo-selesai'))
            ->assertNotFound();
    }

    public function test_purchase_order_api_rejects_submission_above_remaining_product_quota(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 5000, 4000);
        $this->buatPo($forecast, $detail, 2500);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);

        $this->actingAs($user)->postJson('/api/v1/purchase-orders', [
            'id_forecast' => $forecast->id_forecast,
            'items' => [['id_produk' => $detail->id_produk, 'jumlah_karton' => 2000]],
            'submit' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertSame(1, PurchaseOrder::query()->where('id_forecast', $forecast->id_forecast)->count());
    }

    public function test_purchase_order_api_approval_rechecks_remaining_quota_against_other_orders(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 5000, 4000);
        $this->buatPo($forecast, $detail, 2500);
        $order = $this->buatPo($forecast, $detail, 2000);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $this->actingAs($logistik)->postJson('/api/v1/purchase-orders/'.$order->id_po.'/approval')
            ->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseHas('purchase_order', ['id_po' => $order->id_po, 'status' => 'Diajukan']);
    }

    public function test_purchase_order_api_submission_and_approval_complete_the_order_flow(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 5000, 5000);
        $distributor = $this->buatPengguna('Distributor', $forecast->distributor);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $response = $this->actingAs($distributor)->postJson('/api/v1/purchase-orders', [
            'id_forecast' => $forecast->id_forecast,
            'items' => [['id_produk' => $detail->id_produk, 'jumlah_karton' => 4000]],
            'submit' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'Diajukan')
            ->assertJsonPath('data.items.0.cartons', 4000);

        $orderId = $response->json('data.id');
        $this->actingAs($logistik)->postJson('/api/v1/purchase-orders/'.$orderId.'/approval')
            ->assertOk()->assertJsonPath('data.status', 'Disetujui');

        $this->assertDatabaseHas('purchase_order', [
            'id_po' => $orderId,
            'status' => 'Disetujui',
            'id_penyetuju' => $logistik->id_pengguna,
        ]);
    }

    public function test_logistics_approval_records_the_authenticated_approver(): void
    {
        $this->buatPengguna('Logistik Pusat', null, 'Logistik pertama');
        $approver = $this->buatPengguna('Logistik Pusat', null, 'Logistik yang login');
        [$forecast, $detail] = $this->buatForecast('Diajukan', 2500);

        $this->actingAs($approver)->post(route('e-po.logistik.tetapkan-kuota', $forecast), [
            'aksi' => 'setujui',
            'kuota' => [$detail->id_detail_forecast => 2500],
        ])->assertRedirect(route('e-po.logistik.antrean'));

        $this->assertDatabaseHas('forecast', [
            'id_forecast' => $forecast->id_forecast,
            'status' => 'Disetujui',
            'id_penyetuju' => $approver->id_pengguna,
        ]);
    }

    public function test_logistics_quota_page_uses_one_final_approval_action(): void
    {
        [$forecast] = $this->buatForecast('Diajukan', 2500);
        $logistik = $this->buatPengguna('Logistik Pusat');

        $this->actingAs($logistik)->get(route('e-po.logistik.detail-forecast', $forecast))
            ->assertOk()
            ->assertSee('Isi Kuota Sesuai Usulan')
            ->assertSee('Tetapkan Kuota dan Setujui')
            ->assertDontSee('Setujui Semua Sesuai Usulan')
            ->assertDontSee('Setujui dengan Penyesuaian');
    }

    public function test_logistics_po_approval_records_the_authenticated_approver(): void
    {
        $this->buatPengguna('Logistik Pusat', null, 'Logistik pertama');
        $approver = $this->buatPengguna('Logistik Pusat', null, 'Logistik yang login');
        [$forecast, $detail] = $this->buatForecast('Disetujui', 3000, 3000);
        $order = $this->buatPo($forecast, $detail, 2000);

        $this->actingAs($approver)->post(route('e-po.logistik.setujui-epo', $order), [
            'konfirmasi' => '1',
        ])->assertRedirect(route('e-po.logistik.verifikasi-epo', $order));

        $this->assertDatabaseHas('purchase_order', [
            'id_po' => $order->id_po,
            'status' => 'Disetujui',
            'id_penyetuju' => $approver->id_pengguna,
        ]);
    }

    public function test_logistics_processing_actions_update_status_and_log_the_authenticated_user(): void
    {
        $logistik = $this->buatPengguna('Logistik Pusat');
        [$forecast, $detail] = $this->buatForecast('Diajukan', 2500);
        $order = $this->buatPo($forecast, $detail, 2000);

        $this->actingAs($logistik)->post(route('e-po.logistik.mulai-forecast', $forecast))
            ->assertRedirect(route('e-po.logistik.detail-forecast', $forecast));
        $this->actingAs($logistik)->post(route('e-po.logistik.mulai-epo', $order))
            ->assertRedirect(route('e-po.logistik.verifikasi-epo', $order));

        $this->assertDatabaseHas('forecast', ['id_forecast' => $forecast->id_forecast, 'status' => 'Diproses']);
        $this->assertDatabaseHas('purchase_order', ['id_po' => $order->id_po, 'status' => 'Diproses']);
        $this->assertSame(2, LogAktivitas::query()
            ->where('id_pengguna', $logistik->id_pengguna)
            ->where('modul', 'E-PO')
            ->count());
    }

    public function test_api_forecast_separates_seasonal_sell_out_from_net_purchase_after_projected_stock(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        $product = Produk::factory()->create();
        TahunFiskal::factory()->create();
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2024-10-01',
            'tanggal_selesai' => '2025-09-30',
        ]);
        TahunFiskal::factory()->create([
            'tanggal_mulai' => '2025-10-01',
            'tanggal_selesai' => '2026-09-30',
        ]);
        foreach ([
            ['tanggal' => '2025-02-15', 'jumlah' => 100],
            ['tanggal' => '2026-02-15', 'jumlah' => 300],
            ['tanggal' => '2026-11-15', 'jumlah' => 900],
        ] as $sale) {
            SellOut::factory()->create([
                'id_distributor' => $distributor->id_distributor,
                'id_produk' => $product->id_produk,
                'tanggal' => $sale['tanggal'],
                'jumlah' => $sale['jumlah'],
            ]);
        }
        StokGudang::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_produk' => $product->id_produk,
            'periode' => '2026-02-28',
            'stok_fisik' => 800,
            'stok_layak_jual' => 800,
        ]);
        StokGudang::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_produk' => $product->id_produk,
            'periode' => '2026-11-20',
            'stok_fisik' => 6000,
            'stok_layak_jual' => 5660,
        ]);

        $this->actingAs($user)->getJson('/api/v1/forecasts/recommendations?periode=2027-02')
            ->assertOk()
            ->assertJsonPath('data.items.0.id_produk', $product->id_produk)
            ->assertJsonPath('data.items.0.rata_rata_sell_out', 220)
            ->assertJsonPath('data.items.0.stok_layak_jual', 5660)
            ->assertJsonPath('data.items.0.stok_proyeksi', 4526)
            ->assertJsonPath('data.items.0.rekomendasi', 0)
            ->assertJsonPath('data.items.0.sumber_forecast', 'Rata-rata berbobot bulan yang sama pada FY sebelumnya (bobot 3:2:1)');
    }

    public function test_forecast_recalculates_available_stock_from_good_receipts_and_sell_out_since_snapshot(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        $product = Produk::factory()->create();
        $fiscalYear = TahunFiskal::factory()->create();
        $forecast = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2026-11-01',
            'status' => 'Disetujui',
        ]);
        $forecastDetail = DetailForecast::factory()->create([
            'id_forecast' => $forecast->id_forecast,
            'id_produk' => $product->id_produk,
            'jumlah_karton' => 500,
            'jumlah_disetujui' => 500,
        ]);
        $order = $this->buatPo($forecast, $forecastDetail, 500);
        $order->update(['status' => 'Disetujui']);
        $shipment = Pengiriman::factory()->create(['id_po' => $order->id_po]);
        $shipmentDetail = DetailPengiriman::factory()->create([
            'id_pengiriman' => $shipment->id_pengiriman,
            'id_detail_po' => $order->detailPoRecordsAsPo->first()->id_detail_po,
            'jumlah_dikirim' => 500,
        ]);
        $receipt = PenerimaanBarang::factory()->create([
            'id_pengiriman' => $shipment->id_pengiriman,
            'tanggal_terima' => '2026-11-15 10:00:00',
        ]);
        DetailPenerimaan::factory()->create([
            'id_penerimaan' => $receipt->id_penerimaan,
            'id_detail_pengiriman' => $shipmentDetail->id_detail_pengiriman,
            'jumlah_diterima' => 300,
            'jumlah_baik' => 250,
        ]);
        StokGudang::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_produk' => $product->id_produk,
            'periode' => '2026-11-01',
            'stok_fisik' => 1000,
            'stok_layak_jual' => 1000,
        ]);
        SellOut::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_produk' => $product->id_produk,
            'tanggal' => '2026-11-10',
            'jumlah' => 200,
        ]);

        $this->actingAs($user)->getJson('/api/v1/forecasts/recommendations?periode=2027-02')
            ->assertOk()
            ->assertJsonPath('data.items.0.stok_snapshot_layak_jual', 1000)
            ->assertJsonPath('data.items.0.penerimaan_sejak_snapshot', 250)
            ->assertJsonPath('data.items.0.sell_out_sejak_snapshot', 200)
            ->assertJsonPath('data.items.0.stok_layak_jual', 1050)
            ->assertJsonPath('data.items.0.barang_akan_tiba', 200)
            ->assertJsonPath('data.items.0.stok_proyeksi', 850);
    }

    public function test_new_distributor_does_not_use_another_distributors_sales_as_its_forecast(): void
    {
        $newDistributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $newDistributor);
        $product = Produk::factory()->create();
        TahunFiskal::factory()->create();
        $peerOne = Distributor::factory()->create();
        $peerTwo = Distributor::factory()->create();

        foreach ([
            [$peerOne, '2026-10-10', 500],
            [$peerOne, '2026-11-10', 800],
            [$peerTwo, '2026-10-10', 300],
            [$peerTwo, '2026-11-10', 500],
        ] as [$peer, $date, $quantity]) {
            SellOut::factory()->create([
                'id_distributor' => $peer->id_distributor,
                'id_produk' => $product->id_produk,
                'tanggal' => $date,
                'jumlah' => $quantity,
            ]);
        }

        $this->actingAs($user)->getJson('/api/v1/forecasts/recommendations?periode=2027-02')
            ->assertOk()
            ->assertJsonPath('data.items.0.rata_rata_sell_out', null)
            ->assertJsonPath('data.items.0.stok_layak_jual', null)
            ->assertJsonPath('data.items.0.rekomendasi', null)
            ->assertJsonPath('data.items.0.sumber_forecast', 'Belum ada histori; isi perkiraan manual')
            ->assertJsonPath('data.items.0.status_stok', 'Belum ada laporan stok');
    }

    public function test_api_receipt_can_be_updated_until_every_ordered_carton_is_received(): void
    {
        [$forecast, $detail] = $this->buatForecast('Disetujui', 2000, 2000);
        $order = $this->buatPo($forecast, $detail, 2000);
        $order->update(['status' => 'Disetujui']);
        $shipment = Pengiriman::factory()->create([
            'id_po' => $order->id_po,
            'status' => 'Sampai di Gudang',
        ]);
        $shipmentDetail = DetailPengiriman::factory()->create([
            'id_pengiriman' => $shipment->id_pengiriman,
            'id_detail_po' => $order->detailPoRecordsAsPo->first()->id_detail_po,
            'jumlah_dikirim' => 2000,
        ]);
        $user = $this->buatPengguna('Distributor', $forecast->distributor);
        $receiptUrl = '/api/v1/shipments/'.$shipment->id_pengiriman.'/receipt';

        $this->actingAs($user)->postJson($receiptUrl, [
            'tanggal_terima' => '2026-12-01 10:00:00',
            'items' => [[
                'id_detail_pengiriman' => $shipmentDetail->id_detail_pengiriman,
                'jumlah_diterima' => 1500,
                'jumlah_baik' => 1500,
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('pengiriman', [
            'id_pengiriman' => $shipment->id_pengiriman,
            'status' => 'Diterima Sebagian',
        ]);
        $this->assertSame(0, EpoService::purchaseOrderSelesaiIds()->count());

        $completion = [
            'tanggal_terima' => '2026-12-02 10:00:00',
            'items' => [[
                'id_detail_pengiriman' => $shipmentDetail->id_detail_pengiriman,
                'jumlah_diterima' => 2000,
                'jumlah_baik' => 1950,
            ]],
        ];
        $this->actingAs($user)->postJson($receiptUrl, $completion)
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_terima');
        $completion['tanggal_terima'] = '2026-12-01 10:00:00';
        $this->postJson($receiptUrl, $completion)->assertOk();

        $this->assertDatabaseHas('pengiriman', [
            'id_pengiriman' => $shipment->id_pengiriman,
            'status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('detail_penerimaan', [
            'id_detail_pengiriman' => $shipmentDetail->id_detail_pengiriman,
            'jumlah_diterima' => 2000,
            'jumlah_baik' => 1950,
        ]);
        $this->assertDatabaseHas('milestone_pengiriman', [
            'id_pengiriman' => $shipment->id_pengiriman,
            'urutan' => 7,
            'nama_tahap' => 'Selesai',
        ]);
        $this->assertSame([$order->id_po], EpoService::purchaseOrderSelesaiIds()->all());
    }

    public function test_sku_without_network_history_is_marked_for_manual_forecast_input(): void
    {
        $distributor = Distributor::factory()->create();
        $user = $this->buatPengguna('Distributor', $distributor);
        Produk::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/forecasts/recommendations?periode=2027-02')
            ->assertOk()
            ->assertJsonPath('data.items.0.rata_rata_sell_out', null)
            ->assertJsonPath('data.items.0.rekomendasi', null)
            ->assertJsonPath('data.items.0.sumber_forecast', 'Belum ada histori; isi perkiraan manual');
    }

    /**
     * @return array{Forecast, DetailForecast}
     */
    private function buatForecast(string $status, int $usulan, ?int $disetujui = null): array
    {
        $distributor = Distributor::factory()->create(['nomor_mou' => 'MOU-UJI']);
        $fiscalYear = TahunFiskal::factory()->create();
        $forecast = Forecast::factory()->create([
            'id_distributor' => $distributor->id_distributor,
            'id_tahun_fiskal' => $fiscalYear->id_tahun_fiskal,
            'periode' => '2027-02-01',
            'status' => $status,
        ]);
        $detail = DetailForecast::factory()->create([
            'id_forecast' => $forecast->id_forecast,
            'id_produk' => Produk::factory(),
            'jumlah_karton' => $usulan,
            'jumlah_disetujui' => $disetujui,
        ]);

        return [$forecast, $detail];
    }

    private function buatPo(Forecast $forecast, DetailForecast $detail, int $jumlah): PurchaseOrder
    {
        $order = PurchaseOrder::factory()->create([
            'id_forecast' => $forecast->id_forecast,
            'status' => 'Diajukan',
        ]);
        DetailPo::factory()->create([
            'id_po' => $order->id_po,
            'id_produk' => $detail->id_produk,
            'jumlah_karton' => $jumlah,
        ]);

        return $order;
    }

    private function buatPengguna(string $peran, ?Distributor $distributor = null, ?string $nama = null): Pengguna
    {
        return Pengguna::factory()->create([
            'nama' => $nama ?? 'Pengguna '.$peran,
            'id_peran' => Peran::factory()->create(['nama_peran' => $peran])->id_peran,
            'id_distributor' => $distributor?->id_distributor,
        ]);
    }
}
