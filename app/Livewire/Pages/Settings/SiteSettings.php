<?php

// app/Livewire/Pages/Settings/SiteSettings.php

namespace App\Livewire\Pages\Settings;

use App\Models\Branch;
use App\Models\Setting;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Livewire\Component;

class SiteSettings extends Component implements HasForms
{
    use InteractsWithForms;

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'site_name' => Setting::where('key', 'site_name')->value('value'),
            'site_branch_id' => Setting::where('key', 'site_branch_id')->value('value'),
            'site_currency' => Setting::where('key', 'site_currency')->value('value') ?? '₹',
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()
                    ->columns(2)
                    ->schema(([
                        TextInput::make('site_name')
                            ->label(__('messages.site_name'))
                            ->required()
                            ->minLength(3)
                            ->maxLength(255),
                        Select::make('site_branch_id')
                            ->label(__('messages.site_branch'))

                            ->options(fn () => Branch::pluck('name', 'id')->toArray())
                            // ->default(setting('site_branch_id'))
                            ->searchable()
                            ->required()
                            ->hidden(! auth()->user()->can('manage-branches')),
                        TextInput::make('site_currency')
                            ->label(__('messages.currency') ?? 'Currency Symbol')
                            ->required()
                            ->maxLength(10),
                    ])),
            ])
            ->statePath('data');
    }

    public function save()
    {
        abort_unless(auth()->user()?->can('manage-settings'), 403);

        $state = $this->form->getState();

        $settings = [
            'site_name' => $state['site_name'],
            'site_currency' => $state['site_currency'],
        ];

        if (auth()->user()->can('manage-branches')) {
            $settings['site_branch_id'] = $state['site_branch_id'];
        }

        foreach ($settings as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            cache()->forget("settings.{$key}");
        }

        cache()->forget('branch');

        Notification::make()
            ->title(__('messages.settings_updated'))
            ->body(__('messages.settings_updated_body'))
            ->success()
            ->send();

        // 🔥 Dispatch browser event with new value
        $this->dispatch('site-name-updated', site_name: $state['site_name']);
        $this->dispatch('branch-name-updated', branch_name: activeBranch()?->name);
    }

    public function render()
    {
        return view('livewire.pages.settings.site-settings');
    }
}
