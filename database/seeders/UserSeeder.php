<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $systemAnalystRole = Role::where(
            'name',
            'system_analyst'
        )->first();

        if (!$systemAnalystRole) {
            $this->command->error(
                'System Analyst role not found. Run RoleSeeder first.'
            );

            return;
        }

        $email = (string) env('SEED_SYSTEM_ANALYST_EMAIL', 'admin@gmail.com');
        $plainPassword = env('SEED_SYSTEM_ANALYST_PASSWORD');

        DB::transaction(function () use ($systemAnalystRole, $email, $plainPassword) {
            $user = User::query()->where('email', $email)->first();

            if (!$user) {
                if (!is_string($plainPassword) || $plainPassword === '') {
                    $this->command->warn(
                        'SEED_SYSTEM_ANALYST_PASSWORD is not set; skipping System Analyst user creation.'
                    );

                    return;
                }

                $user = User::create([
                    'name' => 'System Analyst',
                    'email' => $email,
                    'mobile' => env('SEED_SYSTEM_ANALYST_MOBILE', '01928040976'),
                    'password' => Hash::make($plainPassword),
                    'is_active' => true,
                    'role_id' => $systemAnalystRole->id,
                ]);
            } else {
                $user->update([
                    'name' => $user->name ?: 'System Analyst',
                    'is_active' => true,
                    'role_id' => $systemAnalystRole->id,
                ]);
            }

            $user->roles()
                ->syncWithoutDetaching([
                    $systemAnalystRole->id,
                ]);

            $user->forgetAuthorizationCache();
        });

        $this->command->info(
            'System Analyst account seed step finished (existing passwords were not changed).'
        );
    }
}