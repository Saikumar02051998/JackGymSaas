<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo SaaS owner account.
 *
 * These credentials are demo data. Change the password before any real deploy.
 * This seeder runs only when PROJECT_MODE=saas and never in production.
 */
class SaasOwnerSeeder extends Seeder
{
    private const EMAIL = 'saasowner@gmail.com';

    private const PASSWORD = 'Test@123';

    public function run(): void
    {
        if (! is_saas()) {
            $this->command?->warn('SaasOwnerSeeder skipped: PROJECT_MODE is not saas.');

            return;
        }

        if (app()->environment('production') && ! config('app.allow_production_seed')) {
            $this->command?->warn('SaasOwnerSeeder skipped: seeding is blocked in production unless ALLOW_PRODUCTION_SEED=true.');

            return;
        }

        $role = Role::where('slug', 'saas_owner')->first();

        if (! $role) {
            $this->command?->warn('SaasOwnerSeeder skipped: run RolesAndPermissionsSeeder first.');

            return;
        }

        $user = User::updateOrCreate(
            ['email' => self::EMAIL],
            [
                'gym_id' => null,
                'name' => 'SaaS Owner',
                'password' => self::PASSWORD,
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->command?->info('SaaS owner ready: '.self::EMAIL);
    }
}
