<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CreateSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_verified_super_admin_and_seeds_permissions(): void
    {
        $this->artisan('app:create-admin', [
            '--name' => 'Owner',
            '--email' => 'owner@example.com',
            '--password' => 'secret-pass-123',
        ])->assertSuccessful();

        $user = User::where('email', 'owner@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole('Super Admin'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('secret-pass-123', $user->password));
        $this->assertSame(count(RolesAndPermissionsSeeder::PERMISSIONS), Permission::count());
    }

    public function test_it_rejects_a_duplicate_email_or_short_password(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->artisan('app:create-admin', ['--name' => 'A', '--email' => 'taken@example.com', '--password' => 'secret-pass-123'])
            ->assertFailed();

        $this->artisan('app:create-admin', ['--name' => 'A', '--email' => 'new@example.com', '--password' => 'short'])
            ->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_roles_seeder_is_idempotent(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(count(RolesAndPermissionsSeeder::PERMISSIONS), Permission::count());
        $this->assertSame(2, Role::count());
        $this->assertCount(count(RolesAndPermissionsSeeder::PERMISSIONS), Role::findByName('Super Admin')->permissions);
    }
}
