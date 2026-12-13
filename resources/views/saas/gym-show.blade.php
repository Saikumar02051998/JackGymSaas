<x-layouts.app
    title="{{ $gym->name }}"
    description="Subscription and account details for this gym."
    :breadcrumbs="[['label' => 'SaaS', 'url' => route('saas.dashboard')], ['label' => 'Gyms', 'url' => route('saas.gyms.index')], ['label' => $gym->name]]">

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card title="Gym">
            <div class="space-y-3 text-sm">
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Status</span>
                    <div id="gym-status-badge"><x-badge :color="match($gym->subscription_status) { 'active' => 'green', 'trial' => 'blue', 'expired' => 'red', 'suspended' => 'purple', default => 'gray' }">{{ $gym->subscriptionStatusLabel() }}</x-badge></div>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Email</span>
                    <span class="font-medium text-ink-900 dark:text-white">{{ $gym->email ?? '—' }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Phone</span>
                    <span class="font-medium text-ink-900 dark:text-white">{{ $gym->phone ?? '—' }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Slug</span>
                    <span class="font-medium text-ink-900 dark:text-white">{{ $gym->slug }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Members</span>
                    <span class="font-medium text-ink-900 dark:text-white">{{ $gym->clients()->count() }}</span>
                </div>
            </div>
        </x-card>

        <x-card title="Subscription">
            <div class="space-y-3 text-sm">
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Plan</span>
                    <span class="font-medium text-ink-900 dark:text-white">{{ $gym->subscriptionPlan?->name ?? '—' }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Billing cycle</span>
                    <span class="font-medium text-ink-900 dark:text-white">{{ $gym->subscription_billing_cycle ? ucfirst($gym->subscription_billing_cycle) : '—' }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-ink-400">Expires</span>
                    <span class="font-medium text-ink-900 dark:text-white">{{ $gym->subscription_expires_at ? $gym->subscription_expires_at->format('d M Y') : '—' }}</span>
                </div>

                @if (auth()->user()->hasPermission('saas.gyms.manage'))
                    <form method="POST" action="{{ route('saas.gyms.status', $gym) }}" data-ajax data-refresh="#gym-status-badge" class="border-t border-ink-100 pt-4 dark:border-ink-800">
                        @csrf
                        <label class="mb-1 block text-xs font-semibold text-ink-900 dark:text-white">Change status</label>
                        <select name="subscription_status" class="input w-full">
                            @foreach (['active' => 'Active', 'trial' => 'Trial', 'expired' => 'Expired', 'suspended' => 'Suspended'] as $value => $label)
                                <option value="{{ $value }}" {{ $gym->subscription_status === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-actions mt-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                            <x-button type="submit">
                                <x-icon name="save" class="size-4" />
                                Save
                            </x-button>
                        </div>
                        <p class="mt-1.5 text-xs text-ink-400">This changes the status only. It does not change the expiry date. Use Extend trial or Activate plan for that.</p>
                    </form>
                @endif
            </div>
        </x-card>

        <x-card title="Users">
            <ul class="divide-y divide-ink-100 dark:divide-ink-800">
                @forelse ($gym->users->take(8) as $user)
                    <li class="flex items-center justify-between gap-2 py-2.5 text-sm">
                        <div class="min-w-0">
                            <p class="font-medium text-ink-900 dark:text-white">{{ $user->name }}</p>
                            <p class="truncate text-xs text-ink-400">{{ $user->email ?? $user->phone }}</p>
                        </div>
                        <x-badge color="gray">{{ $user->roles->first()?->name ?? '—' }}</x-badge>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-ink-400">No users.</li>
                @endforelse
            </ul>

            @if ($owner && auth()->user()->hasPermission('saas.gyms.manage'))
                <form method="POST" action="{{ route('saas.gyms.owner-password', $gym) }}" data-ajax class="mt-4 space-y-3 border-t border-ink-100 pt-4 dark:border-ink-800">
                    @csrf
                    <p class="text-xs font-semibold text-ink-900 dark:text-white">Reset {{ $owner->name }}'s password</p>
                    <div>
                        <div class="relative">
                            <input type="password" name="password" class="input !pr-11" placeholder="New password" autocomplete="new-password" required>
                            <button type="button" x-data="{ show: false }"
                                    @click="const input = $el.closest('.relative').querySelector('input'); input.type = show ? 'password' : 'text'; show = !show"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-ink-400 transition-colors hover:text-ink-600 dark:text-ink-200 dark:hover:text-ink-50"
                                    aria-label="Toggle password visibility">
                                <x-icon name="eye" class="size-4" x-show="!show" />
                                <x-icon name="eye-slash" class="size-4" x-show="show" x-cloak />
                            </button>
                        </div>
                        @error('password')
                            <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="relative">
                        <input type="password" name="password_confirmation" class="input !pr-11" placeholder="Confirm new password" autocomplete="new-password" required>
                        <button type="button" x-data="{ show: false }"
                                @click="const input = $el.closest('.relative').querySelector('input'); input.type = show ? 'password' : 'text'; show = !show"
                                class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-ink-400 transition-colors hover:text-ink-600 dark:text-ink-200 dark:hover:text-ink-50"
                                aria-label="Toggle password visibility">
                            <x-icon name="eye" class="size-4" x-show="!show" />
                            <x-icon name="eye-slash" class="size-4" x-show="show" x-cloak />
                        </button>
                    </div>
                    <div class="form-actions flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                        <x-button type="submit">Reset Password</x-button>
                    </div>
                </form>
            @endif
        </x-card>
    </div>

    @if (auth()->user()->hasPermission('saas.gyms.manage'))
        <x-card title="Subscription actions" class="mt-6">
            <div class="grid gap-6 lg:grid-cols-3">
                <form method="POST" action="{{ route('saas.gyms.extend-trial', $gym) }}" class="space-y-4">
                    @csrf
                    <div>
                        <h4 class="text-sm font-bold text-ink-900 dark:text-white">Extend trial</h4>
                        <p class="mt-1 text-xs text-ink-400">Adds days to the current expiry. No payment is recorded. An active plan stays active.</p>
                    </div>
                    <x-input label="Days" name="days" type="number" min="1" max="365" value="{{ old('days', 7) }}" required help="1 to 365 days." />
                    <x-input label="Note" name="notes" value="{{ old('notes') }}" placeholder="Reason for the extension" />
                    <div class="form-actions flex flex-col gap-2 border-t border-ink-100 pt-4 dark:border-ink-800 sm:flex-row sm:items-center sm:justify-end">
                        <x-button type="submit">
                            <x-icon name="calendar" class="size-4" />
                            Extend trial
                        </x-button>
                    </div>
                </form>

                <form method="POST" action="{{ route('saas.gyms.activate', $gym) }}" class="space-y-4 border-t border-ink-100 pt-6 lg:col-span-2 lg:border-t-0 lg:pt-0 dark:border-ink-800">
                    @csrf
                    <div>
                        <h4 class="text-sm font-bold text-ink-900 dark:text-white">Activate plan (offline payment)</h4>
                        <p class="mt-1 text-xs text-ink-400">Use this for cash, UPI, cheque or bank transfer. The gym becomes active, and the amount is added as a gym expense.</p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-field label="Plan" name="subscription_plan_id" required>
                            <select name="subscription_plan_id" class="input" required>
                                <option value="">Select plan...</option>
                                @foreach ($plans as $plan)
                                    <option value="{{ $plan->id }}" {{ old('subscription_plan_id', $gym->subscription_plan_id) == $plan->id ? 'selected' : '' }}>
                                        {{ $plan->name }} ({{ money($plan->price_monthly) }}/month)
                                    </option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field label="Billing cycle" name="billing_cycle" required>
                            <select name="billing_cycle" class="input" required>
                                <option value="monthly" {{ old('billing_cycle', $gym->subscription_billing_cycle ?: 'monthly') === 'monthly' ? 'selected' : '' }}>Monthly</option>
                                <option value="yearly" {{ old('billing_cycle') === 'yearly' ? 'selected' : '' }}>Yearly</option>
                            </select>
                        </x-field>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input label="Amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" help="Leave blank to use the plan price. Use 0 for a free activation." />
                        <x-field label="Payment method" name="payment_method" required>
                            <select name="payment_method" class="input" required>
                                @foreach (['cash' => 'Cash', 'upi' => 'UPI', 'bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'manual' => 'Manual'] as $value => $label)
                                    <option value="{{ $value }}" {{ old('payment_method', 'cash') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-input label="Period start" name="period_start" type="date" value="{{ old('period_start') }}" help="Defaults to the day after the current expiry." />
                        <x-input label="Invoice ref" name="invoice_ref" value="{{ old('invoice_ref') }}" />
                        <x-input label="Note" name="notes" value="{{ old('notes') }}" />
                    </div>

                    <label class="flex items-center gap-2 text-sm text-ink-600 dark:text-ink-300">
                        <input type="checkbox" name="record_expense" value="1" @checked(old('record_expense', true)) class="size-4 rounded border-ink-300 text-gold-500 focus:ring-gold-500">
                        Record gym expense
                    </label>

                    <div class="form-actions flex flex-col gap-2 border-t border-ink-100 pt-4 dark:border-ink-800 sm:flex-row sm:items-center sm:justify-end">
                        <x-button type="submit">
                            <x-icon name="banknotes" class="size-4" />
                            Activate plan
                        </x-button>
                    </div>
                </form>
            </div>
        </x-card>
    @endif

    <x-card :padding="false" class="mt-6">
        <div class="border-b border-ink-100 p-4 dark:border-ink-800">
            <h3 class="font-bold text-ink-900 dark:text-white">Subscription Payments</h3>
        </div>
        @if ($payments->isEmpty())
            <div class="p-8">
                <x-empty-state icon="banknotes" title="No payments yet" message="Recorded subscription payments will appear here." />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-ink-100 text-xs uppercase tracking-wider text-ink-400 dark:border-ink-800">
                            <th class="px-5 py-3 font-semibold">Plan</th>
                            <th class="px-5 py-3 font-semibold">Cycle</th>
                            <th class="px-5 py-3 font-semibold">Period</th>
                            <th class="px-5 py-3 font-semibold">Method</th>
                            <th class="px-5 py-3 font-semibold">Amount</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold">Date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100 dark:divide-ink-800">
                        @foreach ($payments as $payment)
                            <tr class="transition-colors hover:bg-ink-50 dark:hover:bg-ink-800/50">
                                <td class="px-5 py-4 font-semibold text-ink-900 dark:text-white">{{ $payment->subscriptionPlan?->name ?? '—' }}</td>
                                <td class="px-5 py-4 text-ink-600 dark:text-ink-300">{{ ucfirst($payment->billing_cycle) }}</td>
                                <td class="px-5 py-4 text-ink-600 dark:text-ink-300">{{ $payment->period_start->format('d M Y') }} – {{ $payment->period_end->format('d M Y') }}</td>
                                <td class="px-5 py-4"><x-badge color="gray">{{ ucfirst($payment->payment_method) }}</x-badge></td>
                                <td class="px-5 py-4 font-bold text-ink-900 dark:text-white">{{ money($payment->amount) }}</td>
                                <td class="px-5 py-4">
                                    <x-badge :color="match($payment->status) { 'paid' => 'green', 'pending' => 'amber', 'failed' => 'red', 'refunded' => 'purple', default => 'gray' }">{{ ucfirst($payment->status) }}</x-badge>
                                </td>
                                <td class="px-5 py-4 text-ink-600 dark:text-ink-300">{{ $payment->created_at->format('d M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4">
                <x-pagination :model="$payments" />
            </div>
        @endif
    </x-card>
</x-layouts.app>
