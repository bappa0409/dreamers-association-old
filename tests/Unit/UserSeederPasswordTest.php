<?php

namespace Tests\Unit;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserSeederPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    public function test_re_seeding_does_not_reset_an_existing_password(): void
    {
        $this->setSeedEnv('SEED_SYSTEM_ANALYST_EMAIL', 'admin@seed.test');
        $this->setSeedEnv('SEED_SYSTEM_ANALYST_PASSWORD', 'FirstSecret1');

        try {
            $this->seed(UserSeeder::class);
            $user = User::where('email', 'admin@seed.test')->firstOrFail();
            $this->assertTrue(Hash::check('FirstSecret1', $user->password));

            $this->setSeedEnv('SEED_SYSTEM_ANALYST_PASSWORD', 'SecondSecret2');
            $this->seed(UserSeeder::class);

            $this->assertTrue(Hash::check('FirstSecret1', $user->fresh()->password));
            $this->assertFalse(Hash::check('SecondSecret2', $user->fresh()->password));
        } finally {
            $this->unsetSeedEnv('SEED_SYSTEM_ANALYST_EMAIL');
            $this->unsetSeedEnv('SEED_SYSTEM_ANALYST_PASSWORD');
        }
    }

    private function setSeedEnv(string $key, string $value): void
    {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    private function unsetSeedEnv(string $key): void
    {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }
}