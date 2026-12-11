<?php

namespace Tests\Feature\Security;

use App\Models\Setting;
use App\Models\User;
use App\Services\MemberService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_member_password_is_not_the_email_address(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
        Setting::where('key', 'share_enabled')->update(['value' => '0']);
        Setting::where('key', 'auto_activate_member')->update(['value' => '0']);
        Cache::flush();

        $email = 'new.member@example.test';
        $member = app(MemberService::class)->createMember([
            'name' => 'New Member',
            'email' => $email,
            'mobile' => '01700000000',
        ]);

        $this->assertFalse(Hash::check($email, $member->user->password));
        $this->assertTrue($member->user->must_change_password);

        $this->postJson('/api/auth/login', [
            'login' => $email,
            'password' => $email,
        ])->assertStatus(422);
    }

    public function test_api_blocks_other_routes_until_the_password_is_changed(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPass99'),
            'must_change_password' => true,
            'is_active' => true,
        ]);
        $token = $user->createToken('phone')->plainTextToken;

        $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/auth/profile')
            ->assertOk()
            ->assertJsonPath('data.must_change_password', true);

        $blocked = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/dashboard');
        $blocked->assertForbidden();
        $this->assertSame(
            'You must change your password before continuing.',
            $blocked->json('message')
        );

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/auth/change-password', [
                'current_password' => 'wrong',
                'password' => 'NewPass99',
                'password_confirmation' => 'NewPass99',
            ])
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/auth/change-password', [
                'current_password' => 'OldPass99',
                'password' => 'NewPass99',
                'password_confirmation' => 'NewPass99',
            ])
            ->assertOk()
            ->assertJsonPath('data.must_change_password', false);

        $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/dashboard')
            ->assertOk();

        $this->assertTrue(Hash::check('NewPass99', $user->fresh()->password));
    }

    public function test_user_who_already_changed_password_is_not_blocked(): void
    {
        $user = User::factory()->create([
            'must_change_password' => false,
            'is_active' => true,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/dashboard')->assertOk();
    }
}
