<?php

namespace Tests\Feature\Security;

use App\Models\Meeting;
use App\Models\MeetingAttendee;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberMeetingPiiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
    }

  private function activeMemberUser(string $email, string $mobile): array
    {
        $role = Role::where('name', 'member')->firstOrFail();
        $user = User::factory()->create([
            'email' => $email,
            'mobile' => $mobile,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->roles()->attach($role->id);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        return [$user, $member];
    }

    public function test_member_meeting_detail_omits_other_attendees_contact_fields(): void
    {
        [$viewer, $viewerMember] = $this->activeMemberUser('viewer@example.test', '01770000001');
        [$other, $otherMember] = $this->activeMemberUser('other@example.test', '01770000002');

        $meeting = Meeting::create([
            'meeting_no' => 'MTG-0001',
            'title' => 'General assembly',
            'type' => 'general',
            'meeting_date' => now()->toDateString(),
            'status' => 'scheduled',
        ]);

        foreach ([$viewerMember, $otherMember] as $m) {
            MeetingAttendee::create([
                'meeting_id' => $meeting->id,
                'member_id' => $m->id,
                'status' => 'present',
            ]);
        }

        Sanctum::actingAs($viewer);

        $response = $this->getJson("/api/member/meetings/{$meeting->id}")->assertOk();
        $json = json_encode($response->json('data.attendees'));
        $this->assertStringNotContainsString('other@example.test', $json);
        $this->assertStringNotContainsString('01770000002', $json);
        $this->assertStringContainsString($other->name, $json);
    }
}