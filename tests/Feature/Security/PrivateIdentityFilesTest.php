<?php

namespace Tests\Feature\Security;

use App\Models\MemberNominee;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\MemberService;
use App\Services\NomineeService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivateIdentityFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
        Setting::where('key', 'share_enabled')->update(['value' => '0']);
        Setting::where('key', 'auto_activate_member')->update(['value' => '0']);
        Cache::flush();
    }

    public function test_nid_is_private_and_download_is_limited_to_the_owner_or_staff(): void
    {
        $member = app(MemberService::class)->createMember([
            'name' => 'Nid Member',
            'email' => 'nid.member@example.test',
            'mobile' => '01711111111',
            'nid_document' => UploadedFile::fake()->createWithContent('nid.pdf', 'nid-bytes'),
        ]);

        Storage::disk('local')->assertExists($member->nid_document);
        Storage::disk('public')->assertMissing($member->nid_document);
        $this->assertStringContainsString('/api/members/'.$member->id.'/nid-document', $member->nid_document_url);
        $this->assertStringNotContainsString('/storage/', $member->nid_document_url);

        $this->getJson('/api/members/'.$member->id.'/nid-document')->assertUnauthorized();
        $this->assertNotSame(200, $this->get('/api/members/'.$member->id.'/nid-document')->status());

        $stranger = User::factory()->create(['is_active' => true]);
        $stranger->roles()->attach(Role::where('name', 'member')->first()->id);
        Sanctum::actingAs($stranger);
        $this->get('/api/members/'.$member->id.'/nid-document')->assertForbidden();

        $member->user->update(['is_active' => true, 'must_change_password' => false]);
        Sanctum::actingAs($member->user);
        $body = Storage::disk('local')->get($member->nid_document);
        $download = $this->get('/api/members/'.$member->id.'/nid-document');
        $download->assertOk();
        $download->assertHeader('x-content-type-options', 'nosniff');
        $this->assertSame($body, $download->streamedContent());

        $analyst = User::factory()->create(['is_active' => true]);
        $analyst->roles()->attach(Role::where('name', 'system_analyst')->first()->id);
        Sanctum::actingAs($analyst);
        $this->get('/api/members/'.$member->id.'/nid-document')->assertOk();
    }

    public function test_move_command_copies_then_deletes_the_public_file_only_when_sizes_match(): void
    {
        $member = app(MemberService::class)->createMember([
            'name' => 'Legacy Member',
            'email' => 'legacy.member@example.test',
            'mobile' => '01722222222',
        ]);

        $path = 'members/nid-documents/legacy.pdf';
        Storage::disk('public')->put($path, 'legacy-nid');
        $member->update(['nid_document' => $path]);

        $this->artisan('identity-files:move-private')->assertSuccessful();

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('legacy-nid', Storage::disk('local')->get($path));

        $conflict = 'members/nid-documents/conflict.pdf';
        Storage::disk('local')->put($conflict, 'aa');
        Storage::disk('public')->put($conflict, 'bbbb');
        $member->update(['nid_document' => $conflict]);

        $this->artisan('identity-files:move-private')->assertFailed();
        Storage::disk('public')->assertExists($conflict);
        $this->assertSame('aa', Storage::disk('local')->get($conflict));
    }

    public function test_nominee_photo_is_stored_privately(): void
    {
        $member = app(MemberService::class)->createMember([
            'name' => 'Photo Member',
            'email' => 'photo.member@example.test',
            'mobile' => '01733333333',
        ]);

        $nominee = app(NomineeService::class)->create(
            $member,
            [
                'name' => 'Spouse',
                'relationship' => 'Spouse',
                'allocation_percentage' => 100,
            ],
            $member->user_id,
            UploadedFile::fake()->image('face.jpg')
        );

        $this->assertInstanceOf(MemberNominee::class, $nominee);
        Storage::disk('local')->assertExists($nominee->photo);
        Storage::disk('public')->assertMissing($nominee->photo);
        $this->assertStringContainsString('/api/nominees/'.$nominee->id.'/photo', $nominee->photo_url);

        $this->getJson('/api/nominees/'.$nominee->id.'/photo')->assertUnauthorized();
        $this->assertNotSame(200, $this->get('/api/nominees/'.$nominee->id.'/photo')->status());

        $member->user->update(['is_active' => true, 'must_change_password' => false]);
        Sanctum::actingAs($member->user);
        $this->get('/api/nominees/'.$nominee->id.'/photo')->assertOk();
    }
}
