<?php

namespace App\Livewire\Pages\Medicines\Components;

use App\Livewire\Pages\Medicines\Concerns\ScopesToUserBranch;
use App\Models\Inventory;
use App\Models\Medicine;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class MedicineStocksTable extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use ScopesToUserBranch;

    public Medicine $medicine;

    #[Reactive]
    public ?int $branchId = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Inventory::query()
                    ->where('medicine_id', $this->medicine->id)
                    ->when(($branchId = $this->scopedBranchId()) !== null, fn ($query) => $query->forBranch($branchId))
                    ->with(['branch', 'batches' => fn ($query) => $query->available()])
            )
            ->columns([
                TextColumn::make('branch.name')
                    ->label(__('messages.branch'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('branch.code')
                    ->label(__('messages.code'))
                    ->fontFamily('mono')
                    ->size('TextColumn::SIZE_XS'),
                TextColumn::make('quantity')
                    ->label(__('messages.available'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('batches_count')
                    ->label(__('messages.batches'))
                    ->state(fn (Inventory $record) => $record->batches->count()),
            ])
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->deferLoading();
    }

    public function render()
    {
        return view('livewire.pages.medicines.components.medicine-stocks-table');
    }
}
