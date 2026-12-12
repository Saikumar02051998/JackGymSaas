<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            GymSeeder::class,
            DefaultUsersSeeder::class,
            MembershipPlanSeeder::class,
            ExpenseCategorySeeder::class,
        ]);

        if (is_saas()) {
            $this->call(SaasSeeder::class);
        }
    }
}
