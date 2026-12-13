<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Stock is valued at what it cost to buy, not at what it would sell for.
 */
class ProductStockValueTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name'     => 'Stock Value Tester',
            'email'    => 'stock_value_tester@example.test',
            'username' => 'stock_value_tester',
            'password' => Hash::make('secret123'),
            'status'   => User::STATUS_ACTIVE,
        ]);
        $this->user->assignRole(Role::where('name', 'Super Admin')->firstOrFail());
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name'            => 'Stock Value Item',
            'sku'             => 'SV-' . uniqid(),
            'price'           => 500,
            'buying_price'    => 100,
            'stock'           => 5,
            'status'          => 1,
            'is_weight_based' => 0,
        ], $attributes));
    }

    /** Buying price times quantity — the selling price does not come into it. */
    public function test_stock_value_uses_the_buying_price(): void
    {
        $product = $this->product(['buying_price' => 100, 'price' => 500, 'stock' => 5]);

        $this->assertEquals(500.0, (float) $product->stock_value);
    }

    /** buying_price is per kg for barrel products, while stock counts barrels. */
    public function test_weight_based_stock_value_converts_per_kg_price(): void
    {
        $product = $this->product([
            'is_weight_based' => 1,
            'kg_per_barrel'   => 20,
            'buying_price'    => 10,   // per kg → 200 per barrel
            'price'           => 900,
            'stock'           => 3,
        ]);

        $this->assertEquals(600.0, (float) $product->stock_value);
    }

    /**
     * With no buying price the stock is worth 0, not its retail value — the old
     * average_cost fallback to `price` is what inflated the products page total.
     */
    public function test_a_product_without_a_buying_price_is_not_valued_at_retail(): void
    {
        $product = $this->product(['buying_price' => null, 'price' => 500, 'stock' => 10]);

        $this->assertEquals(0.0, (float) $product->stock_value);
    }

    /** The Total Stock Quantity card was dropped from the products page. */
    public function test_products_page_drops_the_stock_quantity_card(): void
    {
        $response = $this->actingAs($this->user)->get('/admin/products')->assertOk();

        // Matching the card markup, not the bare label: the layout ships the whole
        // custom lang file to the browser in window._translations, so every label
        // appears in the page source whether it is rendered or not.
        $response->assertSee('<h6 class="text-white mb-2">Total Stock Value</h6>', false)
            ->assertSee('<h6 class="text-white mb-2">Total Products</h6>', false)
            ->assertDontSee('<h6 class="text-white mb-2">Total Stock Quantity</h6>', false);
    }
}
