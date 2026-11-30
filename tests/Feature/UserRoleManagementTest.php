<?php

namespace Tests\Feature;

use App\Livewire\Components\Ui\Modal\ChangeRole;
use App\Livewire\Pages\Users\UserList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Super Admin']);
        Role::firstOrCreate(['name' => 'Staff']);
        Role::firstOrCreate(['name' => 'Manager'])
            ->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-users']));

        $this->manager = User::factory()->create();
        $this->manager->assignRole('Manager');

        $this->staff = User::factory()->create();
        $this->staff->assignRole('Staff');
    }

    public function test_manager_can_change_staff_role_to_a_normal_role(): void
    {
        Livewire::actingAs($this->manager)
            ->test(ChangeRole::class)
            ->call('showModal', $this->staff->id)
            ->set('selectedRole', 'Manager')
            ->call('updateRole')
            ->assertOk();

        $this->assertTrue($this->staff->fresh()->hasRole('Manager'));
    }

    public function test_manager_cannot_grant_super_admin(): void
    {
        Livewire::actingAs($this->manager)
            ->test(ChangeRole::class)
            ->call('showModal', $this->staff->id)
            ->set('selectedRole', 'Super Admin')
            ->call('updateRole')
            ->assertForbidden();

        $this->assertFalse($this->staff->fresh()->hasRole('Super Admin'));
    }

    public function test_user_cannot_change_their_own_role(): void
    {
        Livewire::actingAs($this->manager)
            ->test(ChangeRole::class)
            ->call('showModal', $this->manager->id)
            ->assertForbidden();
    }

    public function test_manager_cannot_change_a_super_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        Livewire::actingAs($this->manager)
            ->test(ChangeRole::class)
            ->call('showModal', $admin->id)
            ->assertForbidden();
    }

    public function test_user_without_manage_users_cannot_use_role_modal(): void
    {
        Livewire::actingAs($this->staff)
            ->test(ChangeRole::class)
            ->assertForbidden();
    }

    public function test_role_modal_does_not_offer_super_admin_to_non_super_admins(): void
    {
        Livewire::actingAs($this->manager)
            ->test(ChangeRole::class)
            ->assertDontSee('Super Admin');
    }

    public function test_user_list_hides_edit_and_delete_for_own_account(): void
    {
        Livewire::actingAs($this->manager)
            ->test(UserList::class)
            ->assertTableActionHidden('edit', $this->manager)
            ->assertTableActionHidden('delete', $this->manager)
            ->assertTableActionVisible('edit', $this->staff);
    }

    public function test_user_list_rejects_super_admin_role_from_non_super_admin(): void
    {
        $superAdminRoleId = Role::findByName('Super Admin')->id;

        Livewire::actingAs($this->manager)
            ->test(UserList::class)
            ->callTableAction('edit', $this->staff, data: [
                'name' => $this->staff->name,
                'email' => $this->staff->email,
                'roles' => [$superAdminRoleId],
            ])
            ->assertHasTableActionErrors(['roles']);

        $this->assertFalse($this->staff->fresh()->hasRole('Super Admin'));
    }
}
