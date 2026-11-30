<?php

namespace App\Livewire\Pages\Customers;

use App\Livewire\Pages\Sales\Concerns\HasSaleTable;
use App\Models\Customer;
use App\Models\Sale;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Customer Profile')]
class CustomerView extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public Customer $customer;

    public function mount(Customer $customer)
    {
        $this->customer = $customer;
    }

    use HasSaleTable;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Sale::query()
                    ->with(['customer', 'branch', 'user'])
                    ->where('customer_id', $this->customer->id)
                    ->visibleTo(auth()->user())
                    ->latest('id')
            )
            ->columns($this->getSaleTableColumns())
            ->filters($this->getSaleTableFilters())
            ->actions($this->getSaleTableActions())
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->striped();
    }

    public function render()
    {
        $visibleSales = fn () => $this->customer->sales()->visibleTo(auth()->user());

        $totalPurchases = $visibleSales()->count();
        $totalSpent = $visibleSales()->where('payment_status', 'paid')->sum('total_amount');

        return view('livewire.customers.customer-view', [
            'totalPurchases' => $totalPurchases,
            'totalSpent' => $totalSpent,
        ]);
    }
}
