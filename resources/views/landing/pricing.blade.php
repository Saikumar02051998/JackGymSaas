@php
    $paidPlans = $plans->reject(fn ($plan) => $plan->isTrial());
    $hasYearly = $paidPlans->contains(fn ($plan) => (float) $plan->price_yearly !== (float) $plan->price_monthly);
@endphp

<section id="pricing" class="scroll-mt-24 bg-white py-20 sm:py-24" x-data="{ cycle: 'monthly' }">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="landing-reveal flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
            <div class="max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">Pricing</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">Simple plans for every gym</h2>
                <p class="mt-4 text-base leading-relaxed text-ink-500">
                    Pick a plan when you are ready. Prices are shown in {{ config('app.currency', 'INR') }} and billed by the cycle you choose.
                </p>
            </div>

            @if ($hasYearly && $paidPlans->isNotEmpty())
                <div class="inline-flex items-center rounded-xl border border-ink-200 bg-ink-50 p-1" role="group" aria-label="Billing cycle">
                    <button type="button" @click="cycle = 'monthly'"
                            :class="cycle === 'monthly' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500'"
                            class="rounded-lg px-3 py-1.5 text-sm font-semibold transition-colors">
                        Monthly
                    </button>
                    <button type="button" @click="cycle = 'yearly'"
                            :class="cycle === 'yearly' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500'"
                            class="rounded-lg px-3 py-1.5 text-sm font-semibold transition-colors">
                        Yearly
                    </button>
                </div>
            @endif
        </div>

        @if ($paidPlans->isEmpty())
            <div class="landing-reveal mt-10 rounded-2xl border border-ink-200 bg-ink-50 p-8 text-center">
                <p class="text-base font-semibold text-ink-900">Plans are being updated.</p>
                <p class="mt-2 text-sm text-ink-500">Create your gym now and start a free trial. You can pick a plan later.</p>
                <a href="{{ route('register') }}" class="btn-primary mt-6">Create your gym</a>
            </div>
        @else
            <div class="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($paidPlans as $plan)
                    <article class="landing-reveal flex flex-col rounded-2xl border border-ink-200 bg-white p-6 transition duration-200 hover:border-gold-300 hover:shadow-lg hover:shadow-ink-900/5">
                        <h3 class="text-base font-bold text-ink-900">{{ $plan->name }}</h3>

                        <div class="mt-4 flex items-baseline gap-1.5">
                            <span class="text-3xl font-extrabold tracking-tight tabular-nums text-ink-900">
                                <span @if ($hasYearly) x-show="cycle === 'monthly'" @endif>{{ $symbol }}{{ number_format((float) $plan->price_monthly, 0) }}</span>
                                @if ($hasYearly)
                                    <span x-show="cycle === 'yearly'" x-cloak>{{ $symbol }}{{ number_format((float) $plan->price_yearly, 0) }}</span>
                                @endif
                            </span>
                            <span class="text-sm font-medium text-ink-400">
                                <span @if ($hasYearly) x-show="cycle === 'monthly'" @endif>/month</span>
                                @if ($hasYearly)
                                    <span x-show="cycle === 'yearly'" x-cloak>/year</span>
                                @endif
                            </span>
                        </div>

                        @if ($plan->description)
                            <p class="mb-6 mt-3 text-sm leading-relaxed text-ink-500">{{ $plan->description }}</p>
                        @endif

                        <a href="{{ route('register') }}" class="btn-outline mt-auto w-full">
                            Start with this plan
                        </a>
                    </article>
                @endforeach
            </div>
        @endif

        @if ($trialDays > 0)
            <p class="landing-reveal mt-6 flex items-center justify-center gap-2 text-sm text-ink-500">
                <x-icon name="check-badge" class="size-4 text-gold-600" />
                Every new gym starts with a {{ $trialDays }}-day trial.
            </p>
        @endif
    </div>
</section>
