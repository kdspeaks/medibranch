<?php

namespace App\Http\Controllers;

use App\Models\Sale;

class SaleController extends Controller
{
    public function receipt(Sale $sale)
    {
        abort_unless(auth()->user()?->canAccessBranch((int) $sale->branch_id), 403);

        $sale->load(['items.medicine.manufacturer', 'items.medicine.tax', 'items.inventoryBatch', 'customer', 'branch']);

        return view('sales.receipt', compact('sale'));
    }
}
