<?php

namespace App\Livewire\Pages;

use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Sale;
use Carbon\Carbon;
use Livewire\Component;

class Dashboard extends Component
{
    public function render()
    {
        $todaySales = Sale::query()
            ->visibleTo(auth()->user())
            ->whereDate('created_at', Carbon::today());

        $todaySalesAmount = (clone $todaySales)->sum('total_amount');
        $todaySalesCount = (clone $todaySales)->count();

        $totalCustomers = Customer::count();
        $totalMedicines = Medicine::count();

        return view('livewire.pages.dashboard', [
            'todaySalesAmount' => $todaySalesAmount,
            'todaySalesCount' => $todaySalesCount,
            'totalCustomers' => $totalCustomers,
            'totalMedicines' => $totalMedicines,
        ]);
    }
}
