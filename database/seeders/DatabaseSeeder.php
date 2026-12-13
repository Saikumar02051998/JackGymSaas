<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production') && ! config('app.allow_production_seed')) {
            $this->command?->error('Seeding is blocked in production. Set ALLOW_PRODUCTION_SEED=true only when you are sure.');

            return;
        }

        $this->call([
            RolesAndPermissionsSeeder::class,
            GymSeeder::class,
            DefaultUsersSeeder::class,
            MembershipPlanSeeder::class,
            ExpenseCategorySeeder::class,
        ]);

        if (is_saas()) {
            $this->call(SaasSeeder::class);
            $this->call(SaasOwnerSeeder::class);
        }

        if (config('app.seed_demo_data')) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
