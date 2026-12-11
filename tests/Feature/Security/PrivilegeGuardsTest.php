<?php

namespace Tests\Feature\Security;

use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression tests for the audit findings on privilege escalation and
 * deactivated-account access. Each abuse case has a matching positive case so
 * legitimate administration keeps working.
 */
class PrivilegeGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
    }

    private function user(string $role, array $attrs = []): User
    {
        $r = Role::where('name', $role)->firstOrFail();
        $u = User::factory()->create(array_merge(['role_id' => $r->id, 'is_active' => true], $attrs));
        $u->roles()->attach($r->id);

        return $u;
    }

    public function test_admin_cannot_grant_system_analyst_to_self_or_others(): void
    {
        $admin = $this->user('admin');
        $other = $this->user('teller');
        $sa = Role::where('name', 'system_analyst')->first();
        Sanctum::actingAs($admin);

        $this->putJson("/api/user-roles/{$admin->id}", ['role_ids' => [$sa->id]])->assertForbidden();
        $this->putJson("/api/user-roles/{$other->id}", ['role_ids' => [$sa->id]])->assertForbidden();
        $this->postJson("/api/members/" . Member::factory()->create(['user_id' => $other->id])->id . "/roles", ['role_id' => $sa->id])->assertForbidden();

        $this->assertFalse($admin->fresh()->hasRole('system_analyst'));
        $this->assertFalse($other->fresh()->hasRole('system_analyst'));
    }

    public function test_admin_can_still_assign_ordinary_roles(): void
    {
        $admin = $this->user('admin');
        $target = $this->user('member');
        Member::factory()->create(['user_id' => $target->id]);
        $teller = Role::where('name', 'teller')->first();
        $member = Role::where('name', 'member')->first();
        Sanctum::actingAs($admin);

        $this->putJson("/api/user-roles/{$target->id}", ['role_ids' => [$teller->id, $member->id]])->assertOk();
        $this->assertTrue($target->fresh()->hasRole('teller'));
    }

    public function test_system_analyst_can_grant_system_analyst(): void
    {
        $sa = $this->user('system_analyst');
        $target = $this->user('admin');
        $saRole = Role::where('name', 'system_analyst')->first();
        $adminRole = Role::where('name', 'admin')->first();
        Sanctum::actingAs($sa);

        $this->putJson("/api/user-roles/{$target->id}", ['role_ids' => [$adminRole->id, $saRole->id]])->assertOk();
        $this->assertTrue($target->fresh()->hasRole('system_analyst'));
    }

    public function test_admin_cannot_add_permissions_it_does_not_hold(): void
    {
        $admin = $this->user('admin');
        $adminRole = Role::where('name', 'admin')->first();
        $backup = Permission::where('name', 'Backup.import')->first();
        $current = $adminRole->permissions()->pluck('permissions.id')->all();
        Sanctum::actingAs($admin);

        $this->putJson("/api/roles/{$adminRole->id}/permissions", ['permission_ids' => array_merge($current, [$backup->id])])->assertForbidden();
        $this->postJson('/api/roles', ['name' => 'sneaky', 'display_name' => 'Sneaky', 'permission_ids' => [$backup->id]])->assertForbidden();
        $this->assertFalse($adminRole->fresh()->permissions->contains('name', 'Backup.import'));
    }

    public function test_admin_can_manage_roles_within_its_own_permissions(): void
    {
        $admin = $this->user('admin');
        $some = Permission::whereIn('name', ['Finance.view'])->pluck('id')->all();
        Sanctum::actingAs($admin);

        $this->postJson('/api/roles', ['name' => 'auditor_x', 'display_name' => 'Auditor X', 'permission_ids' => $some])->assertSuccessful();
    }

    public function test_user_manager_cannot_touch_system_analyst_account(): void
    {
        $sa = $this->user('system_analyst', ['password' => Hash::make('Original#123')]);
        Sanctum::actingAs($this->user('admin'));

        $this->postJson("/api/users/{$sa->id}/reset-password", ['password' => 'Hijacked#12345', 'password_confirmation' => 'Hijacked#12345'])->assertForbidden();
        $this->patchJson("/api/users/{$sa->id}/toggle-status")->assertForbidden();
        $this->putJson("/api/users/{$sa->id}", ['name' => 'x', 'email' => 'attacker@example.test'])->assertForbidden();
        $this->deleteJson("/api/users/{$sa->id}")->assertForbidden();

        $this->assertTrue(Hash::check('Original#123', $sa->fresh()->password));
        $this->assertTrue($sa->fresh()->is_active);
    }

    public function test_user_manager_can_still_reset_an_ordinary_users_password(): void
    {
        $target = $this->user('teller');
        Sanctum::actingAs($this->user('admin'));

        $this->postJson("/api/users/{$target->id}/reset-password", ['password' => 'NewPassw0rd!x', 'password_confirmation' => 'NewPassw0rd!x'])->assertSuccessful();
        $this->assertTrue(Hash::check('NewPassw0rd!x', $target->fresh()->password));
    }

    public function test_deactivating_via_api_revokes_tokens_immediately(): void
    {
        $victim = $this->user('teller');
        $token = $victim->createToken('t')->plainTextToken;
        $this->assertSame(1, $victim->tokens()->count());

        Sanctum::actingAs($this->user('admin'));
        $this->patchJson("/api/users/{$victim->id}/toggle-status")->assertOk();

        $this->assertSame(0, $victim->tokens()->count(), 'tokens must be deleted on deactivation');
        $this->assertFalse($victim->fresh()->is_active);
        $this->assertNotEmpty($token);
    }

    public function test_deactivated_account_is_rejected_even_with_a_surviving_token(): void
    {
        $u = $this->user('admin');
        $token = $u->createToken('t')->plainTextToken;
        // simulate a code path that bypasses model events
        \DB::table('users')->where('id', $u->id)->update(['is_active' => false]);

        $this->withHeader('Authorization', "Bearer $token")->getJson('/api/users')->assertForbidden();
        $this->withHeader('Authorization', "Bearer $token")->getJson('/api/auth/profile')->assertForbidden();
    }

    public function test_active_account_with_valid_token_still_works(): void
    {
        $u = $this->user('admin');
        $token = $u->createToken('t')->plainTextToken;

        $this->withHeader('Authorization', "Bearer $token")->getJson('/api/users')->assertOk();
    }

    public function test_tokens_are_configured_to_expire(): void
    {
        $this->assertNotNull(config('sanctum.expiration'));
    }
    public function test_member_can_read_own_nominee_summary_but_not_anothers(): void
    {
        $mine = $this->user('member');
        $myMember = Member::factory()->create(['user_id' => $mine->id]);
        $other = Member::factory()->create();
        Sanctum::actingAs($mine);

        $this->getJson("/api/nominees/members/{$myMember->id}/summary")->assertOk();
        $this->getJson("/api/nominees/members/{$other->id}/summary")->assertForbidden();
    }

    public function test_staff_with_nominee_view_can_read_any_nominee_summary(): void
    {
        $other = Member::factory()->create();
        Sanctum::actingAs($this->user('admin'));

        $this->getJson("/api/nominees/members/{$other->id}/summary")->assertOk();
    }

    public function test_general_api_rate_limit_applies_per_user_and_does_not_hit_normal_use(): void
    {
        putenv('API_RATE_LIMIT=12');
        $_ENV['API_RATE_LIMIT'] = '12';

        try {
            Sanctum::actingAs($this->user('admin'));
            $codes = [];
            for ($i = 0; $i < 14; $i++) {
                $codes[] = $this->getJson('/api/auth/profile')->getStatusCode();
            }

            $this->assertSame(200, $codes[0]);
            $this->assertSame(200, $codes[11], 'requests within the limit must succeed');
            $this->assertSame(429, $codes[13], 'requests above the limit must be throttled');
        } finally {
            putenv('API_RATE_LIMIT');
            unset($_ENV['API_RATE_LIMIT']);
        }
    }
}
