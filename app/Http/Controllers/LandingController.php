<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Services\GymService;
use Illuminate\Support\Facades\Auth;

class LandingController extends Controller
{
    /**
     * The public entry page.
     *
     * SaaS mode shows the marketing landing page. Handover mode keeps the
     * existing login page at "/". A signed-in user always goes to their home.
     */
    public function index()
    {
        if (Auth::check()) {
            return redirect(Auth::user()->homeRoute());
        }

        if (! is_saas()) {
            return view('auth.login');
        }

        $plans = SubscriptionPlan::query()
            ->where('status', 'active')
            ->orderBy('price_monthly')
            ->get();

        return view('landing.index', [
            'plans' => $plans,
            'trialDays' => (int) saas_setting('trial_days', GymService::TRIAL_DAYS),
            'symbol' => (string) saas_setting('currency_symbol', config('app.currency_symbol', '₹')),
        ]);
    }
}
