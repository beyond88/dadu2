<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Warehouse\WarehouseTransferService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The warehouse stock report carries a "Stock After" column so a transfer's
 * effect on the warehouse is visible on the report itself, rather than having
 * to open the warehouse page to see where the stock landed.
 */
class WarehouseStockReportBalanceTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;
    private Warehouse $from;
    private Warehouse $to;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name'     => 'Stock Report Tester',
            'email'    => 'stock_report_tester@example.test',
            'username' => 'stock_report_tester',
            'password' => Hash::make('secret123'),
            'status'   => User::STATUS_ACTIVE,
        ]);
        $this->user->assignRole(Role::where('name', 'Super Admin')->firstOrFail());

        $this->from = Warehouse::create(['name' => 'Report Source WH', 'status' => 'active']);
        $this->to   = Warehouse::create(['name' => 'Report Dest WH', 'status' => 'active']);
    }

    private function report(Warehouse $warehouse)
    {
        return $this->actingAs($this->user)
            ->get('/admin/reports/warehouse-stock?warehouse=' . $warehouse->id);
    }

    /** Rows for the page, newest first, as the controller hands them to the view. */
    private function rowsFor(Warehouse $warehouse)
    {
        return $this->report($warehouse)->viewData('histories')->getCollection();
    }

    private function stockFor(Product $product, Warehouse $warehouse, float $qty): ProductStock
    {
        return ProductStock::create([
            'product_id'   => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity'     => $qty,
            'price'        => $product->price,
            'manage_stock' => 1,
        ]);
    }

    private function plainProduct(): Product
    {
        return Product::create([
            'name'            => 'Report Regular Item',
            'sku'             => 'RPT-REG-' . uniqid(),
            'price'           => 50,
            'buying_price'    => 40,
            'stock'           => 0,
            'status'          => 1,
            'is_weight_based' => 0,
        ]);
    }

    private function barrelProduct(float $kgPerBarrel = 25): Product
    {
        return Product::create([
            'name'            => 'Report Barrel Oil',
            'sku'             => 'RPT-BRL-' . uniqid(),
            'price'           => 100,
            'buying_price'    => 80,
            'stock'           => 0,
            'status'          => 1,
            'is_weight_based' => 1,
            'kg_per_barrel'   => $kgPerBarrel,
            'barrel_label'    => 'Drum',
        ]);
    }

    private function transfer(ProductStock $stock, $qty): array
    {
        return app(WarehouseTransferService::class)->transfer([
            'from_warehouse_id' => $this->from->id,
            'to_warehouse_id'   => $this->to->id,
            'items'             => [['product_stock_id' => $stock->id, 'quantity' => $qty]],
        ]);
    }

    /** The source warehouse's remaining stock shows on the transfer's OUT row. */
    public function test_transfer_out_row_shows_remaining_stock(): void
    {
        $product = $this->plainProduct();
        $source  = $this->stockFor($product, $this->from, 10);

        $this->assertTrue($this->transfer($source, 4)['success']);

        $row = $this->rowsFor($this->from)->firstWhere('product_id', $product->id);

        $this->assertNotNull($row);
        $this->assertEquals(6.0, (float) $row->stock_after);
    }

    /** And the destination's IN row shows what it now holds. */
    public function test_transfer_in_row_shows_received_stock(): void
    {
        $product = $this->plainProduct();
        $source  = $this->stockFor($product, $this->from, 10);
        $this->stockFor($product, $this->to, 3);

        $this->assertTrue($this->transfer($source, 4)['success']);

        $row = $this->rowsFor($this->to)->firstWhere('product_id', $product->id);

        $this->assertEquals(7.0, (float) $row->stock_after);
    }

    /** Successive movements each show the balance at that point, not just the latest. */
    public function test_balance_is_rolled_back_across_earlier_rows(): void
    {
        $product = $this->plainProduct();
        $source  = $this->stockFor($product, $this->from, 10);

        $this->assertTrue($this->transfer($source, 2)['success']); // 10 → 8
        $this->assertTrue($this->transfer($source->fresh(), 3)['success']); // 8 → 5

        $rows = $this->rowsFor($this->from)
            ->where('product_id', $product->id)
            ->values();

        // Newest first: the 3-unit move landed on 5, the 2-unit move landed on 8.
        $this->assertEquals(5.0, (float) $rows[0]->stock_after);
        $this->assertEquals(8.0, (float) $rows[1]->stock_after);
    }

    /** Barrel stock is reported in kg, the unit the transfer was entered in. */
    public function test_weight_based_stock_is_rendered_in_kg(): void
    {
        $product = $this->barrelProduct(25);
        $source  = $this->stockFor($product, $this->from, 10); // 10 drums = 250 kg

        $this->assertTrue($this->transfer($source, 50)['success']); // 2 drums

        $row = $this->rowsFor($this->from)->firstWhere('product_id', $product->id);

        // 8 drums left, and the report must say 200 kg — not "8".
        $this->assertEquals(8.0, (float) $row->stock_after);

        $html = $this->report($this->from)->getContent();
        $this->assertStringContainsString('200 kg', $html);
        $this->assertStringContainsString('8 Drum', $html);
    }

    /** A product with no movements at all must not break the page. */
    public function test_report_renders_for_a_warehouse_with_no_history(): void
    {
        $this->report($this->to)->assertOk()->assertSee('Stock After');
    }

    /** The "all warehouses" mode balances per warehouse, not across them. */
    public function test_all_warehouses_mode_balances_each_warehouse_separately(): void
    {
        $product = $this->plainProduct();
        $source  = $this->stockFor($product, $this->from, 10);
        $this->stockFor($product, $this->to, 3);

        $this->assertTrue($this->transfer($source, 4)['success']);

        $rows = $this->actingAs($this->user)
            ->get('/admin/reports/warehouse-stock?warehouse=all')
            ->assertOk()
            ->viewData('histories')->getCollection()
            ->where('product_id', $product->id);

        $this->assertEquals(6.0, (float) $rows->firstWhere('warehouse_id', $this->from->id)->stock_after);
        $this->assertEquals(7.0, (float) $rows->firstWhere('warehouse_id', $this->to->id)->stock_after);
    }

    /**
     * The warehouse storage page is where a transfer's badge links to, so it
     * carries the same column off the same scope.
     */
    public function test_warehouse_storage_page_shows_stock_after(): void
    {
        $product = $this->barrelProduct(25);
        $source  = $this->stockFor($product, $this->from, 10); // 250 kg

        $this->assertTrue($this->transfer($source, 50)['success']); // 2 drums

        $rows = $this->actingAs($this->user)
            ->getJson(
                '/admin/warehouses/' . $this->from->id . '/show-storage-store-and-out?draw=1&start=0&length=10',
                ['X-Requested-With' => 'XMLHttpRequest'] // Yajra only serves JSON to ajax requests.
            )
            ->assertOk()
            ->json('data');

        $row = collect($rows)->firstWhere('product_id', $product->name);

        $this->assertNotNull($row, 'Transfer row missing from the warehouse storage table.');
        $this->assertStringContainsString('200 kg', $row['stock_after']);
        $this->assertStringContainsString('8 Drum', $row['stock_after']);
    }
}
