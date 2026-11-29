<?php

namespace App\Livewire\Pages\Medicines;

use App\Livewire\Pages\Medicines\Concerns\HasMedicineForm;
use Filament\Actions\Concerns\InteractsWithActions;
// use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Livewire\Component;

class MedicineCreate extends Component implements HasActions, HasForms
{
    use HasMedicineForm, InteractsWithActions, InteractsWithForms;

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function resetForm()
    {
        $this->form->fill();
    }

    public function submit()
    {
        $this->saveMedicine();

        Notification::make()
            ->title('Medicine Created')
            ->body('Medicines have been successfully created.')
            ->success()
            ->send();
    }

    public function formSubmit()
    {
        $this->submit();

        return $this->redirect(route('medicines.list'), navigate: true); // Update this route to your actual list page
    }

    public function submitAndCreate()
    {
        $this->submit();

        $this->cMedicine = null;
        $this->form->fill();
        $this->dispatch('scroll-to-top');
    }

    public function form(Schema $schema): Schema
    {
        return $this->medicineFormSchema($schema)
            ->statePath('data');
    }

    public function render()
    {
        return view('livewire.pages.medicines.medicine-create');
    }
}
