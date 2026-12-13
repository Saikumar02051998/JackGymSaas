<?php

namespace App\Console\Commands;

use App\Models\ExpenseCategory;
use App\Models\Gym;
use App\Models\MembershipPlan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

class SeedCheck extends Command
{
    protected $signature = 'app:seed-check';

    protected $description = 'Check that base data is seeded and that demo accounts are safe.';

    public function handle(): int
    {
        $production = app()->environment('production');
        $problems = 0;

        $roles = Role::count();
        $gyms = Gym::count();
        $owners = User::whereHas('roles', fn ($query) => $query->where('slug', 'owner'))->count();
        $plans = MembershipPlan::count();
        $categories = ExpenseCategory::count();

        $this->table(['Check', 'Count'], [
            ['Roles', $roles],
            ['Gyms', $gyms],
            ['Owners', $owners],
            ['Membership plans', $plans],
            ['Expense categories', $categories],
        ]);

        foreach ([
            'Roles' => [$roles, 'Run: php artisan db:seed --class=RolesAndPermissionsSeeder'],
            'Gyms' => [$gyms, 'Run: php artisan db:seed --class=GymSeeder'],
            'Owners' => [$owners, 'Run: php artisan db:seed --class=DefaultUsersSeeder'],
            'Membership plans' => [$plans, 'Run: php artisan db:seed --class=MembershipPlanSeeder'],
            'Expense categories' => [$categories, 'Run: php artisan db:seed --class=ExpenseCategorySeeder'],
        ] as $label => [$count, $fix]) {
            if ($count < 1) {
                $this->error("Missing {$label}. {$fix}");
                $problems++;
            }
        }

        if ($production) {
            if (config('app.allow_production_seed')) {
                $this->warn('ALLOW_PRODUCTION_SEED is true. Turn it off after seeding.');
                $problems++;
            }

            if (config('app.seed_demo_data')) {
                $this->error('SEED_DEMO_DATA is true in production. Demo clients must not exist in production.');
                $problems++;
            }

            $demoUsers = User::whereIn('email', [
                (string) config('app.demo.owner_email'),
                (string) config('app.demo.saas_admin_email'),
            ])->count();

            if ($demoUsers > 0) {
                $this->warn("{$demoUsers} seed admin account(s) exist. Change their passwords before go-live.");
            }
        } else {
            foreach ([
                'DEMO_OWNER_PASSWORD' => config('app.demo.owner_password'),
                'DEMO_CLIENT_PASSWORD' => config('app.demo.client_password'),
            ] as $key => $value) {
                if (! $value) {
                    $this->line("{$key} is not set. Demo accounts that need it are skipped.");
                }
            }
        }

        if ($problems === 0) {
            $this->info('Seed check passed.');

            return self::SUCCESS;
        }

        $this->error("Seed check found {$problems} problem(s).");

        return self::FAILURE;
    }
}
