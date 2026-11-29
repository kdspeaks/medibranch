<?php

namespace App\Livewire\Pages\Medicines;

use App\Imports\MedicinesImport;
use App\Tables\Schemas\MedicineTableSchema;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class MedicineList extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return MedicineTableSchema::table($table);
    }

    public function importAction(): Action
    {
        return Action::make('import')
            ->label(__('messages.import_medicines'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->form([
                FileUpload::make('file')
                    ->label(__('messages.excel_file'))
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'text/csv'])
                    ->required(),
            ])
            ->action(function (array $data) {
                // $data['file'] contains the path on the 'public' disk
                $filePath = storage_path('app/public/'.$data['file']);

                $import = new MedicinesImport;
                Excel::import($import, $filePath);

                Notification::make()
                    ->title(__('messages.import_successful'))
                    ->body(__('messages.import_successful_body', [
                        'new' => $import->importedCount,
                        'updated' => $import->updatedCount,
                        'skipped' => $import->skippedCount,
                    ]))
                    ->success()
                    ->send();
            });
    }

    public function render()
    {
        return view('livewire.pages.medicines.medicine-list');
    }
}
