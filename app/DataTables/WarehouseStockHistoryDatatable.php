<?php

namespace App\DataTables;

use App\Models\ProductStockHistory;
use App\Models\SystemCity;
use Carbon\Carbon;
use PDF;
use App\Models\Brand;
use Illuminate\Support\Str;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;


/**
 * BrandDataTable
 */
class WarehouseStockHistoryDatatable extends DataTable
{
    public $id;
    public function __construct($id)
    {
        $this->id = $id;
    }

    /**
     * Build DataTable class.
     *
     * @param mixed $query Results from query() method.
     * @return \Yajra\DataTables\DataTableAbstract
     */

    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->filterColumn('product_id', function ($query, $keyword) {
                $query->whereHas('product', function ($query) use ($keyword) {
                    $query->where('name', 'like', "%{$keyword}%");
                });
            })
            ->filterColumn('type', function ($query, $keyword) {
                $query->where('type', 'like', "%{$keyword}%");
            })
            ->filterColumn('action_from', function ($query, $keyword) {
                $query->where('action_from', 'like', "%{$keyword}%");
            })
            ->filterColumn('created_at', function ($query, $keyword) {
                $query->where('created_at', 'like', "%{$keyword}%");
            })
            ->filterColumn('created_by', function ($query, $keyword) {
                $query->whereHas('createdBy', function ($query) use ($keyword) {
                    $query->where('name', 'like', "%{$keyword}%");
                });
            })

            ->addColumn('product_id', function ($item) {
                return $item->product->name;
            })
            // Weight based products are stocked in barrels but counted in kg, so
            // both quantity columns go through the shared display helper. Plain
            // text here — this table's rows also feed the CSV/PDF exports.
            ->addColumn('quantity', function ($item) {
                return stockQuantityDisplay($item->product, $item->quantity, true);
            })
            ->addColumn('stock_after', function ($item) {
                return stockQuantityDisplay($item->product, $item->stock_after, true);
            })

            //            ->addColumn('warehouse_id', function ($item) {
            //                return $item->warehouse->name;
            //            })
            ->addColumn('type', function ($item) {
                return $item->type == 'in' ? 'In' : 'Out';
            })->addColumn('action_from', function ($item) {
                return stockHistoryActionBadge($item);
            })
            ->rawColumns(['action_from'])
            ->addColumn('created_at', function ($item) {
                //upper case
                return $item->created_at ? Carbon::parse($item->created_at)->format('d-m-Y h:i A') : '';
            })
            ->addColumn('note', function ($item) {
                return $item->note ?? '-';
            })
            ->addColumn('created_by', function ($item) {
                //upper case
                return $item->created_by ? $item->createdBy->name : '';
            })
            //            ->rawColumns([ 'action'])
            ->addIndexColumn();
    }

    /**
     * Get query source of dataTable.
     *
     * @param SystemCity $model
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function query(ProductStockHistory $model)
    {
        // Ordering by id as well as date keeps rows written in the same second
        // (a transfer's OUT and IN) stable, which the running balance relies on.
        return $model->with(['product.weight_unit', 'warehouse'])
            ->where('warehouse_id', $this->id)
            ->select(['product_stock_histories.*'])
            ->withStockAfter()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->newQuery();
    }

    /**
     * Optional method if you want to use html builder.
     *
     * @return \Yajra\DataTables\Html\Builder
     */
    public function html()
    {
//        $params             = $this->getBuilderParameters();
//        $params['order']    = [[1, 'asc']];

        return $this->builder()
            ->columns($this->getColumns())
            ->minifiedAjax()
            // This history table has no row actions, so its (empty) action
            // column stays at the end instead of moving next to the serial.
            ->addAction(['width' => '55px', 'class' => "text-center", 'printable' => false, 'exportable' => false, 'title' => __('custom.action'), 'action_position' => 'last'])
            ->parameters([
                'dom'     => 'Bfrtilp',
                'order'   => [[1, 'desc']],
                'buttons' => [
                    'csv',
                    'excel',
                    'pdf',
                    'print',
                    'reload',
                ],
            ]);
    }

    /**
     * Get columns.
     *
     * @return array
     */
    protected function getColumns()
    {
        return [
            Column::computed('DT_RowIndex', __('custom.sl')),
            //            Column::make('warehouse_id', 'warehouse_id')->title(__('custom.warehouse')),
            Column::make('product_id', 'product_id')->title(__('custom.product')),
            Column::make('type', 'type')->title(__('custom.type')),
            Column::make('action_from', 'action_from')->title(__('custom.action_from')),
            Column::make('quantity', 'quantity')->title(__('custom.quantity')),
            // Computed in SQL, so there is no real column to search or sort on.
            Column::make('stock_after', 'stock_after')->title(__('custom.stock_after'))
                ->searchable(false)->orderable(false),
            Column::make('note', 'note')->title(__('custom.note')),
            Column::make('created_at', 'created_at')->title(__('custom.created_at')),
            Column::make('created_by', 'created_by')->title(__('custom.created_by')),
        ];
    }

    /**
     * Get filename for export.
     *
     * @return string
     */
    protected function filename(): string
    {
        return 'history_' . date('YmdHis');
    }


    /**
     * pdf
     *
     * @return void
     */
    public function pdf()
    {
        $data = $this->getDataForExport();

        $pdf = PDF::loadView('vendor.datatables.print', [
            'data' => $data
        ]);
        return $pdf->download($this->getFilename() . '.pdf');
    }
}