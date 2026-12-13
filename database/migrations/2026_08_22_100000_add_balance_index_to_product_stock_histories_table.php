<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The warehouse stock report's "Stock After" column runs a correlated subquery
 * per row, summing later movements for the same warehouse + product. Without a
 * composite index that falls back to the single-column warehouse_id key and
 * scans, which gets slow as history grows.
 */
class AddBalanceIndexToProductStockHistoriesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('product_stock_histories', function (Blueprint $table) {
            $table->index(
                ['warehouse_id', 'product_id', 'created_at', 'id'],
                'psh_warehouse_product_created_index'
            );
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('product_stock_histories', function (Blueprint $table) {
            $table->dropIndex('psh_warehouse_product_created_index');
        });
    }
}
