<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Services\OtpService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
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
            'name' => 'Secure Gym',
            'slug' => 'secure-gym-'.uniqid(),
            'email' => 'secure-'.uniqid().'@jackgym.test',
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

    private function makeOwner(Gym $gym, bool $verified = true): User
    {
        $user = User::create([
            'gym_id' => $gym->id,
            'name' => 'Secure Owner',
            'email' => 'owner-'.uniqid().'@jackgym.test',
            'phone' => '+91 90000 12345',
            'password' => 'secret123',
            'email_verified_at' => $verified ? now() : null,
            'status' => 'active',
        ]);

        $user->roles()->attach(Role::where('slug', 'owner')->first()->id);

        return $user;
    }

    public function test_login_accepts_email_only(): void
    {
        $gym = $this->makeGym();
        $owner = $this->makeOwner($gym);

        $this->post('/login', ['email' => $owner->phone, 'password' => 'secret123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->post('/login', ['email' => $owner->email, 'password' => 'secret123'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($owner);
    }

    public function test_unverified_user_sees_the_banner_and_can_verify(): void
    {
        $gym = $this->makeGym();
        $owner = $this->makeOwner($gym, false);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Your email is not verified.');

        $otp = app(OtpService::class)->issue($owner);

        $this->actingAs($owner)->post(route('verification.verify'), ['otp' => $otp])
            ->assertRedirect(route('dashboard'));

        $this->assertNotNull($owner->fresh()->email_verified_at);
    }

    public function test_otp_is_hashed_and_blocks_after_five_wrong_tries(): void
    {
        $gym = $this->makeGym();
        $owner = $this->makeOwner($gym, false);

        $otp = app(OtpService::class)->issue($owner);
        $fresh = $owner->fresh();

        $this->assertNull($fresh->email_otp);
        $this->assertSame(64, strlen((string) $fresh->email_otp_hash));
        $this->assertNotSame($otp, $fresh->email_otp_hash);

        $wrong = str_pad((string) (((int) $otp + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        $otpService = app(OtpService::class);

        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($otpService->verify($owner->fresh(), $wrong));
        }

        $this->assertFalse($otpService->verify($owner->fresh(), $otp));
        $this->assertNull($owner->fresh()->email_otp_hash);
    }

    public function test_audit_logs_are_limited_to_the_current_gym(): void
    {
        $gymA = $this->makeGym();
        $gymB = $this->makeGym();
        $ownerA = $this->makeOwner($gymA);
        $ownerB = $this->makeOwner($gymB);

        AuditLog::create([
            'user_id' => $ownerA->id,
            'gym_id' => $gymA->id,
            'action' => 'test.own',
            'description' => 'Own gym entry',
        ]);

        AuditLog::create([
            'user_id' => $ownerB->id,
            'gym_id' => $gymB->id,
            'action' => 'test.other',
            'description' => 'Other gym entry',
        ]);

        $this->actingAs($ownerA)->get(route('audit.index'))
            ->assertOk()
            ->assertSee('Own gym entry')
            ->assertDontSee('Other gym entry');
    }

    public function test_security_headers_are_set(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
