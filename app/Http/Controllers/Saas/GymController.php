<?php

namespace App\Http\Controllers\Saas;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Models\SubscriptionPlan;
use App\Services\GymService;
use App\Services\NotificationService;
use App\Services\SaasPaymentService;
use Illuminate\Http\Request;

class GymController extends Controller
{
    public function __construct(protected NotificationService $notifications) {}

    public function index(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('saas.gyms.view'), 403);

        $query = Gym::with('subscriptionPlan')->withCount('users');

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('subscription_status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        $gyms = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $summary = [
            'total' => Gym::count(),
            'active' => Gym::where('subscription_status', 'active')->count(),
            'trial' => Gym::where('subscription_status', 'trial')->count(),
            'expired' => Gym::whereIn('subscription_status', ['expired', 'suspended'])->count(),
        ];

        return view('saas.gyms', compact('gyms', 'summary'));
    }

    public function show(Gym $gym)
    {
        abort_unless(auth()->user()->hasPermission('saas.gyms.view'), 403);

        $gym->load(['subscriptionPlan', 'users.roles']);

        $owner = $gym->users()
            ->whereHas('roles', fn ($q) => $q->where('slug', 'owner'))
            ->first();

        $payments = $gym->saasPayments()
            ->with('subscriptionPlan')
            ->orderByDesc('created_at')
            ->paginate(15);

        $plans = SubscriptionPlan::where('status', 'active')->orderBy('price_monthly')->get();

        return view('saas.gym-show', compact('gym', 'payments', 'owner', 'plans'));
    }

    public function extendTrial(Request $request, Gym $gym)
    {
        abort_unless(auth()->user()->hasPermission('saas.gyms.manage'), 403);

        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $current = $gym->subscription_expires_at;
        $base = ($current && $current->isFuture()) ? $current->copy() : now()->startOfDay();
        $newExpiry = $base->copy()->addDays((int) $data['days']);

        $keepActive = $gym->subscription_status === 'active' && $gym->isSubscriptionActive();
        $oldExpiry = $current?->format('d M Y') ?? 'none';

        $gym->subscription_status = $keepActive ? 'active' : 'trial';
        $gym->subscription_expires_at = $newExpiry;
        $gym->save();

        audit_log(
            'saas.gym.trial_extended',
            'saas',
            $gym->id,
            "Extended {$gym->name} by {$data['days']} days. Expiry: {$oldExpiry} to {$newExpiry->format('d M Y')}.",
            ['subscription_expires_at' => $oldExpiry],
            ['subscription_expires_at' => $newExpiry->format('d M Y')]
        );

        $this->notifications->subscriptionExtended($gym, $newExpiry->format('d M Y'));

        return back()->with('success', "Subscription extended to {$newExpiry->format('d M Y')}.");
    }

    public function activate(Request $request, Gym $gym)
    {
        abort_unless(auth()->user()->hasPermission('saas.gyms.manage'), 403);

        $data = $request->validate([
            'subscription_plan_id' => ['required', 'exists:subscription_plans,id'],
            'billing_cycle' => ['required', 'in:monthly,yearly'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,bank_transfer,cheque,upi,manual'],
            'period_start' => ['nullable', 'date'],
            'invoice_ref' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $data['gym_id'] = $gym->id;
        $data['recorded_by'] = auth()->id();
        $data['record_expense'] = $request->boolean('record_expense');
        $data['notes'] = $data['notes'] ?? "Offline activation by {$data['payment_method']}";

        $payment = app(SaasPaymentService::class)->recordManualPayment($data);

        audit_log('saas.gym.activated', 'saas', $gym->id, "{$gym->name} activated on plan #{$payment->subscription_plan_id} by {$data['payment_method']}");

        return back()->with('success', 'Plan activated. New expiry: '.$gym->fresh()->subscription_expires_at?->format('d M Y').'.');
    }

    public function resetOwnerPassword(Request $request, Gym $gym)
    {
        abort_unless(auth()->user()->hasPermission('saas.gyms.manage'), 403);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $owner = $gym->users()
            ->whereHas('roles', fn ($q) => $q->where('slug', 'owner'))
            ->first();

        if (! $owner) {
            return back()->withErrors(['password' => 'No gym owner found for this gym.']);
        }

        $owner->update(['password' => $data['password']]);

        audit_log('saas.gym.owner_password', 'saas', $owner->id, "Password reset for gym owner {$owner->name} ({$gym->name})");

        return back()->with('success', "Password updated for {$owner->name}.");
    }

    public function toggleStatus(Request $request, Gym $gym)
    {
        abort_unless(auth()->user()->hasPermission('saas.gyms.manage'), 403);

        $data = $request->validate([
            'subscription_status' => ['required', 'in:active,trial,expired,suspended'],
        ]);

        $gym->subscription_status = $data['subscription_status'];
        $gym->save();

        if (in_array($data['subscription_status'], ['trial', 'active'], true) && ! $gym->subscription_expires_at) {
            $gym->subscription_expires_at = now()->addDays((int) saas_setting('trial_days', GymService::TRIAL_DAYS));
            $gym->save();
        }

        audit_log('saas.gym.status', 'saas', $gym->id, "Gym {$gym->name} subscription status set to {$data['subscription_status']}");

        $this->notifications->gymStatusChanged($gym, $data['subscription_status']);

        return back()->with('success', 'Gym subscription status updated.');
    }
}
