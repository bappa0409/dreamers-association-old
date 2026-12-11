<?php

namespace Tests\Feature\Security;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemRoleRenameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
    }

    public function test_admin_cannot_rename_a_system_role(): void
    {
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $user = User::factory()->create([
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);
        $user->roles()->attach($adminRole->id);
        Sanctum::actingAs($user);

        $permissionIds = Permission::query()->pluck('id')->all();

        $this->putJson("/api/roles/{$adminRole->id}", [
            'name' => 'admin_renamed',
            'display_name' => $adminRole->display_name,
            'permission_ids' => $permissionIds,
        ])->assertStatus(422);

        $this->assertSame('admin', $adminRole->fresh()->name);
    }
}