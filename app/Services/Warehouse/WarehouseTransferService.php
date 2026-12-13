<?php

namespace App\Services\Warehouse;

use Throwable;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductStockHistory;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Traits\ProductStockHistoryTrait;

class WarehouseTransferService
{
    use ProductStockHistoryTrait;

    /**
     * Validate and execute a multi-product warehouse transfer.
     *
     * The form collects the quantity in kg for sold-by-weight ("barrel")
     * products, but stock is held in barrels — see
     * InvoiceService::toBarrelQuantity(). Every quantity is therefore converted
     * to the stock base unit before it touches product_stocks, otherwise 25 kg
     * would move 25 barrels.
     *
     * @param array $data  [from_warehouse_id, to_warehouse_id, notes, items[]]
     * @return array  ['success' => bool, 'errors' => [], 'transfer' => WarehouseTransfer|null]
     */
    public function transfer(array $data): array
    {
        $fromId = $data['from_warehouse_id'];
        $toId   = $data['to_warehouse_id'];
        $items  = $data['items'] ?? [];

        // ── Pre-validate all rows before touching the DB ─────────────
        $errors = [];
        foreach ($items as $i => $item) {
            $productStockId = $item['product_stock_id'] ?? null;
            $qty            = (float) ($item['quantity'] ?? 0);

            if (!$productStockId || $qty < 1) {
                $errors[] = "Row " . ($i + 1) . ": invalid product or quantity.";
                continue;
            }

            $sourceStock = ProductStock::where('id', $productStockId)
                ->where('warehouse_id', $fromId)
                ->first();

            if (!$sourceStock) {
                $errors[] = "Row " . ($i + 1) . ": product stock not found in source warehouse.";
                continue;
            }

            $product     = $sourceStock->product;
            $name        = $product?->name ?? 'Product';
            $kgPerBarrel = $this->kgPerBarrel($product);

            // Weight based products move in whole barrels only — 25 kg per barrel
            // means 25/50/75 kg is fine, 30 kg (1.2 barrel) is not.
            if ($kgPerBarrel > 0 && abs(fmod($qty, $kgPerBarrel)) > 0.0001) {
                $barrels  = round($qty / $kgPerBarrel, 2);
                $errors[] = "{$name}: {$qty} kg = {$barrels} barrel. Quantity must be a multiple of {$kgPerBarrel} kg (1 barrel).";
                continue;
            }

            // Compare in the unit the stock row is actually stored in.
            $stockQty = $this->toStockQuantity($product, $qty);

            if ((float) $sourceStock->quantity + 0.0001 < $stockQty) {
                $available = $kgPerBarrel > 0
                    ? $this->trim((float) $sourceStock->quantity * $kgPerBarrel) . ' kg'
                    : $this->trim((float) $sourceStock->quantity);
                $requested = $kgPerBarrel > 0 ? $this->trim($qty) . ' kg' : $this->trim($qty);
                $errors[]  = "{$name}: requested {$requested}, available {$available}.";
            }
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors, 'transfer' => null];
        }

        // ── Execute inside a transaction ─────────────────────────────
        try {
            DB::beginTransaction();

            $transfer = WarehouseTransfer::create([
                'transfer_number'   => 'TRF-' . strtoupper(Str::random(8)),
                'from_warehouse_id' => $fromId,
                'to_warehouse_id'   => $toId,
                'notes'             => $data['notes'] ?? null,
                'created_by'        => Auth::id(),
            ]);

            foreach ($items as $item) {
                $productStockId = $item['product_stock_id'];
                $qty            = (float) $item['quantity'];

                $sourceStock = ProductStock::where('id', $productStockId)
                    ->where('warehouse_id', $fromId)
                    ->first();

                // kg (as entered) → barrels (as stocked) for weight based products.
                $stockQty = $this->toStockQuantity($sourceStock->product, $qty);

                // Deduct from source
                $sourceStock->decrement('quantity', $stockQty);

                // Add to destination (create stock row if it doesn't exist)
                $destStock = ProductStock::firstOrCreate(
                    ['product_id' => $sourceStock->product_id, 'warehouse_id' => $toId],
                    [
                        'quantity'            => 0,
                        'price'               => $sourceStock->price,
                        'customer_buying_price' => $sourceStock->customer_buying_price,
                        'manage_stock'        => $sourceStock->manage_stock,
                        'backorders_allowed'  => $sourceStock->backorders_allowed,
                    ]
                );
                $destStock->increment('quantity', $stockQty);

                // Save transfer item record — kept in the stock base unit so it
                // lines up with product_stocks and product_stock_histories.
                WarehouseTransferItem::create([
                    'warehouse_transfer_id' => $transfer->id,
                    'product_id'            => $sourceStock->product_id,
                    'product_stock_id'      => $sourceStock->id,
                    'quantity'              => $stockQty,
                ]);

                // Stock history — source warehouse (OUT)
                $this->productStockHistoryCreate(
                    $sourceStock->id,
                    $fromId,
                    $sourceStock->product_id,
                    WarehouseTransfer::class,
                    $transfer->id,
                    $stockQty,
                    ProductStockHistory::TYPE_OUT,
                    ProductStockHistory::ACTION_FROM_TRANSFER_OUT,
                    false,
                    'Transferred to: ' . ($destStock->warehouse?->name ?? $toId)
                );

                // Stock history — destination warehouse (IN)
                $this->productStockHistoryCreate(
                    $destStock->id,
                    $toId,
                    $sourceStock->product_id,
                    WarehouseTransfer::class,
                    $transfer->id,
                    $stockQty,
                    ProductStockHistory::TYPE_IN,
                    ProductStockHistory::ACTION_FROM_TRANSFER_IN,
                    false,
                    'Received from: ' . ($sourceStock->warehouse?->name ?? $fromId)
                );
            }

            DB::commit();
            return ['success' => true, 'errors' => [], 'transfer' => $transfer];

        } catch (Throwable $th) {
            DB::rollBack();
            logger('Transfer error: ' . $th->getMessage());
            return ['success' => false, 'errors' => [$th->getMessage()], 'transfer' => null];
        }
    }

    /**
     * Conversion factor for a sold-by-weight product, 0 when it has none.
     * Always read from the product, never hardcoded.
     */
    private function kgPerBarrel($product): float
    {
        if (!$product || !$product->is_weight_based) {
            return 0.0;
        }

        return max(0.0, (float) $product->kg_per_barrel);
    }

    /**
     * Convert a transferred quantity into the unit product_stocks holds.
     *
     * Sold-by-weight products are entered in kg but stocked in barrels, so
     * kg / kg_per_barrel. Everything else is already in the stock unit.
     */
    private function toStockQuantity($product, float $quantity): float
    {
        $factor = $this->kgPerBarrel($product);

        return $factor > 0 ? round($quantity / $factor, 4) : $quantity;
    }

    /**
     * Drop trailing zeros so error messages read "50 kg", not "50.0000 kg".
     */
    private function trim(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
