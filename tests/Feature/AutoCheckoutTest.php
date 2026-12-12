<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Gym;
use App\Models\Role;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AutoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        Carbon::setTestNow(Carbon::parse('2026-06-10 22:30:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeGym(string $closing = '22:00'): Gym
    {
        $gym = Gym::create([
            'name' => 'Auto Gym',
            'slug' => 'auto-gym-'.uniqid(),
            'email' => 'auto-gym@jackgym.test',
            'currency' => 'INR',
            'currency_symbol' => '₹',
            'timezone' => 'Asia/Kolkata',
            'tax_percent' => 0,
            'invoice_prefix' => 'INV',
            'status' => 'active',
            'subscription_status' => 'active',
            'subscription_expires_at' => now()->addMonth(),
        ]);

        $gym->setSetting('closing_time', $closing);

        return $gym;
    }

    private function makeClient(Gym $gym): Client
    {
        $user = User::create([
            'gym_id' => $gym->id,
            'name' => 'Member One',
            'email' => 'member-'.uniqid().'@jackgym.test',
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

    private function makeAttendance(Client $client, ?string $checkOut = null): Attendance
    {
        return Attendance::create([
            'gym_id' => $client->gym_id,
            'client_id' => $client->id,
            'attendance_date' => now()->toDateString(),
            'check_in' => '18:00',
            'check_out' => $checkOut,
            'status' => 'present',
            'source' => 'reception',
        ]);
    }

    public function test_forgotten_check_in_is_closed_at_closing_time(): void
    {
        $gym = $this->makeGym();
        $client = $this->makeClient($gym);
        $record = $this->makeAttendance($client);

        $this->artisan('attendance:auto-checkout')->assertSuccessful();

        $record->refresh();

        $this->assertSame('22:00', substr((string) $record->check_out, 0, 5));
        $this->assertSame(240, $record->duration_minutes);
        $this->assertTrue((bool) $record->auto_checked_out);
        $this->assertSame('auto', $record->check_out_source);
    }

    public function test_member_inside_before_closing_time_is_not_closed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-10 20:00:00'));

        $gym = $this->makeGym();
        $client = $this->makeClient($gym);
        $record = $this->makeAttendance($client);

        $this->artisan('attendance:auto-checkout')->assertSuccessful();

        $this->assertNull($record->fresh()->check_out);
        $this->assertFalse((bool) $record->fresh()->auto_checked_out);
    }

    public function test_manual_check_out_is_not_changed(): void
    {
        $gym = $this->makeGym();
        $client = $this->makeClient($gym);
        $record = $this->makeAttendance($client, '19:30');

        $this->artisan('attendance:auto-checkout')->assertSuccessful();

        $record->refresh();

        $this->assertSame('19:30', substr((string) $record->check_out, 0, 5));
        $this->assertFalse((bool) $record->auto_checked_out);
    }

    public function test_old_open_day_is_closed(): void
    {
        $gym = $this->makeGym();
        $client = $this->makeClient($gym);
        $record = $this->makeAttendance($client);
        $record->update(['attendance_date' => now()->subDay()->toDateString()]);

        $this->artisan('attendance:auto-checkout')->assertSuccessful();

        $record->refresh();

        $this->assertNotNull($record->check_out);
        $this->assertTrue((bool) $record->auto_checked_out);
    }

    public function test_owner_gets_an_auto_checkout_notification(): void
    {
        $gym = $this->makeGym();
        $owner = User::create([
            'gym_id' => $gym->id,
            'name' => 'Owner One',
            'email' => 'owner-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $owner->roles()->attach(Role::where('slug', 'owner')->first()->id);

        $client = $this->makeClient($gym);
        $this->makeAttendance($client);

        $this->artisan('attendance:auto-checkout')->assertSuccessful();

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $owner->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_staff_forgotten_check_in_is_closed(): void
    {
        $gym = $this->makeGym();
        $user = User::create([
            'gym_id' => $gym->id,
            'name' => 'Coach One',
            'email' => 'coach-'.uniqid().'@jackgym.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        $staff = StaffProfile::create([
            'gym_id' => $gym->id,
            'user_id' => $user->id,
            'employee_id' => 'EMP-'.uniqid(),
            'designation' => 'Coach',
            'joining_date' => now()->subYear()->toDateString(),
            'status' => 'active',
        ]);

        $record = StaffAttendance::create([
            'gym_id' => $gym->id,
            'staff_id' => $staff->id,
            'attendance_date' => now()->toDateString(),
            'check_in' => '09:00',
            'status' => 'present',
        ]);

        $this->artisan('attendance:auto-checkout')->assertSuccessful();

        $record->refresh();

        $this->assertSame('22:00', substr((string) $record->check_out, 0, 5));
        $this->assertSame(780, $record->working_minutes);
        $this->assertTrue((bool) $record->auto_checked_out);
    }
}
