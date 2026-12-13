<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gym;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Role;
use App\Models\User;
use App\Services\MembershipService;
use App\Services\MoneyCalculator;
use App\Services\PaymentService;
use App\Services\ReportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function makeGym(): array
    {
        $gym = Gym::create([
            'name' => 'Money Gym',
            'slug' => 'money-gym-'.uniqid(),
            'email' => 'money-gym@jackgym.test',
            'currency' => 'INR',
            'currency_symbol' => '₹',
            'timezone' => 'Asia/Kolkata',
            'tax_percent' => 0,
            'invoice_prefix' => 'INV',
            'status' => 'active',
            'subscription_status' => 'active',
            'subscription_expires_at' => now()->addMonth(),
        ]);

        $owner = User::create([
            'gym_id' => $gym->id,
            'name' => 'Owner Money',
            'email' => 'owner-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $owner->roles()->attach(Role::where('slug', 'owner')->first()->id);

        $clientUser = User::create([
            'gym_id' => $gym->id,
            'name' => 'Client Money',
            'email' => 'client-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $clientUser->roles()->attach(Role::where('slug', 'client')->first()->id);

        $client = Client::create([
            'gym_id' => $gym->id,
            'user_id' => $clientUser->id,
            'member_id' => 'M-'.uniqid(),
            'status' => 'active',
        ]);

        return [$gym, $client, $owner];
    }

    private function makeMembership(Gym $gym, Client $client): Membership
    {
        $plan = MembershipPlan::create([
            'gym_id' => $gym->id,
            'name' => 'Monthly',
            'duration_days' => 30,
            'duration_label' => '30 days',
            'price' => 1000,
            'discount' => 0,
            'tax' => 0,
            'final_amount' => 1000,
            'status' => 'active',
        ]);

        return app(MembershipService::class)->create($client, $plan);
    }

    public function test_part_payments_change_the_membership_status_until_it_is_paid(): void
    {
        [$gym, $client] = $this->makeGym();
        $membership = $this->makeMembership($gym, $client);

        $first = app(PaymentService::class)->createForMembership($client, $membership, ['amount' => 400]);
        app(PaymentService::class)->completePayment($first, [], 'test');

        $this->assertSame('partially_paid', $membership->fresh()->payment_status);
        $this->assertSame(600.0, app(MoneyCalculator::class)->outstanding($membership->fresh()));

        $second = app(PaymentService::class)->createForMembership($client, $membership->fresh(), ['amount' => 600]);
        app(PaymentService::class)->completePayment($second, [], 'test');

        $this->assertSame('paid', $membership->fresh()->payment_status);
        $this->assertSame(0.0, app(MoneyCalculator::class)->outstanding($membership->fresh()));
    }

    public function test_payment_screens_render_with_a_part_payment(): void
    {
        [$gym, $client, $owner] = $this->makeGym();
        $membership = $this->makeMembership($gym, $client);

        $payment = app(PaymentService::class)->createForMembership($client, $membership, ['amount' => 400]);
        app(PaymentService::class)->completePayment($payment, [], 'test');

        $this->actingAs($owner)->get(route('payments.index'))->assertOk();
        $this->actingAs($owner)->get(route('payments.show', $payment))->assertOk();
        $this->actingAs($owner)->get(route('memberships.index'))->assertOk();
        $this->actingAs($owner)->get(route('reports.finance'))->assertOk();
    }

    public function test_a_payment_cannot_be_more_than_the_amount_due(): void
    {
        [$gym, $client] = $this->makeGym();
        $membership = $this->makeMembership($gym, $client);

        $this->expectException(ValidationException::class);

        app(PaymentService::class)->createForMembership($client, $membership, ['amount' => 1200]);
    }

    public function test_refund_keeps_the_advance_fee_and_blocks_a_second_refund(): void
    {
        [$gym, $client] = $this->makeGym();
        $membership = $this->makeMembership($gym, $client);

        $first = app(PaymentService::class)->createForMembership($client, $membership, ['amount' => 400]);
        app(PaymentService::class)->completePayment($first, [], 'test');

        $second = app(PaymentService::class)->createForMembership($client, $membership->fresh(), ['amount' => 600]);
        app(PaymentService::class)->completePayment($second, [], 'test');

        $result = app(PaymentService::class)->refund($second->fresh(), 600, 100, 'Member left');

        $this->assertTrue($result['success']);

        $payment = $second->fresh();
        $this->assertSame('refunded', $payment->status);

        $refund = $payment->transactions()->where('transaction_type', 'refund')->first();
        $this->assertEquals(500.0, (float) $refund->amount);
        $this->assertEquals(100.0, (float) $refund->advance_fee);

        $this->assertSame('partially_paid', $membership->fresh()->payment_status);
        $this->assertSame(500.0, app(MoneyCalculator::class)->outstanding($membership->fresh()));

        $again = app(PaymentService::class)->refund($payment, 0.01, 0, 'Try again');
        $this->assertFalse($again['success']);

        $report = app(ReportService::class)->revenueReport();

        $this->assertSame(1000.0, (float) $report['gross_revenue']);
        $this->assertSame(500.0, (float) $report['refunds']);
        $this->assertSame(100.0, (float) $report['advance_kept']);
        $this->assertSame(500.0, (float) $report['total_revenue']);
    }
}
