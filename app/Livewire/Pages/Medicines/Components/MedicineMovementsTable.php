<?php

namespace App\Livewire\Pages\Medicines\Components;

use App\Forms\Schemas\StockAdjustmentFormSchema;
use App\Livewire\Pages\Medicines\Concerns\ScopesToUserBranch;
use App\Models\InventoryLog;
use App\Models\Medicine;
use App\Models\PurchaseItem;
use App\Services\InventoryService;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use RuntimeException;

class MedicineMovementsTable extends Component implements HasActions, HasForms, HasTable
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
                InventoryLog::query()
                    ->whereHas('batch.inventory', function ($query) {
                        $query->where('medicine_id', $this->medicine->id)
                            ->when(($branchId = $this->scopedBranchId()) !== null, fn ($inventory) => $inventory->forBranch($branchId));
                    })
                    ->with(['batch.inventory.branch', 'source'])
            )
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('messages.date'))
                    ->dateTime('d M, Y H:i')
                    ->sortable(),
                TextColumn::make('batch.inventory.branch.name')
                    ->label(__('messages.branch'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'in' => 'success',
                        'out' => 'danger',
                        'adjustment' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('batch.batch_number')
                    ->label(__('messages.batch'))
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('quantity')
                    ->label(__('messages.quantity'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('batch.mrp')
                    ->label(__('messages.mrp') ?? 'MRP')
                    ->numeric()
                    ->prefix(currency())
                    ->sortable(),
                TextColumn::make('reason')
                    ->label(__('messages.reason')),
                TextColumn::make('source_label')
                    ->label(__('messages.source'))
                    ->state(function (InventoryLog $record) {
                        if (! $record->source) {
                            return 'System';
                        }
                        if ($record->source instanceof PurchaseItem) {
                            $prefix = $record->source->purchase?->ref_code_prefix ?? '';
                            $count = $record->source->purchase?->ref_code_count ?? '';

                            return trim('Purchase #'.$prefix.$count);
                        }

                        return class_basename($record->source);
                    }),
            ])
            ->actions([
                EditAction::make()
                    ->modalHeading(__('messages.edit_transaction'))
                    ->form(StockAdjustmentFormSchema::schema(
                        medicine: $this->medicine,
                        isEdit: true
                    ))
                    ->fillForm(function (InventoryLog $record): array {
                        return [
                            'created_at' => $record->created_at,
                            'reason' => $record->reason,
                            'quantity' => $record->quantity,
                            'batch_number' => $record->batch?->batch_number,
                            'mfg_date' => $record->batch?->mfg_date,
                            'expiry_date' => $record->batch?->expiry_date,
                            'mrp' => $record->batch?->mrp,
                        ];
                    })
                    ->action(function (array $data, InventoryLog $record, InventoryService $inventoryService): void {
                        try {
                            $inventoryService->correctManualLog($record, $data);

                            Notification::make()->title(__('messages.transaction_updated'))->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    })
                    ->visible(fn (InventoryLog $record) => $record->source_type === null && (auth()->user()?->can('edit-stock-transactions') ?? false)),
            ])
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->deferLoading();
    }

    public function render()
    {
        return view('livewire.pages.medicines.components.medicine-movements-table');
    }
}
