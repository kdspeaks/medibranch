<?php

namespace App\Livewire\Components\Ui\Modal;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Spatie\Permission\Models\Role;

class ChangeRole extends Base
{
    public ?User $user = null;

    public string $selectedRole = '';

    public Collection $roles;

    public string $name;

    public function mount($payload = null): void
    {
        abort_unless(auth()->user()?->can('manage-users'), 403);

        if ($payload && isset($payload['userId'])) {
            $this->setUser((int) $payload['userId']);
        }

        $this->roles = $this->assignableRoles();
    }

    public function updateRole(): void
    {
        if (! $this->user || ! $this->selectedRole) {
            $this->js("alert('Select a role to update!');");

            return;
        }

        $this->ensureCanManage($this->user);

        abort_unless($this->assignableRoles()->contains('name', $this->selectedRole), 403);

        $this->user->syncRoles([$this->selectedRole]);
        $this->dispatch('pg:eventRefresh-UserTable');
        $this->show = false;
        session()->flash('message', 'Role updated successfully!');
    }

    public function render()
    {
        return view('livewire.components.ui.modal.change-role');
    }

    public function setUser(int $userId): void
    {
        $user = User::findOrFail($userId);

        $this->ensureCanManage($user);

        $this->user = $user;
        $this->name = $user->name;
        $this->selectedRole = $user->getRoleNames()->first() ?? '';
    }

    #[On('edit-user-modal')]
    public function showModal(int $userId): void
    {
        $this->setUser($userId);
        $this->show = true;
    }

    /**
     * Only super admins may hand out the Super Admin role.
     *
     * @return Collection<int, Role>
     */
    private function assignableRoles(): Collection
    {
        return Role::query()
            ->when(! auth()->user()?->isSuperAdmin(), fn ($query) => $query->where('name', '!=', 'Super Admin'))
            ->get();
    }

    /**
     * Block role changes on yourself and, for non-super-admins, on super admins.
     */
    private function ensureCanManage(User $target): void
    {
        $actor = auth()->user();

        abort_unless($actor?->can('manage-users'), 403);
        abort_if($actor->is($target), 403);
        abort_if($target->isSuperAdmin() && ! $actor->isSuperAdmin(), 403);
    }
}
