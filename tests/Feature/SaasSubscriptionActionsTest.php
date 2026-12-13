<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Gym;
use App\Models\Role;
use App\Models\SaasPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasSubscriptionActionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        SubscriptionPlan::create([
            'name' => 'Basic',
            'slug' => 'basic',
            'description' => 'Basic plan',
            'price_monthly' => 499,
            'price_yearly' => 4990,
            'status' => 'active',
        ]);

        $this->admin = User::create([
            'name' => 'SaaS Admin',
            'email' => 'saas-admin-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $this->admin->roles()->attach(Role::where('slug', 'saas_owner')->first()->id);

        $this->gym = Gym::create([
            'name' => 'Test Gym',
            'slug' => 'test-gym-'.uniqid(),
            'email' => 'test-gym@jackgym.test',
            'currency' => 'INR',
            'currency_symbol' => '₹',
            'timezone' => 'Asia/Kolkata',
            'tax_percent' => 0,
            'invoice_prefix' => 'INV',
            'status' => 'active',
            'subscription_status' => 'expired',
            'subscription_expires_at' => now()->subDays(5),
        ]);
    }

    public function test_admin_can_see_the_actions_on_the_gym_page(): void
    {
        $this->actingAs($this->admin)
            ->get(route('saas.gyms.show', $this->gym))
            ->assertStatus(200)
            ->assertSee('Extend trial')
            ->assertSee('Activate plan')
            ->assertSee('Record gym expense');
    }

    public function test_admin_can_extend_an_expired_trial(): void
    {
        $this->actingAs($this->admin)
            ->post(route('saas.gyms.extend-trial', $this->gym), ['days' => 10])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $gym = $this->gym->fresh();

        $this->assertSame('trial', $gym->subscription_status);
        $this->assertTrue($gym->subscription_expires_at->isFuture());
        $this->assertSame(now()->startOfDay()->addDays(10)->toDateString(), $gym->subscription_expires_at->toDateString());
        $this->assertSame(0, SaasPayment::count());
    }

    public function test_extending_an_active_plan_adds_days_and_keeps_it_active(): void
    {
        $expiry = now()->addDays(5);
        $this->gym->update(['subscription_status' => 'active', 'subscription_expires_at' => $expiry]);

        $this->actingAs($this->admin)
            ->post(route('saas.gyms.extend-trial', $this->gym), ['days' => 7])
            ->assertSessionHasNoErrors();

        $gym = $this->gym->fresh();

        $this->assertSame('active', $gym->subscription_status);
        $this->assertSame($expiry->copy()->addDays(7)->toDateString(), $gym->subscription_expires_at->toDateString());
    }

    public function test_admin_can_activate_a_plan_with_cash_and_record_the_expense(): void
    {
        $plan = SubscriptionPlan::first();

        $this->actingAs($this->admin)
            ->post(route('saas.gyms.activate', $this->gym), [
                'subscription_plan_id' => $plan->id,
                'billing_cycle' => 'monthly',
                'amount' => 499,
                'payment_method' => 'cash',
                'record_expense' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $gym = $this->gym->fresh();
        $payment = SaasPayment::firstOrFail();

        $this->assertSame('active', $gym->subscription_status);
        $this->assertSame($plan->id, $gym->subscription_plan_id);
        $this->assertTrue($gym->subscription_expires_at->isFuture());
        $this->assertSame('paid', $payment->status);
        $this->assertSame('cash', $payment->payment_method);
        $this->assertSame(1, Expense::where('gym_id', $gym->id)->count());
    }

    public function test_admin_can_activate_without_recording_an_expense(): void
    {
        $plan = SubscriptionPlan::first();

        $this->actingAs($this->admin)
            ->post(route('saas.gyms.activate', $this->gym), [
                'subscription_plan_id' => $plan->id,
                'billing_cycle' => 'yearly',
                'amount' => 0,
                'payment_method' => 'manual',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('active', $this->gym->fresh()->subscription_status);
        $this->assertSame(0, Expense::count());
    }

    public function test_gym_owner_cannot_use_subscription_actions(): void
    {
        // Active gym, so the request reaches the saas.owner check.
        $this->gym->update(['subscription_status' => 'active', 'subscription_expires_at' => now()->addMonth()]);

        $owner = User::create([
            'gym_id' => $this->gym->id,
            'name' => 'Owner',
            'email' => 'owner-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $owner->roles()->attach(Role::where('slug', 'owner')->first()->id);

        $this->actingAs($owner)
            ->post(route('saas.gyms.extend-trial', $this->gym), ['days' => 10])
            ->assertStatus(403);

        $this->actingAs($owner)
            ->post(route('saas.gyms.activate', $this->gym), [
                'subscription_plan_id' => SubscriptionPlan::first()->id,
                'billing_cycle' => 'monthly',
                'payment_method' => 'cash',
            ])
            ->assertStatus(403);

        $this->assertSame(0, SaasPayment::count());
    }
}
