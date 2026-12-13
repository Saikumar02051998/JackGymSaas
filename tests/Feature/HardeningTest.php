<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gym;
use App\Models\Payment;
use App\Models\Role;
use App\Models\User;
use App\Services\PaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeGym(): Gym
    {
        return Gym::create([
            'name' => 'Hardening Gym',
            'slug' => 'hardening-'.uniqid(),
            'email' => 'hardening@jackgym.test',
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

    public function test_forgot_password_answers_the_same_for_an_unknown_email(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $response = $this->post('/forgot-password', ['email' => 'ghost-'.uniqid().'@example.com']);

        $response->assertRedirect(route('password.otp'));
        $response->assertSessionHasNoErrors();
        $this->assertSame(
            'A password reset code has been sent to your email.',
            session('status')
        );
    }

    public function test_webhook_with_a_wrong_amount_does_not_complete_the_payment(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $gym = $this->makeGym();

        $user = User::create([
            'gym_id' => $gym->id,
            'name' => 'Paying Client',
            'email' => 'paying-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::where('slug', 'client')->first()->id);

        $client = Client::create([
            'gym_id' => $gym->id,
            'user_id' => $user->id,
            'member_id' => 'H-'.uniqid(),
            'status' => 'active',
        ]);

        $payment = Payment::create([
            'gym_id' => $gym->id,
            'client_id' => $client->id,
            'payment_no' => 'PAY-WEBHOOK',
            'amount' => 1000,
            'discount' => 0,
            'tax' => 0,
            'final_amount' => 1000,
            'payment_method' => 'razorpay',
            'status' => 'processing',
            'payment_date' => now()->toDateString(),
            'gateway' => 'razorpay',
            'transaction_id' => 'pay_test_1',
        ]);

        $service = app(PaymentService::class);

        $wrong = $service->handleWebhook('payment.captured', [
            'payment' => ['entity' => ['id' => 'pay_test_1', 'amount' => 5000]],
        ]);

        $this->assertFalse($wrong['handled']);
        $this->assertSame('amount_mismatch', $wrong['reason']);
        $this->assertSame('processing', $payment->fresh()->status);

        $right = $service->handleWebhook('payment.captured', [
            'payment' => ['entity' => ['id' => 'pay_test_1', 'amount' => 100000]],
        ]);

        $this->assertTrue($right['handled']);
        $this->assertSame('success', $payment->fresh()->status);
    }
}
