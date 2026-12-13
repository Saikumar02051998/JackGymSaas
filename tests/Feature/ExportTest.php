<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gym;
use App\Models\Payment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private Gym $gym;

    private User $owner;

    private User $clientUser;

    private Client $client;

    private Client $otherClient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->gym = Gym::create([
            'name' => 'Export Gym',
            'slug' => 'export-gym-'.uniqid(),
            'email' => 'export-gym@jackgym.test',
            'currency' => 'INR',
            'currency_symbol' => '₹',
            'timezone' => 'Asia/Kolkata',
            'tax_percent' => 0,
            'invoice_prefix' => 'INV',
            'status' => 'active',
            'subscription_status' => 'active',
            'subscription_expires_at' => now()->addMonth(),
        ]);

        $this->owner = $this->makeUser('owner', 'owner');

        $this->clientUser = $this->makeUser('client', 'client');
        $this->client = $this->makeClient($this->clientUser, 'M-ONE');

        $this->otherClient = $this->makeClient($this->makeUser('client', 'client'), 'M-TWO');

        $this->makePayment($this->client, 'PAY-ONE');
        $this->makePayment($this->otherClient, 'PAY-TWO');
    }

    private function makeUser(string $role, string $prefix): User
    {
        $user = User::create([
            'gym_id' => $this->gym->id,
            'name' => ucfirst($prefix).' User',
            'email' => $prefix.'-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        $user->roles()->attach(Role::where('slug', $role)->first()->id);

        return $user;
    }

    private function makeClient(User $user, string $memberId): Client
    {
        return Client::create([
            'gym_id' => $this->gym->id,
            'user_id' => $user->id,
            'member_id' => $memberId,
            'status' => 'active',
        ]);
    }

    private function makePayment(Client $client, string $number): Payment
    {
        return Payment::create([
            'gym_id' => $this->gym->id,
            'client_id' => $client->id,
            'payment_no' => $number,
            'amount' => 1000,
            'discount' => 0,
            'tax' => 0,
            'final_amount' => 1000,
            'payment_method' => 'cash',
            'status' => 'success',
            'payment_date' => now()->toDateString(),
        ]);
    }

    public function test_owner_downloads_payments_as_csv_excel_and_pdf(): void
    {
        $this->actingAs($this->owner);

        $csv = $this->get('/exports/payments/csv');
        $csv->assertOk();
        $this->assertStringContainsString('PAY-ONE', $csv->streamedContent());

        $this->get('/exports/payments/xlsx')->assertOk();
        $this->get('/exports/payments/pdf')->assertOk();
    }

    public function test_unknown_module_is_not_found(): void
    {
        $this->actingAs($this->owner)
            ->get('/exports/users/csv')
            ->assertNotFound();

        $this->actingAs($this->owner)
            ->get('/exports/payments/docx')
            ->assertNotFound();
    }

    public function test_user_without_permission_cannot_export(): void
    {
        $user = User::create([
            'gym_id' => $this->gym->id,
            'name' => 'No Role',
            'email' => 'no-role-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get('/exports/payments/csv')
            ->assertForbidden();
    }

    public function test_client_exports_only_own_payments(): void
    {
        $response = $this->actingAs($this->clientUser)
            ->get('/client/exports/payments/csv');

        $response->assertOk();

        $body = $response->streamedContent();

        $this->assertStringContainsString('PAY-ONE', $body);
        $this->assertStringNotContainsString('PAY-TWO', $body);

        $this->actingAs($this->clientUser)
            ->get('/client/exports/expenses/csv')
            ->assertNotFound();
    }
}
