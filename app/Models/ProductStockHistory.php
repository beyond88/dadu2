<?php

namespace App\Models;

use App\Traits\CreatedByRelationship;
use App\Traits\CreatedUpdatedBy;
use App\Traits\ProductRelationship;
use App\Traits\UpdatedByRelationship;
use App\Traits\WarehouseRelationship;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ProductStockHistory extends Model
{
    use HasFactory, CreatedUpdatedBy, ProductRelationship, WarehouseRelationship, CreatedByRelationship, UpdatedByRelationship;

    protected $guarded = ['id'];

    const TYPE_IN   = 'in';
    const TYPE_OUT  = 'out';

    const ACTION_FROM_STOCK_UPDATE      = 'stock_update';
    const ACTION_FROM_PURCHASE_RECEIVE  = 'purchase_receive';
    const ACTION_FROM_PURCHASE_RETURN   = 'purchase_return';
    const ACTION_FROM_INVOICE           = 'invoice';
    const ACTION_FROM_INVOICE_RETURN    = 'invoice_return';
    const ACTION_FROM_FREE_ITEM         = 'free_item';
    const ACTION_FROM_TRANSFER_OUT      = 'transfer_out';
    const ACTION_FROM_TRANSFER_IN       = 'transfer_in';
    const ACTION_FROM_DAMAGE            = 'damage';
    const ACTION_FROM_LOSS              = 'loss';

    /**
     * Select `stock_after` — the warehouse's stock of that product once the
     * movement on the row had been applied.
     *
     * Anchored to live product_stocks and rolled backwards over later movements
     * rather than summed forwards from history, so the newest row always agrees
     * with the warehouse page even where stock predates history tracking. The
     * inner sum is deliberately unfiltered: movements outside a report's date
     * range still moved real stock. Ties on created_at break by id, which is why
     * callers must order by both.
     *
     * Shared by the warehouse stock report and the warehouse storage page.
     */
    public function scopeWithStockAfter($query)
    {
        $t  = \Illuminate\Support\Facades\DB::getTablePrefix() . 'product_stock_histories';
        $ps = \Illuminate\Support\Facades\DB::getTablePrefix() . 'product_stocks';

        // A product can hold several stock rows in one warehouse (batches), and
        // the balance is against the warehouse total, so sum them.
        $stockNow = "coalesce((select sum(stock.quantity) from {$ps} as stock
                               where stock.warehouse_id = {$t}.warehouse_id
                                 and stock.product_id = {$t}.product_id), 0)";

        $newerMovements = "(select coalesce(sum(case when newer.type = ? then newer.quantity else -newer.quantity end), 0)
                            from {$t} as newer
                            where newer.warehouse_id = {$t}.warehouse_id
                              and newer.product_id = {$t}.product_id
                              and (newer.created_at > {$t}.created_at
                                   or (newer.created_at = {$t}.created_at and newer.id > {$t}.id)))";

        return $query->selectRaw("({$stockNow} - {$newerMovements}) as stock_after", [self::TYPE_IN]);
    }

    public function product_stock()
    {
        return $this->belongsTo(ProductStock::class);
    }
    public function historyFrom() : MorphTo
    {
        return $this->morphTo('history_from');
    }
}
