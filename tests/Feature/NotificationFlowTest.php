<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\ClientService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationFlowTest extends TestCase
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
            'name' => 'Notify Gym',
            'slug' => 'notify-gym-'.uniqid(),
            'email' => 'notify-gym@jackgym.test',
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
            'name' => 'Owner Notify',
            'email' => 'owner-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $owner->roles()->attach(Role::where('slug', 'owner')->first()->id);

        return [$gym, $owner];
    }

    private function makeClient(Gym $gym): Client
    {
        $user = User::create([
            'gym_id' => $gym->id,
            'name' => 'Client Notify',
            'email' => 'client-'.uniqid().'@jackgym.test',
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

    public function test_member_check_in_sends_a_notification_to_the_member(): void
    {
        [$gym] = $this->makeGym();
        $client = $this->makeClient($gym);

        app(AttendanceService::class)->checkInClient($client);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $client->user_id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_new_client_notifies_the_gym_owner(): void
    {
        [$gym, $owner] = $this->makeGym();

        app(ClientService::class)->create([
            'name' => 'Walk In Member',
            'email' => 'walkin-'.uniqid().'@jackgym.test',
        ], $gym->id);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $owner->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_unread_endpoint_returns_the_count_and_the_list(): void
    {
        [$gym] = $this->makeGym();
        $client = $this->makeClient($gym);

        app(AttendanceService::class)->checkInClient($client);

        $response = $this->actingAs($client->user)->getJson(route('notifications.unread'));

        $response->assertOk()
            ->assertJson(['count' => 1])
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.title', 'Checked in');
    }
}
