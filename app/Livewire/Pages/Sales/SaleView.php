<?php

namespace App\Livewire\Pages\Sales;

use App\Models\Sale;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Sale Details')]
class SaleView extends Component
{
    public Sale $sale;

    public function mount(Sale $sale)
    {
        abort_unless(auth()->user()?->canAccessBranch((int) $sale->branch_id), 403);

        $this->sale = $sale->load(['customer', 'branch', 'user', 'items.medicine.manufacturer']);
    }

    public function render()
    {
        return view('livewire.sales.sale-view');
    }
}
