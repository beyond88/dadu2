<?php
namespace Tests\Feature;

use App\Models\Lc;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LcNameTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::create([
            'name' => 'LC Tester', 'email' => 'lc_tester@example.test',
            'username' => 'lc_tester', 'password' => Hash::make('x'), 'status' => User::STATUS_ACTIVE,
        ]);
        $this->user->assignRole(Role::where('name', 'Super Admin')->firstOrFail());
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'LC-2026-001 Global Name',
            'usd_rate' => 120,
            'items' => [
                ['name' => 'Cotton Yarn', 'dollar_price' => 1000],
                ['name' => 'Dye Chemicals', 'dollar_price' => 500],
            ],
            'expenses' => [
                ['expense_name' => 'Bank charge', 'amount' => 2000],
            ],
        ], $override);
    }

    /** @test */
    public function a_dedicated_global_name_is_stored_not_the_joined_item_names()
    {
        $this->actingAs($this->user)->post('/admin/lcs', $this->payload())->assertRedirect(route('admin.lcs.index'));

        $lc = Lc::latest('id')->first();
        echo 'stored name: ' . $lc->name . PHP_EOL;
        echo 'items: ' . $lc->items->pluck('name')->implode(' | ') . PHP_EOL;
        echo 'dollar_price: ' . $lc->dollar_price . ' | bdt: ' . $lc->lc_amount_bdt
            . ' | expense: ' . $lc->total_expense . ' | final: ' . $lc->final_cost
            . ' | per$: ' . $lc->per_dollar_cost . PHP_EOL;

        $this->assertSame('LC-2026-001 Global Name', $lc->name);
        $this->assertStringNotContainsString('Cotton Yarn', $lc->name);
        // Existing calculations must be untouched.
        $this->assertEquals(1500, $lc->dollar_price);
        $this->assertEquals(180000, $lc->lc_amount_bdt);
        $this->assertEquals(2000, $lc->total_expense);
        $this->assertEquals(182000, $lc->final_cost);
        $this->assertEquals(121.3333, round($lc->per_dollar_cost, 4));
        $this->assertCount(2, $lc->items);
    }

    /** @test */
    public function the_name_is_required()
    {
        $this->actingAs($this->user)
            ->post('/admin/lcs', $this->payload(['name' => '']))
            ->assertSessionHasErrors('name');
    }

    /** @test */
    public function updating_keeps_the_global_name_editable_and_items_intact()
    {
        $this->actingAs($this->user)->post('/admin/lcs', $this->payload());
        $lc = Lc::latest('id')->first();

        $this->put('/admin/lcs/' . $lc->id, $this->payload([
            'name' => 'LC-2026-001 Renamed',
            'items' => [['name' => 'Only Item', 'dollar_price' => 200]],
        ]))->assertRedirect(route('admin.lcs.index'));

        $lc->refresh()->load('items');
        echo 'renamed to: ' . $lc->name . ' | items: ' . $lc->items->pluck('name')->implode(', ') . PHP_EOL;
        $this->assertSame('LC-2026-001 Renamed', $lc->name);
        $this->assertCount(1, $lc->items);
    }

    /** @test */
    public function list_show_and_forms_render()
    {
        $this->actingAs($this->user)->post('/admin/lcs', $this->payload());
        $lc = Lc::latest('id')->first();

        foreach (['/admin/lcs', '/admin/lcs/create', '/admin/lcs/' . $lc->id, '/admin/lcs/' . $lc->id . '/edit'] as $url) {
            $status = $this->get($url)->getStatusCode();
            echo str_pad($url, 30) . ' -> ' . $status . PHP_EOL;
            $this->assertSame(200, $status, $url);
        }

        $edit = $this->get('/admin/lcs/' . $lc->id . '/edit')->getContent();
        echo 'edit prefills global name: '
            . (strpos($edit, 'value="LC-2026-001 Global Name"') !== false ? 'yes' : 'NO') . PHP_EOL;
        $this->assertStringContainsString('value="LC-2026-001 Global Name"', $edit);

        $show = $this->get('/admin/lcs/' . $lc->id)->getContent();
        echo 'show header uses global name: ' . (strpos($show, '<h4 class="page-title">LC-2026-001 Global Name</h4>') !== false ? 'yes' : 'NO') . PHP_EOL;
    }

    /** @test */
    public function legacy_rows_keep_their_existing_name()
    {
        // A pre-change row whose name is the old joined string.
        $legacy = Lc::create([
            'name' => 'Cotton Yarn, Dye Chemicals', 'dollar_price' => 1500, 'usd_rate' => 120,
            'lc_amount_bdt' => 180000, 'total_expense' => 2000, 'final_cost' => 182000,
            'per_dollar_cost' => 121.3333, 'created_by' => $this->user->id, 'updated_by' => $this->user->id,
        ]);

        $html = $this->actingAs($this->user)->get('/admin/lcs/' . $legacy->id . '/edit')->getContent();
        echo 'legacy name preserved & editable: '
            . (strpos($html, 'value="Cotton Yarn, Dye Chemicals"') !== false ? 'yes' : 'NO') . PHP_EOL;
        $this->assertStringContainsString('value="Cotton Yarn, Dye Chemicals"', $html);
    }
}
