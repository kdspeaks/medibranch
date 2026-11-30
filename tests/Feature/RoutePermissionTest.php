<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoutePermissionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    /**
     * Every permission-gated route: [route name, required permission, route model key].
     *
     * @return array<string, array{string, string, ?string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'users' => ['users', 'manage-users', null],
            'roles' => ['roles', 'manage-roles-permission', null],
            'permissions' => ['permissions', 'manage-roles-permission', null],
            'site settings' => ['settings.site', 'manage-settings', null],
            'branches' => ['branches', 'manage-branches', null],
            'customers' => ['customers', 'manage-customers', null],
            'customer view' => ['customers.view', 'manage-customers', 'customer'],
            'pos' => ['pos', 'manage-pos', null],
            'sales' => ['sales', 'manage-sales', null],
            'sale view' => ['sales.view', 'manage-sales', 'sale'],
            'sale receipt' => ['sales.receipt', 'manage-sales', 'sale'],
            'medicine list' => ['medicines.list', 'manage-medicines', null],
            'medicine create' => ['medicines.create', 'manage-medicines', null],
            'medicine edit' => ['medicines.edit', 'manage-medicines', 'medicine'],
            'medicine view' => ['medicines.view', 'manage-medicines', 'medicine'],
            'manufacturers' => ['medicines.manufacturers', 'manage-manufacturers', null],
            'medicine forms' => ['medicines.forms', 'manage-settings', null],
            'taxes' => ['medicines.taxes', 'manage-settings', null],
            'suppliers' => ['medicines.suppliers', 'manage-suppliers', null],
            'purchase list' => ['medicines.purchases.list', 'manage-purchases', null],
            'purchase create' => ['medicines.purchases.create', 'manage-purchases', null],
            'purchase view' => ['medicines.purchases.view', 'manage-purchases', 'purchase'],
            'purchase edit' => ['medicines.purchases.edit', 'manage-purchases', 'purchase'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
    }

    #[DataProvider('protectedRoutes')]
    public function test_guest_is_redirected_to_login(string $route, string $permission, ?string $model): void
    {
        $this->get($this->url($route, $model))->assertRedirect(route('login'));
    }

    #[DataProvider('protectedRoutes')]
    public function test_user_without_permission_is_forbidden(string $route, string $permission, ?string $model): void
    {
        Permission::firstOrCreate(['name' => $permission]);

        $this->actingAs($this->branchUser())
            ->get($this->url($route, $model))
            ->assertForbidden();
    }

    #[DataProvider('protectedRoutes')]
    public function test_user_with_permission_can_open_page(string $route, string $permission, ?string $model): void
    {
        $this->actingAs($this->branchUser($permission))
            ->get($this->url($route, $model))
            ->assertOk();
    }

    public function test_dashboard_and_profile_only_need_login(): void
    {
        $user = $this->branchUser();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('profile'))->assertOk();
    }

    public function test_pos_users_can_print_receipts_for_their_branch(): void
    {
        $sale = Sale::factory()->create(['branch_id' => $this->branch->id]);

        $this->actingAs($this->branchUser('manage-pos'))
            ->get(route('sales.receipt', $sale))
            ->assertOk();
    }

    public function test_purchase_policy_view_any_returns_a_boolean(): void
    {
        $this->assertTrue($this->branchUser('manage-purchases')->can('viewAny', Purchase::class));
        $this->assertFalse(User::factory()->create()->can('viewAny', Purchase::class));
    }

    private function branchUser(?string $permission = null): User
    {
        $role = Role::firstOrCreate(['name' => 'Staff']);

        if ($permission) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission]));
        }

        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($this->branch);

        return $user;
    }

    private function url(string $route, ?string $model): string
    {
        $parameter = match ($model) {
            null => null,
            'customer' => Customer::factory()->create(),
            'medicine' => Medicine::factory()->create(),
            'sale' => Sale::factory()->create(['branch_id' => $this->branch->id]),
            'purchase' => Purchase::factory()->create(['branch_id' => $this->branch->id, 'status' => 'draft']),
        };

        return route($route, $parameter);
    }
}
