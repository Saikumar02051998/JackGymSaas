<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Seeder;

class SaasSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production') && ! config('app.allow_production_seed')) {
            $this->command?->warn('SaasSeeder skipped: seeding is blocked in production unless ALLOW_PRODUCTION_SEED=true.');

            return;
        }

        $plans = [
            ['name' => 'Trial', 'slug' => 'trial', 'description' => 'Free trial to explore the platform. Expires at the end of the trial period.', 'price_monthly' => 0, 'price_yearly' => 0],
            ['name' => 'Basic', 'slug' => 'basic', 'description' => 'For small gyms starting out.', 'price_monthly' => 499, 'price_yearly' => 4990],
            ['name' => 'Standard', 'slug' => 'standard', 'description' => 'Most popular for growing gyms.', 'price_monthly' => 999, 'price_yearly' => 9990],
            ['name' => 'Premium', 'slug' => 'premium', 'description' => 'Everything for established fitness businesses.', 'price_monthly' => 1499, 'price_yearly' => 14990],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::firstOrCreate(
                ['slug' => $plan['slug']],
                $plan + ['status' => 'active']
            );
        }

        foreach ([
            'saas_trial_days' => '14',
            'saas_currency' => config('app.currency', 'INR'),
            'saas_currency_symbol' => config('app.currency_symbol', '₹'),
        ] as $key => $value) {
            Setting::firstOrCreate(['gym_id' => null, 'key' => $key], ['value' => $value]);
        }

        $email = (string) config('app.demo.saas_admin_email');
        $password = config('app.demo.saas_admin_password');

        if (! $password) {
            $this->command?->warn('SaasSeeder skipped the admin user: set SAAS_ADMIN_PASSWORD in .env first.');

            return;
        }

        if (! User::where('email', $email)->exists()) {
            $role = Role::where('slug', 'saas_owner')->first();

            $user = User::create([
                'name' => 'SaaS Admin',
                'email' => $email,
                'password' => $password,
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            if ($role) {
                $user->roles()->attach($role->id);
            }
        }
    }
}
