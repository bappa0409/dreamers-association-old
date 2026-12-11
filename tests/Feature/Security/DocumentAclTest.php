<?php

namespace Tests\Feature\Security;

use App\Models\Document;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentAclTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingSeeder::class]);
    }

    private function editor(): User
    {
        $role = Role::create([
            'name' => 'doc_editor',
            'display_name' => 'Doc Editor',
            'is_system' => false,
        ]);
        $perms = Permission::whereIn('name', [
            'Document.view',
            'Document.update',
            'Document.delete',
        ])->pluck('id');
        $role->permissions()->sync($perms);

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_private_document_cannot_be_updated_or_deleted_without_manage(): void
    {
        $doc = Document::create([
            'title' => 'Board minutes',
            'original_name' => 'm.pdf',
            'path' => 'documents/m.pdf',
            'disk' => 'local',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size' => 100,
            'visibility' => 'private',
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->editor());

        $this->getJson("/api/documents/{$doc->id}")->assertForbidden();
        $this->putJson("/api/documents/{$doc->id}", ['title' => 'Hacked'])->assertForbidden();
        $this->deleteJson("/api/documents/{$doc->id}")->assertForbidden();

        $this->assertSame('Board minutes', $doc->fresh()->title);
    }
}