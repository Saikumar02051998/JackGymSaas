<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function makeGym(): Gym
    {
        return Gym::create([
            'name' => 'Redirect Gym',
            'slug' => 'redirect-gym-'.uniqid(),
            'email' => 'redirect-gym@jackgym.test',
            'currency' => 'INR',
            'currency_symbol' => '₹',
            'timezone' => 'Asia/Kolkata',
            'tax_percent' => 0,
            'invoice_prefix' => 'INV',
            'status' => 'active',
            'subscription_status' => 'active',
            'subscription_expires_at' => now()->addMonth(),
        ]);
    }

    private function makeUser(string $roleSlug, ?Gym $gym = null): User
    {
        $user = User::create([
            'gym_id' => $gym?->id,
            'name' => ucfirst($roleSlug).' User',
            'email' => $roleSlug.'-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $user->roles()->attach(Role::where('slug', $roleSlug)->first()->id);

        return $user;
    }

    private function login(User $user)
    {
        return $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'secret123',
        ]);
    }

    public function test_saas_owner_lands_on_the_saas_dashboard(): void
    {
        $this->assertTrue(is_saas(), 'This test needs PROJECT_MODE=saas.');

        $this->login($this->makeUser('saas_owner'))
            ->assertRedirect(route('saas.dashboard'));
    }

    public function test_gym_owner_lands_on_the_gym_dashboard(): void
    {
        $gym = $this->makeGym();

        $this->login($this->makeUser('owner', $gym))
            ->assertRedirect(route('dashboard'));
    }

    public function test_staff_roles_land_on_the_gym_dashboard(): void
    {
        $gym = $this->makeGym();

        foreach (['manager', 'coach', 'receptionist'] as $role) {
            $this->login($this->makeUser($role, $gym))
                ->assertRedirect(route('dashboard'));
        }
    }

    public function test_client_lands_on_the_client_dashboard(): void
    {
        $gym = $this->makeGym();

        $this->login($this->makeUser('client', $gym))
            ->assertRedirect(route('client.dashboard'));
    }

    public function test_login_ignores_a_page_saved_before_login(): void
    {
        $this->assertTrue(is_saas(), 'This test needs PROJECT_MODE=saas.');

        $user = $this->makeUser('saas_owner');

        $this->withSession(['url.intended' => '/saas/settings'])
            ->login($user)
            ->assertRedirect(route('saas.dashboard'));
    }
}
