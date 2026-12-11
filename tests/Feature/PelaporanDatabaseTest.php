<?php

namespace Tests\Feature;

use App\Models\DetailForecast;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengiriman;
use App\Models\DetailPo;
use App\Models\Distributor;
use App\Models\Forecast;
use App\Models\PenerimaanBarang;
use App\Models\Pengguna;
use App\Models\Pengiriman;
use App\Models\Peran;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\SellIn;
use App\Models\SellOut;
use App\Models\StokGudang;
use App\Models\TahunFiskal;
use App\Models\Wilayah;
use App\Services\PelaporanService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PelaporanDatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-13 12:00:00'));
        if (DB::connection()->getDriverName() === 'mysql') {
            if (! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
                throw new \RuntimeException('Pengujian MySQL hanya boleh memakai database berakhiran _test.');
            }
            if (! Schema::hasTable('produk')) {
                $this->assertSame(0, Artisan::call('yoke:database-install'));
            }
        } else {
            $schema = json_decode(file_get_contents(database_path('schema/schema_erd.json')), true, flags: JSON_THROW_ON_ERROR);
            $tables = collect($schema['tables'])->keyBy('name');
            foreach ($tables as $name => $table) {
                Schema::create($name, function (Blueprint $blueprint) use ($table, $schema, $tables, $name) {
                    foreach ($table['attrs'] as $attribute) {
                        $column = $attribute['name'];
                        if ($attribute['pk']) {
                            $blueprint->bigIncrements($column);

                            continue;
                        }
                        $type = $attribute['type'];
                        $definition = match (true) {
                            $type === 'BIGINT' => $blueprint->unsignedBigInteger($column),
                            $type === 'INT' => $blueprint->integer($column),
                            $type === 'BOOLEAN' => $blueprint->boolean($column),
                            $type === 'DATE' => $blueprint->date($column),
                            $type === 'DATETIME' => $blueprint->dateTime($column),
                            $type === 'TEXT' => $blueprint->text($column),
                            str_starts_with($type, 'DECIMAL') => $blueprint->decimal($column, 15, 2),
                            default => $blueprint->string($column, (int) preg_replace('/\D/', '', $type)),
                        };
                        if ($attribute['nullable']) {
                            $definition->nullable();
                        }
                        if ($attribute['unique']) {
                            $definition->unique();
                        }
                        if ($attribute['fk']) {
                            $parent = $attribute['fk']['parent'];
                            $parentKey = collect($tables[$parent]['attrs'])->firstWhere('pk', true)['name'];
                            $blueprint->foreign($column)->references($parentKey)->on($parent)->restrictOnDelete()->restrictOnUpdate();
                        }
                    }
                    if (isset($schema['multi_unique'][$name])) {
                        $blueprint->unique($schema['multi_unique'][$name]);
                    }
                });
            }
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $this->travelBack();
        parent::tearDown();
    }

    private function penggunaDistributor(Distributor $distributor): Pengguna
    {
        $role = Peran::factory()->create(['nama_peran' => 'Distributor']);

        return Pengguna::factory()->create([
            'id_peran' => $role->getKey(),
            'id_distributor' => $distributor->getKey(),
        ]);
    }

    public function test_full_distribution_flow_from_fiscal_year_to_report_export(): void
    {
        Storage::fake('local');
        $account = fn (string $role) => Pengguna::factory()->create([
            'id_peran' => Peran::firstOrCreate(['nama_peran' => $role])->getKey(),
        ]);
        $admin = $account('Admin');
        $logistics = $account('Logistik Pusat');
        $sam = $account('SAM');
        $area = Wilayah::factory()->create(['nama_wilayah' => 'Sumatera Barat']);
        $company = Distributor::factory()->create([
            'id_wilayah' => $area->getKey(), 'nomor_mou' => 'MOU-TES-001',
        ]);
        $distributor = Pengguna::factory()->create([
            'id_peran' => Peran::firstOrCreate(['nama_peran' => 'Distributor'])->getKey(),
            'id_distributor' => $company->getKey(),
        ]);
        $product = Produk::factory()->create();
        $this->actingAs($admin)->postJson('/api/v1/admin/fiscal-years', [
            'tanggal_mulai' => '2026-10-01', 'tanggal_selesai' => '2027-09-30',
            'status' => 'Aktif', 'target_tahunan' => 120000, 'persen_seasonal' => 85,
        ])->assertCreated();

        $items = [['id_produk' => $product->getKey(), 'jumlah_karton' => 2000]];
        $forecast = $this->actingAs($distributor)->postJson('/api/v1/forecasts', [
            'periode' => '2027-01', 'items' => $items, 'submit' => true,
        ])->assertCreated()->json('data.id');
        $forecastLine = DetailForecast::where('id_forecast', $forecast)->sole();
        $this->actingAs($logistics)->postJson("/api/v1/forecasts/{$forecast}/approval", [
            'items' => [['id_detail_forecast' => $forecastLine->getKey(), 'jumlah_disetujui' => 2000]],
        ])->assertOk()->assertJsonPath('data.status', 'Disetujui');

        $order = $this->actingAs($distributor)->postJson('/api/v1/purchase-orders', [
            'id_forecast' => $forecast, 'items' => $items, 'submit' => true,
        ])->assertCreated()->json('data.id');
        $this->actingAs($logistics)->postJson("/api/v1/purchase-orders/{$order}/approval")
            ->assertOk()->assertJsonPath('data.status', 'Disetujui');
        $orderLine = DetailPo::where('id_po', $order)->sole();
        $shipment = $this->postJson('/api/v1/shipments', [
            'id_po' => $order, 'nomor_kontainer' => 'TES-ALUR-001',
            'eta_awal' => '2027-01-13', 'eta_terkini' => '2027-01-13',
            'items' => [['id_detail_po' => $orderLine->getKey(), 'jumlah_dikirim' => 2000]],
        ])->assertCreated()->json('data.id');
        $line = DetailPengiriman::where('id_pengiriman', $shipment)->sole();

        $this->travelTo(CarbonImmutable::parse('2027-01-13 14:00:00'));
        foreach (['Muat di Pelabuhan Asal', 'Dalam Perjalanan', 'Tiba di Pelabuhan Tujuan', 'Barang Diantar Jalur Darat', 'Barang Sudah Sampai'] as $index => $stage) {
            $this->postJson("/api/v1/shipments/{$shipment}/milestones", [
                'nama_tahap' => $stage, 'tanggal_pembaruan' => '2027-01-13 '.sprintf('%02d:00:00', 8 + $index),
            ])->assertCreated();
        }
        $invoiceUrl = "/api/v1/shipments/{$shipment}/invoice";
        $invoice = [
            'nomor_invoice' => 'INV-TES-001', 'nomor_do' => 'DO-TES-001',
            'tanggal_invoice' => '2027-01-13',
            'items' => [['id_detail_pengiriman' => $line->getKey(), 'jumlah_ditagih' => 1995]],
        ];
        $this->assertDatabaseMissing('sell_in', ['id_detail_pengiriman' => $line->getKey()]);
        $this->postJson($invoiceUrl, $invoice)->assertUnprocessable()->assertJsonValidationErrors('nomor_invoice');
        $receipt = $this->actingAs($distributor)->postJson("/api/v1/shipments/{$shipment}/receipt", [
            'tanggal_terima' => '2027-01-13 13:00:00',
            'items' => [['id_detail_pengiriman' => $line->getKey(), 'jumlah_diterima' => 2000, 'jumlah_baik' => 1990]],
        ])->assertCreated()->json('data.id_penerimaan');
        $this->get("/monitoring/detail/{$shipment}")->assertOk()
            ->assertSee('Tanda Terima Barang Elektronik')
            ->assertSee('GRN-2027-');
        $receivedLine = DetailPenerimaan::where('id_penerimaan', $receipt)->sole();
        $claim = $this->postJson('/api/v1/claims', [
            'id_penerimaan' => $receipt,
            'items' => [['id_detail_penerimaan' => $receivedLine->getKey(), 'jenis_kerusakan' => 'Penyok', 'jumlah' => 10]],
        ])->assertCreated()->json('data');
        $this->assertDatabaseMissing('sell_in', ['id_detail_pengiriman' => $line->getKey()]);
        $this->postJson($invoiceUrl, $invoice)->assertForbidden();
        $this->actingAs($logistics)->get("/monitoring/detail/{$shipment}")->assertOk()->assertSee('Simpan Invoice Sell-In');
        $this->postJson($invoiceUrl, array_replace($invoice, ['tanggal_invoice' => '2027-01-12']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_invoice');
        $excess = $invoice;
        $excess['items'][0]['jumlah_ditagih'] = 2001;
        $this->postJson($invoiceUrl, $excess)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->travelTo(CarbonImmutable::parse('2027-01-14 14:00:00'));
        $invoice['tanggal_invoice'] = '2027-01-14';
        $this->postJson($invoiceUrl, $invoice)->assertCreated();
        $this->postJson($invoiceUrl, $invoice)->assertUnprocessable()->assertJsonValidationErrors('nomor_invoice');
        $this->actingAs($distributor)->get("/monitoring/detail/{$shipment}")->assertOk()
            ->assertSee('INV-TES-001')->assertDontSee('Simpan Invoice Sell-In');
        $this->actingAs($sam)->post("/api/v1/claims/{$claim['id']}/verification", [
            'items' => [['id_detail_klaim' => $claim['items'][0]['id'], 'status_verifikasi' => 'Disetujui']],
            'signature' => UploadedFile::fake()->image('sam.png'), 'distributor_signer_name' => 'Gudang Tes',
            'distributor_signature' => UploadedFile::fake()->image('distributor.png'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.status', 'Menunggu Pemusnahan');
        $this->post("/api/v1/claims/{$claim['id']}/disposal", [
            'photos' => [UploadedFile::fake()->image('pemusnahan.jpg')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.status', 'Diteruskan ke Logistik');
        $this->actingAs($logistics)->postJson("/api/v1/claims/{$claim['id']}/resolution", [
            'hasil' => 'Selesai', 'bentuk_penyelesaian' => 'Potongan Piutang',
        ])->assertOk()->assertJsonPath('data.status', 'Selesai');

        $this->actingAs($distributor)->postJson('/api/v1/reports/sell-out', [
            'id_produk' => $product->getKey(), 'kanal' => 'Retail', 'jumlah' => 10, 'tanggal' => '2027-01-13',
        ])->assertCreated();
        foreach (['2027-01-12' => 20, '2027-01-14' => 2000] as $date => $qty) {
            $this->postJson('/api/v1/reports/stock', [
                'id_produk' => $product->getKey(), 'periode' => $date, 'stok_fisik' => $qty, 'stok_layak_jual' => $qty,
            ])->assertCreated();
        }
        $this->actingAs($sam)->getJson('/api/v1/reports/summary?mulai=2027-01-13&selesai=2027-01-13')
            ->assertOk()->assertJsonPath('data.0.sell_in', 0);
        $range = '?mulai=2027-01-13&selesai=2027-01-14';
        $this->actingAs($sam)->getJson('/api/v1/reports/summary'.$range)
            ->assertOk()->assertJsonPath('data.0.sell_in', 1995)->assertJsonPath('data.0.sell_out', 10)
            ->assertJsonPath('data.0.penerimaan_baik', 1990)->assertJsonPath('data.0.status', 'Sesuai');
        $csv = $this->get('/api/v1/reports/export'.$range)->assertOk()->streamedContent();
        $this->assertStringContainsString($product->kode_sku, $csv);
        $this->assertStringContainsString(';Sesuai', $csv);
        $this->get('/api/v1/reports/print'.$range)->assertOk()
            ->assertSee($product->kode_sku)
            ->assertSee('2027-01-13')
            ->assertSee('Sesuai');
    }

    public function test_reporting_api_requires_an_authenticated_user(): void
    {
        $this->getJson('/api/v1/reports/summary')->assertUnauthorized();
    }

    public function test_reporting_api_filters_dashboard_summary_and_export_by_product(): void
    {
        $company = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);
        $selectedProduct = Produk::factory()->create();
        $otherProduct = Produk::factory()->create();
        SellOut::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $selectedProduct->getKey(), 'tanggal' => '2026-11-12', 'jumlah' => 7,
        ]);
        SellOut::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $otherProduct->getKey(), 'tanggal' => '2026-11-12', 'jumlah' => 13,
        ]);
        $query = '?mulai=2026-11-01&selesai=2026-11-13&id_produk='.$selectedProduct->getKey();

        $this->actingAs($user)->getJson('/api/v1/reports/summary'.$query)
            ->assertOk()->assertJsonPath('meta.count', 1)->assertJsonPath('data.0.id_produk', $selectedProduct->getKey());
        $this->getJson('/api/v1/reports/dashboard'.$query)
            ->assertOk()->assertJsonPath('data.totals.sell_out', 7)
            ->assertJsonPath('data.stock_reconciliation.0.id_produk', $selectedProduct->getKey());
        $export = $this->get('/api/v1/reports/export'.$query)->assertOk()->streamedContent();
        $this->assertStringContainsString($selectedProduct->kode_sku, $export);
        $this->assertStringNotContainsString($otherProduct->kode_sku, $export);
    }

    public function test_distributor_reporting_api_is_scoped_to_its_company(): void
    {
        $company = Distributor::factory()->create();
        $other = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);

        $this->actingAs($user)->getJson('/api/v1/reports/summary?id_distributor='.$other->getKey())
            ->assertForbidden();
    }

    public function test_sam_reports_and_distributor_options_are_limited_to_its_area(): void
    {
        $outsideRegion = Wilayah::factory()->create(['nama_wilayah' => 'Riau']);
        $samRegion = Wilayah::factory()->create(['nama_wilayah' => 'Sumatera Barat']);
        $outside = Distributor::factory()->create(['id_wilayah' => $outsideRegion->getKey(), 'nama' => 'Distributor Luar Wilayah']);
        $inside = Distributor::factory()->create(['id_wilayah' => $samRegion->getKey(), 'nama' => 'Distributor Wilayah SAM']);
        $product = Produk::factory()->create();
        $sam = Pengguna::factory()->create(['id_peran' => Peran::factory()->create(['nama_peran' => 'SAM'])->getKey()]);

        foreach ([[$inside, 7], [$outside, 100]] as [$distributor, $quantity]) {
            $forecast = Forecast::factory()->create(['id_distributor' => $distributor->getKey()]);
            $po = PurchaseOrder::factory()->create(['id_forecast' => $forecast->getKey()]);
            $poLine = DetailPo::factory()->create(['id_po' => $po->getKey(), 'id_produk' => $product->getKey()]);
            $shipment = Pengiriman::factory()->create(['id_po' => $po->getKey()]);
            $shipmentLine = DetailPengiriman::factory()->create(['id_pengiriman' => $shipment->getKey(), 'id_detail_po' => $poLine->getKey(), 'jumlah_dikirim' => $quantity]);
            SellIn::factory()->create(['id_detail_pengiriman' => $shipmentLine->getKey(), 'jumlah' => $quantity, 'tanggal' => '2026-11-12']);
            SellOut::factory()->create(['id_distributor' => $distributor->getKey(), 'id_produk' => $product->getKey(), 'jumlah' => $quantity, 'tanggal' => '2026-11-12']);
            StokGudang::factory()->create([
                'id_distributor' => $distributor->getKey(), 'id_produk' => $product->getKey(),
                'periode' => '2026-11-13', 'stok_fisik' => $quantity + 2, 'stok_layak_jual' => $quantity,
            ]);
        }
        StokGudang::factory()->create([
            'id_distributor' => $inside->getKey(), 'id_produk' => $product->getKey(),
            'periode' => '2026-11-12', 'stok_fisik' => 40, 'stok_layak_jual' => 40,
        ]);

        $this->actingAs($sam)->get('/pelaporan')->assertOk()->assertSee('Laporan Penjualan Area');
        $this->getJson('/api/v1/reference/distributors')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inside->getKey());

        $this->getJson('/api/v1/reports/dashboard?mulai=2026-11-01&selesai=2026-11-13')->assertOk()
            ->assertJsonPath('data.totals.sell_in', 7)
            ->assertJsonPath('data.totals.sell_out', 7)
            ->assertJsonPath('data.trend.0.sell_in', 7)
            ->assertJsonPath('data.trend.0.sell_out', 7)
            ->assertJsonPath('data.stock_trend.0.stok_fisik', 9)
            ->assertJsonPath('data.stock_trend.0.stok_layak_jual', 7)
            ->assertJsonPath('data.stock_trend.0.snapshot_count', 1)
            ->assertJsonCount(1, 'data.stock_reconciliation');

        $this->getJson('/api/v1/reports/dashboard?mulai=2026-10-01&selesai=2026-11-12&id_produk='.$product->getKey())->assertOk()
            ->assertJsonPath('data.stock_trend.0.stok_fisik', null)
            ->assertJsonPath('data.stock_trend.1.stok_fisik', 40);

        foreach (['summary' => 1, 'sell-out' => 1, 'stock' => 2] as $report => $count) {
            $this->getJson('/api/v1/reports/'.$report)->assertOk()->assertJsonCount($count, 'data')
                ->assertDontSee($outside->nama);
        }

        $export = $this->get('/api/v1/reports/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($inside->nama, $export);
        $this->assertStringNotContainsString($outside->nama, $export);
        $this->get('/api/v1/reports/print')->assertOk()->assertSee($inside->nama)->assertDontSee($outside->nama);
        foreach (['dashboard', 'summary', 'sell-out', 'stock', 'export', 'print'] as $report) {
            $this->getJson('/api/v1/reports/'.$report.'?id_distributor='.$outside->getKey())->assertForbidden();
        }
    }

    public function test_reporting_api_persists_sell_out_and_stock_for_the_authenticated_company(): void
    {
        $company = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);
        $product = Produk::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/reports/sell-out', [
            'id_produk' => $product->getKey(), 'kanal' => 'Retail', 'jumlah' => 8, 'tanggal' => '2026-11-12',
        ])->assertCreated()->assertJsonPath('data.id_distributor', $company->getKey());
        $this->postJson('/api/v1/reports/stock', [
            'id_produk' => $product->getKey(), 'periode' => '2026-11-13', 'stok_fisik' => 20, 'stok_layak_jual' => 18,
        ])->assertCreated()->assertJsonPath('data.id_distributor', $company->getKey());

        $this->assertDatabaseCount('sell_out', 1);
        $this->assertDatabaseCount('stok_gudang', 1);
        $this->assertDatabaseCount('log_aktivitas', 2);
        $this->assertDatabaseHas('sell_out', [
            'id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'jumlah' => 8,
        ]);
    }

    public function test_sell_out_history_is_filtered_scoped_and_paginated(): void
    {
        $company = Distributor::factory()->create();
        $otherCompany = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);
        $product = Produk::factory()->create();
        $otherProduct = Produk::factory()->create();
        SellOut::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'tanggal' => '2026-11-10', 'jumlah' => 10,
        ]);
        SellOut::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'tanggal' => '2026-11-12', 'jumlah' => 12,
        ]);
        SellOut::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $otherProduct->getKey(), 'tanggal' => '2026-11-12', 'jumlah' => 99,
        ]);
        SellOut::factory()->create([
            'id_distributor' => $otherCompany->getKey(), 'id_produk' => $product->getKey(), 'tanggal' => '2026-11-12', 'jumlah' => 88,
        ]);
        $url = '/api/v1/reports/sell-out?mulai=2026-11-01&selesai=2026-11-13&id_produk='.$product->getKey().'&per_page=1';

        $this->actingAs($user)->getJson($url.'&page=1')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.jumlah', 12)
            ->assertJsonPath('data.0.distributor.nama', $company->nama)
            ->assertJsonPath('data.0.produk.kode_sku', $product->kode_sku);
        $this->getJson($url.'&page=2')->assertOk()
            ->assertJsonPath('data.0.jumlah', 10)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_stock_history_returns_filtered_snapshots_and_validates_page_size(): void
    {
        $company = Distributor::factory()->create();
        $otherCompany = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);
        $product = Produk::factory()->create();
        $otherProduct = Produk::factory()->create();
        StokGudang::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-11-10',
            'stok_fisik' => 30, 'stok_layak_jual' => 25,
        ]);
        StokGudang::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-11-12',
            'stok_fisik' => 40, 'stok_layak_jual' => 35,
        ]);
        StokGudang::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $otherProduct->getKey(), 'periode' => '2026-11-12',
            'stok_fisik' => 90, 'stok_layak_jual' => 80,
        ]);
        StokGudang::factory()->create([
            'id_distributor' => $otherCompany->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-11-12',
            'stok_fisik' => 70, 'stok_layak_jual' => 65,
        ]);
        $url = '/api/v1/reports/stock?mulai=2026-11-01&selesai=2026-11-13&id_produk='.$product->getKey();

        $this->actingAs($user)->getJson($url)->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.periode', '2026-11-12')
            ->assertJsonPath('data.0.stok_fisik', 40)
            ->assertJsonPath('data.0.stok_layak_jual', 35)
            ->assertJsonPath('data.0.distributor.nama', $company->nama);
        $this->getJson($url.'&per_page=101')->assertUnprocessable();
    }

    public function test_reporting_default_includes_sales_from_start_of_calendar_year(): void
    {
        $company = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);
        SellOut::factory()->create(['id_distributor' => $company->getKey(), 'tanggal' => '2026-01-02', 'jumlah' => 7]);
        SellOut::factory()->create(['id_distributor' => $company->getKey(), 'tanggal' => '2025-12-31', 'jumlah' => 99]);
        SellOut::factory()->create(['id_distributor' => $company->getKey(), 'tanggal' => '2026-11-14', 'jumlah' => 99]);

        $this->actingAs($user)->get('/pelaporan')->assertOk()
            ->assertSee('data-start="2026-01-01"', false)->assertSee('data-end="2026-11-13"', false);
        $this->getJson('/api/v1/reports/dashboard')->assertOk()
            ->assertJsonPath('data.period.start', '2026-01-01')
            ->assertJsonPath('data.period.end', '2026-11-13')
            ->assertJsonPath('data.totals.sell_out', 7);
    }

    public function test_reporting_api_rejects_a_period_outside_selected_fiscal_year(): void
    {
        $company = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);
        $year = TahunFiskal::factory()->create([
            'tanggal_mulai' => '2026-10-01', 'tanggal_selesai' => '2027-09-30',
        ]);

        $this->actingAs($user)->getJson('/api/v1/reports/summary?mulai=2026-09-30&selesai=2026-10-31&id_tahun_fiskal='.$year->getKey())
            ->assertUnprocessable();
    }

    public function test_preview_page_loads_as_a_client_of_the_reporting_api(): void
    {
        $company = Distributor::factory()->create();
        $user = $this->penggunaDistributor($company);

        $this->actingAs($user)->get('/pelaporan')->assertOk()
            ->assertSee('/api/v1/reports/dashboard')
            ->assertSee('/api/v1/reports/sell-out')
            ->assertSee('/api/v1/reports/stock')
            ->assertSee('Simpan Sell-Out')
            ->assertSee('Simpan Catatan Stok')
            ->assertDontSee('Pelaporan & Stok (MySQL)')
            ->assertDontSee('MHD. Hasbi');
        $this->post('/pelaporan/sell-out')->assertNotFound();
        $this->get('/pelaporan/ekspor')->assertNotFound();
    }

    public function test_negative_sell_out_is_rejected_without_persistence(): void
    {
        $company = Distributor::factory()->create();
        $product = Produk::factory()->create();
        $user = $this->penggunaDistributor($company);
        $this->actingAs($user)->postJson('/api/v1/reports/sell-out', [
            'id_produk' => $product->getKey(), 'kanal' => 'Retail', 'jumlah' => -1, 'tanggal' => '2026-11-12',
        ])->assertUnprocessable()->assertJsonValidationErrors('jumlah');
        $this->assertDatabaseCount('sell_out', 0);
    }

    public function test_saleable_stock_above_physical_stock_is_rejected(): void
    {
        $company = Distributor::factory()->create();
        $product = Produk::factory()->create();
        $user = $this->penggunaDistributor($company);
        $this->actingAs($user)->postJson('/api/v1/reports/stock', [
            'id_produk' => $product->getKey(), 'periode' => '2026-11-12', 'stok_fisik' => 100, 'stok_layak_jual' => 101,
        ])->assertUnprocessable()->assertJsonValidationErrors('stok_layak_jual');
        $this->assertDatabaseCount('stok_gudang', 0);
    }

    public function test_stock_snapshot_is_updated_without_duplicate_rows(): void
    {
        $company = Distributor::factory()->create();
        $product = Produk::factory()->create();
        $user = $this->penggunaDistributor($company);
        $payload = ['id_produk' => $product->getKey(), 'periode' => '2026-11-12', 'stok_fisik' => 100, 'stok_layak_jual' => 95];
        $this->actingAs($user)->postJson('/api/v1/reports/stock', $payload)->assertCreated();
        $payload['stok_fisik'] = 99;
        $payload['stok_layak_jual'] = 94;
        $this->postJson('/api/v1/reports/stock', $payload)->assertCreated();
        $this->assertDatabaseCount('stok_gudang', 1);
        $this->assertDatabaseHas('stok_gudang', [...$payload, 'id_distributor' => $company->getKey()]);
    }

    public function test_distributor_cannot_read_or_write_another_company(): void
    {
        $company = Distributor::factory()->create();
        $other = Distributor::factory()->create();
        $product = Produk::factory()->create();
        $user = $this->penggunaDistributor($company);
        $this->actingAs($user)->getJson('/api/v1/reports/summary?id_distributor='.$other->getKey())->assertForbidden();
        $this->postJson('/api/v1/reports/sell-out', [
            'id_distributor' => $other->getKey(), 'id_produk' => $product->getKey(), 'tanggal' => '2026-11-12', 'jumlah' => 5, 'kanal' => 'Retail',
        ])->assertCreated();
        $this->assertDatabaseHas('sell_out', ['id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'jumlah' => 5]);
        $this->assertDatabaseMissing('sell_out', ['id_distributor' => $other->getKey()]);
    }

    public function test_admin_and_logistics_cannot_open_or_export_reports(): void
    {
        foreach (['Admin', 'Logistik Pusat'] as $roleName) {
            $role = Peran::firstOrCreate(['nama_peran' => $roleName]);
            $user = Pengguna::factory()->create(['id_peran' => $role->getKey()]);
            $this->actingAs($user)->get('/pelaporan')->assertForbidden();
            foreach (['dashboard', 'summary', 'sell-out', 'stock', 'export', 'print'] as $endpoint) {
                $this->getJson('/api/v1/reports/'.$endpoint)->assertForbidden();
            }
            $this->postJson('/api/v1/reports/sell-out', [])->assertForbidden();
            $this->postJson('/api/v1/reports/stock', [])->assertForbidden();
        }
    }

    public function test_reporting_page_opens_in_production_for_distributor_and_sam_only(): void
    {
        $this->app->instance('env', 'production');
        $company = Distributor::factory()->create();
        $this->actingAs($this->penggunaDistributor($company))->get('/pelaporan')->assertOk();
        $sam = Pengguna::factory()->create(['id_peran' => Peran::firstOrCreate(['nama_peran' => 'SAM'])->getKey()]);
        $this->actingAs($sam)->get('/pelaporan')->assertOk();
        $admin = Pengguna::factory()->create(['id_peran' => Peran::firstOrCreate(['nama_peran' => 'Admin'])->getKey()]);
        $this->actingAs($admin)->get('/pelaporan')->assertForbidden();
        // Endpoint diagnostik basis data tetap khusus lingkungan lokal.
        $this->actingAs($admin)->getJson('/integrasi-database/status')->assertForbidden();
    }

    public function test_report_uses_received_good_stock_and_latest_snapshot(): void
    {
        $company = Distributor::factory()->create();
        $product = Produk::factory()->create();
        $forecast = Forecast::factory()->create(['id_distributor' => $company->getKey()]);
        DetailForecast::factory()->create(['id_forecast' => $forecast->getKey(), 'id_produk' => $product->getKey()]);
        $po = PurchaseOrder::factory()->create(['id_forecast' => $forecast->getKey()]);
        $poLine = DetailPo::factory()->create(['id_po' => $po->getKey(), 'id_produk' => $product->getKey()]);
        $shipment = Pengiriman::factory()->create(['id_po' => $po->getKey()]);
        $shipmentLine = DetailPengiriman::factory()->create(['id_pengiriman' => $shipment->getKey(), 'id_detail_po' => $poLine->getKey(), 'jumlah_dikirim' => 500]);
        $receipt = PenerimaanBarang::factory()->create(['id_pengiriman' => $shipment->getKey(), 'tanggal_terima' => '2026-11-05 10:00:00']);
        DetailPenerimaan::factory()->create(['id_penerimaan' => $receipt->getKey(), 'id_detail_pengiriman' => $shipmentLine->getKey(), 'jumlah_diterima' => 500, 'jumlah_baik' => 200]);
        SellIn::factory()->create(['id_detail_pengiriman' => $shipmentLine->getKey(), 'jumlah' => 500, 'tanggal' => '2026-11-01']);
        SellOut::factory()->create(['id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'jumlah' => 100, 'tanggal' => '2026-11-10']);
        StokGudang::factory()->create(['id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-10-31', 'stok_fisik' => 1100, 'stok_layak_jual' => 1000]);
        StokGudang::factory()->create(['id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-11-11', 'stok_fisik' => 1400, 'stok_layak_jual' => 1100]);
        StokGudang::factory()->create(['id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-11-13', 'stok_fisik' => 1400, 'stok_layak_jual' => 1100]);
        $row = app(PelaporanService::class)->summary('2026-11-01', '2026-11-13', $company->getKey())->sole();
        $this->assertSame(500, $row['sell_in']);
        $this->assertEquals(1100, $row['ekspektasi_layak_jual']);
        $this->assertSame(1400, $row['stok_fisik']);
        $this->assertSame(0, $row['selisih']);
        $this->assertSame('Sesuai', $row['status']);
    }

    public function test_missing_opening_balance_is_not_silently_assumed_zero(): void
    {
        $stock = StokGudang::factory()->create(['periode' => '2026-11-13']);
        $row = app(PelaporanService::class)->summary('2026-11-01', '2026-11-13', $stock->id_distributor)->sole();
        $this->assertNull($row['ekspektasi_layak_jual']);
        $this->assertNull($row['selisih']);
        $this->assertSame('Perlu saldo awal', $row['status']);
    }

    public function test_reconciliation_flags_negative_expected_stock(): void
    {
        $opening = StokGudang::factory()->create([
            'periode' => '2026-10-31', 'stok_fisik' => 20, 'stok_layak_jual' => 20,
        ]);
        $filter = ['id_distributor' => $opening->id_distributor, 'id_produk' => $opening->id_produk];
        SellOut::factory()->create([...$filter, 'tanggal' => '2026-11-12', 'jumlah' => 25]);
        StokGudang::factory()->create([...$filter, 'periode' => '2026-11-13', 'stok_fisik' => 2, 'stok_layak_jual' => 2]);

        $row = app(PelaporanService::class)->summary('2026-11-01', '2026-11-13', $opening->id_distributor)->sole();

        $this->assertEquals(-5, $row['ekspektasi_layak_jual']);
        $this->assertSame(7, $row['selisih']);
        $this->assertSame('Stok hasil hitung negatif', $row['status']);
    }

    public function test_reconciliation_requires_a_snapshot_on_the_period_end_date(): void
    {
        $stock = StokGudang::factory()->create([
            'periode' => '2026-10-31', 'stok_fisik' => 90, 'stok_layak_jual' => 80,
        ]);

        $row = app(PelaporanService::class)->summary('2026-11-01', '2026-11-13', $stock->id_distributor)->sole();

        $this->assertSame('2026-10-31', $row['tanggal_stok']);
        $this->assertSame(80, $row['ekspektasi_layak_jual']);
        $this->assertNull($row['selisih']);
        $this->assertSame('Perlu stok akhir periode', $row['status']);
    }

    public function test_reconciliation_includes_good_receipt_on_period_end_and_excludes_damaged_units(): void
    {
        $company = Distributor::factory()->create();
        $product = Produk::factory()->create();
        $forecast = Forecast::factory()->create(['id_distributor' => $company->getKey()]);
        DetailForecast::factory()->create(['id_forecast' => $forecast->getKey(), 'id_produk' => $product->getKey()]);
        $po = PurchaseOrder::factory()->create(['id_forecast' => $forecast->getKey()]);
        $poLine = DetailPo::factory()->create(['id_po' => $po->getKey(), 'id_produk' => $product->getKey()]);
        $shipment = Pengiriman::factory()->create(['id_po' => $po->getKey()]);
        $shipmentLine = DetailPengiriman::factory()->create([
            'id_pengiriman' => $shipment->getKey(), 'id_detail_po' => $poLine->getKey(), 'jumlah_dikirim' => 20,
        ]);
        $receipt = PenerimaanBarang::factory()->create([
            'id_pengiriman' => $shipment->getKey(), 'tanggal_terima' => '2026-11-13 23:59:59',
        ]);
        DetailPenerimaan::factory()->create([
            'id_penerimaan' => $receipt->getKey(), 'id_detail_pengiriman' => $shipmentLine->getKey(),
            'jumlah_diterima' => 20, 'jumlah_baik' => 15,
        ]);
        StokGudang::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-10-31',
            'stok_fisik' => 100, 'stok_layak_jual' => 100,
        ]);
        StokGudang::factory()->create([
            'id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'periode' => '2026-11-13',
            'stok_fisik' => 115, 'stok_layak_jual' => 115,
        ]);

        $row = app(PelaporanService::class)->summary('2026-11-01', '2026-11-13', $company->getKey())->sole();

        $this->assertSame(15, $row['penerimaan_baik']);
        $this->assertSame(115, $row['ekspektasi_layak_jual']);
        $this->assertSame(0, $row['selisih']);
        $this->assertSame('Sesuai', $row['status']);
    }

    public function test_export_reads_real_rows_and_escapes_spreadsheet_formulas(): void
    {
        $company = Distributor::factory()->create(['nama' => '=1+1']);
        $product = Produk::factory()->create();
        SellOut::factory()->create(['id_distributor' => $company->getKey(), 'id_produk' => $product->getKey(), 'tanggal' => '2026-11-12', 'jumlah' => 25]);
        $user = $this->penggunaDistributor($company);
        $response = $this->actingAs($user)->get('/api/v1/reports/export?mulai=2026-11-01&selesai=2026-11-13');
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString($product->nama_produk, $csv);
        $this->assertStringContainsString(';25;', $csv);
    }
}
