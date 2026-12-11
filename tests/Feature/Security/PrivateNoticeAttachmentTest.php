<?php

namespace Tests\Feature\Security;

use App\Models\Member;
use App\Models\Notice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivateNoticeAttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
    }

    public function test_notice_attachments_are_private_and_require_auth(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $admin->roles()->attach($adminRole->id);

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/notices', [
            'title' => 'Board pack',
            'content' => '<p>See attachment</p>',
            'type' => 'notice',
            'priority' => 'normal',
            'is_published' => true,
            'attachment' => UploadedFile::fake()->createWithContent('pack.pdf', 'pdf-content'),
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $notice = Notice::firstOrFail();

        Storage::disk('local')->assertExists($notice->getRawOriginal('attachment'));
        Storage::disk('public')->assertMissing($notice->getRawOriginal('attachment'));
        $this->assertStringContainsString('/api/notices/'.$notice->id.'/attachment', $response->json('data.attachment_url'));

        $this->app->make('auth')->guard('sanctum')->forgetUser();
        $this->getJson('/api/notices/'.$notice->id.'/attachment')->assertUnauthorized();

        Sanctum::actingAs($admin);
        $download = $this->get('/api/notices/'.$notice->id.'/attachment');
        $download->assertOk();
        $this->assertSame('pdf-content', $download->streamedContent());

        $stranger = User::factory()->create(['is_active' => true]);
        $memberRole = Role::where('name', 'member')->firstOrFail();
        $stranger->roles()->attach($memberRole->id);
        Sanctum::actingAs($stranger);
        $this->get('/api/notices/'.$notice->id.'/attachment')->assertForbidden();

        $viewer = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $viewer->roles()->attach($memberRole->id);
        Member::factory()->create([
            'user_id' => $viewer->id,
            'status' => 'active',
        ]);
        Sanctum::actingAs($viewer);
        $this->get('/api/notices/'.$notice->id.'/attachment')->assertOk();
    }
}