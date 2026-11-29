<?php

namespace App\Livewire\Pages\Purchase;

use App\Models\Purchase;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class PurchaseView extends Component
{
    public Purchase $purchase;

    public function mount(Purchase $purchase): void
    {
        Gate::authorize('view', $purchase);

        $this->purchase = $purchase->load([
            'branch',
            'supplier',
            'items.medicine',
            'items.inventoryBatch',
        ]);
    }

    public function render()
    {
        return view('livewire.pages.purchase.purchase-view');
    }
}
