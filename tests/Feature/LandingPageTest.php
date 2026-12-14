<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_saas_mode_shows_the_landing_page_at_the_root(): void
    {
        config(['app.project_mode' => 'saas']);

        SubscriptionPlan::create([
            'name' => 'Standard',
            'slug' => 'standard',
            'description' => 'For growing gyms.',
            'price_monthly' => 999,
            'price_yearly' => 9990,
            'status' => 'active',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Create your gym')
            ->assertSee('Standard')
            ->assertSee('999');
    }

    public function test_handover_mode_keeps_the_login_page_at_the_root(): void
    {
        config(['app.project_mode' => 'handover']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Welcome back')
            ->assertDontSee('Run your gym');
    }
}
