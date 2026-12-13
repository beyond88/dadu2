<?php
namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Warehouse;
use App\Services\Warehouse\WarehouseTransferService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Sold-by-weight products are entered in kg on the transfer form but stocked
 * in barrels, so the service must convert before moving stock.
 */
class WarehouseTransferBarrelTest extends TestCase
{
    use DatabaseTransactions;

    private WarehouseTransferService $service;
    private Warehouse $from;
    private Warehouse $to;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(WarehouseTransferService::class);
        $this->from = Warehouse::create(['name' => 'Transfer Source WH', 'status' => 'active']);
        $this->to   = Warehouse::create(['name' => 'Transfer Dest WH', 'status' => 'active']);
    }

    private function barrelProduct(float $kgPerBarrel = 25): Product
    {
        return Product::create([
            'name'            => 'Barrel Oil Test',
            'sku'             => 'BRL-TEST-' . uniqid(),
            'price'           => 100,
            'buying_price'    => 80,
            'stock'           => 0,
            'status'          => 1,
            'is_weight_based' => 1,
            'kg_per_barrel'   => $kgPerBarrel,
            'barrel_label'    => 'Drum',
        ]);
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

    private function transfer(ProductStock $stock, $qty): array
    {
        return $this->service->transfer([
            'from_warehouse_id' => $this->from->id,
            'to_warehouse_id'   => $this->to->id,
            'items'             => [['product_stock_id' => $stock->id, 'quantity' => $qty]],
        ]);
    }

    /** 25 kg of a 25 kg/barrel product must move 1 barrel, not 25. */
    public function test_kg_quantity_is_converted_to_barrels(): void
    {
        $product = $this->barrelProduct(25);
        $source  = $this->stockFor($product, $this->from, 10); // 10 barrels = 250 kg

        $result = $this->transfer($source, 25);

        $this->assertTrue($result['success'], implode(' | ', $result['errors']));
        $this->assertEquals(9.0, (float) $source->fresh()->quantity);

        $dest = ProductStock::where('product_id', $product->id)
            ->where('warehouse_id', $this->to->id)->first();

        $this->assertNotNull($dest);
        $this->assertEquals(1.0, (float) $dest->quantity);
    }

    /** 75 kg with a 25 kg barrel is 3 barrels. */
    public function test_multiple_barrels_are_converted(): void
    {
        $product = $this->barrelProduct(25);
        $source  = $this->stockFor($product, $this->from, 10);

        $this->assertTrue($this->transfer($source, 75)['success']);
        $this->assertEquals(7.0, (float) $source->fresh()->quantity);
    }

    /** Availability is compared in kg: 2 barrels = 50 kg, so 75 kg must fail. */
    public function test_availability_is_compared_in_kg(): void
    {
        $product = $this->barrelProduct(25);
        $source  = $this->stockFor($product, $this->from, 2); // 50 kg

        $result = $this->transfer($source, 75);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('available 50 kg', $result['errors'][0]);
        $this->assertEquals(2.0, (float) $source->fresh()->quantity);
    }

    /** A partial barrel is still rejected. */
    public function test_partial_barrel_is_rejected(): void
    {
        $product = $this->barrelProduct(25);
        $source  = $this->stockFor($product, $this->from, 10);

        $result = $this->transfer($source, 30);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('multiple of', $result['errors'][0]);
        $this->assertEquals(10.0, (float) $source->fresh()->quantity);
    }

    /** Non weight-based products keep the plain 1:1 movement. */
    public function test_regular_product_moves_unit_for_unit(): void
    {
        $product = Product::create([
            'name'            => 'Regular Item Test',
            'sku'             => 'REG-TEST-' . uniqid(),
            'price'           => 50,
            'buying_price'    => 40,
            'stock'           => 0,
            'status'          => 1,
            'is_weight_based' => 0,
        ]);
        $source = $this->stockFor($product, $this->from, 10);

        $this->assertTrue($this->transfer($source, 4)['success']);
        $this->assertEquals(6.0, (float) $source->fresh()->quantity);

        $dest = ProductStock::where('product_id', $product->id)
            ->where('warehouse_id', $this->to->id)->first();
        $this->assertEquals(4.0, (float) $dest->quantity);
    }
}
