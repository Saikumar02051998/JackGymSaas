<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function makeGym(string $label): array
    {
        $gym = Gym::create([
            'name' => 'Gym '.$label,
            'slug' => 'gym-'.strtolower($label).'-'.uniqid(),
            'email' => strtolower($label).'-gym@jackgym.test',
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
            'name' => 'Owner '.$label,
            'email' => 'owner-'.strtolower($label).'-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $owner->roles()->attach(Role::where('slug', 'owner')->first()->id);

        return [$gym, $owner];
    }

    private function makeClient(Gym $gym, string $name): Client
    {
        $user = User::create([
            'gym_id' => $gym->id,
            'name' => $name,
            'email' => strtolower($name).'-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::where('slug', 'client')->first()->id);

        return Client::create([
            'gym_id' => $gym->id,
            'user_id' => $user->id,
            'member_id' => 'M-'.uniqid(),
            'status' => 'active',
        ]);
    }

    public function test_owner_cannot_open_a_client_of_another_gym(): void
    {
        [, $ownerA] = $this->makeGym('a');
        [$gymB] = $this->makeGym('b');
        $clientB = $this->makeClient($gymB, 'Other Gym Member');

        $this->actingAs($ownerA)->get(route('clients.edit', $clientB))->assertStatus(404);
        $this->actingAs($ownerA)->get(route('clients.show', $clientB))->assertStatus(404);
    }

    public function test_owner_cannot_create_a_payment_for_a_client_of_another_gym(): void
    {
        [, $ownerA] = $this->makeGym('a');
        [$gymB] = $this->makeGym('b');
        $clientB = $this->makeClient($gymB, 'Other Gym Member');

        $this->actingAs($ownerA)
            ->post(route('payments.store'), [
                'client_id' => $clientB->id,
                'amount' => 1000,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('client_id');
    }

    public function test_webhook_post_needs_no_csrf_token(): void
    {
        $this->postJson(route('payments.webhook'), ['event' => 'payment.captured'])
            ->assertStatus(400)
            ->assertJson(['status' => 'invalid signature']);
    }
}
