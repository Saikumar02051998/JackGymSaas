<x-layouts.landing title="Gym management software" description="Run memberships, attendance, payments and member progress in one calm workspace. Start with a free trial.">

@php
    $brandName = brand_name();
    $brandLogo = logo_url(brand_logo());
    $paidPlans = $plans->reject(fn ($plan) => $plan->isTrial());
    $hasYearly = $paidPlans->contains(fn ($plan) => (float) $plan->price_yearly !== (float) $plan->price_monthly);
@endphp

@push('head')
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => $brandName,
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'description' => 'Gym management software for memberships, attendance, payments, staff and member progress.',
            'offers' => $paidPlans->map(fn ($plan) => [
                '@type' => 'Offer',
                'name' => $plan->name,
                'price' => number_format((float) $plan->price_monthly, 2, '.', ''),
                'priceCurrency' => config('app.currency', 'INR'),
            ])->values()->all(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
    </script>
@endpush

<header class="sticky top-0 z-40 border-b border-ink-200/80 bg-white/85 backdrop-blur-md" x-data="{ open: false }">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        <a href="#top" class="flex shrink-0 items-center gap-2.5" aria-label="{{ $brandName }} home">
            @if ($brandLogo)
                <img src="{{ $brandLogo }}" alt="{{ $brandName }}" class="size-9 rounded-xl object-cover">
            @else
                <span class="flex size-9 items-center justify-center rounded-xl bg-gradient-to-br from-gold-300 to-gold-500 text-sm font-extrabold text-ink-950">
                    {{ mb_substr($brandName, 0, 1) }}
                </span>
            @endif
            <span class="flex flex-col leading-tight">
                <span class="text-sm font-bold text-ink-900">{{ $brandName }}</span>
                <span class="text-[10px] font-semibold uppercase tracking-[0.16em] text-gold-600">Gym management</span>
            </span>
        </a>

        <nav class="hidden items-center gap-7 text-sm font-medium text-ink-600 lg:flex" aria-label="Main">
            <a href="#features" class="transition-colors hover:text-ink-900">Features</a>
            <a href="#product" class="transition-colors hover:text-ink-900">Product</a>
            <a href="#pricing" class="transition-colors hover:text-ink-900">Pricing</a>
            <a href="#faq" class="transition-colors hover:text-ink-900">FAQ</a>
        </nav>

        <div class="hidden items-center gap-2 lg:flex">
            <a href="{{ route('login') }}" class="btn-ghost">Sign in</a>
            <a href="{{ route('register') }}" class="btn-primary">
                Create your gym
                <x-icon name="arrow-left" class="size-4 rotate-180" />
            </a>
        </div>

        <button type="button"
                class="inline-flex size-10 items-center justify-center rounded-xl border border-ink-200 text-ink-700 transition-colors hover:bg-ink-100 lg:hidden"
                @click="open = !open"
                :aria-expanded="open.toString()"
                aria-controls="landing-menu"
                aria-label="Toggle menu">
            <x-icon name="menu" class="size-5" x-show="!open" />
            <x-icon name="x" class="size-5" x-show="open" x-cloak />
        </button>
    </div>

    <div id="landing-menu" x-show="open" x-cloak x-transition.opacity.duration.200ms class="border-t border-ink-200 bg-white lg:hidden">
        <nav class="mx-auto flex max-w-7xl flex-col gap-1 px-4 py-4 sm:px-6" aria-label="Mobile">
            <a href="#features" @click="open = false" class="rounded-xl px-3 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-100">Features</a>
            <a href="#product" @click="open = false" class="rounded-xl px-3 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-100">Product</a>
            <a href="#pricing" @click="open = false" class="rounded-xl px-3 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-100">Pricing</a>
            <a href="#faq" @click="open = false" class="rounded-xl px-3 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-100">FAQ</a>
            <div class="mt-2 grid gap-2 border-t border-ink-200 pt-4">
                <a href="{{ route('login') }}" class="btn-outline w-full">Sign in</a>
                <a href="{{ route('register') }}" class="btn-primary w-full">Create your gym</a>
            </div>
        </nav>
    </div>
</header>

<main id="main">
    <section id="top" class="relative isolate overflow-hidden bg-ink-950">
        <div class="landing-grid absolute inset-0 opacity-70" aria-hidden="true"></div>
        <div class="landing-glow absolute -left-24 top-0 size-[26rem] rounded-full" aria-hidden="true"></div>
        <div class="landing-glow absolute -right-20 bottom-0 size-[30rem] rounded-full opacity-70" aria-hidden="true"></div>

        <div class="relative mx-auto grid max-w-7xl gap-14 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[1.05fr_0.95fr] lg:items-center lg:gap-16 lg:px-8 lg:py-28">
            <div class="landing-reveal">
                <p class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.16em] text-gold-300">
                    <span class="size-1.5 rounded-full bg-gold-400"></span>
                    One workspace for the whole gym
                </p>

                <h1 class="mt-6 text-4xl font-extrabold leading-[1.08] tracking-tight text-white sm:text-5xl lg:text-[3.25rem]">
                    Run your gym.<br>
                    <span class="text-gold-400">Not the spreadsheets.</span>
                </h1>

                <p class="mt-6 max-w-xl text-base leading-relaxed text-ink-300 sm:text-lg">
                    Memberships, attendance, payments and member progress in one calm place.
                    Less admin work. More time on the floor.
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                    <a href="{{ route('register') }}" class="btn-primary btn-lg w-full sm:w-auto">
                        Create your gym
                        <x-icon name="arrow-left" class="size-4 rotate-180" />
                    </a>
                    <a href="{{ route('login') }}"
                       class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/20 px-6 py-3 text-base font-semibold text-white transition-colors hover:bg-white/10 sm:w-auto">
                        Sign in
                    </a>
                </div>

                @if ($trialDays > 0)
                    <p class="mt-4 text-sm text-ink-400">
                        Start with a {{ $trialDays }}-day free trial. No card needed to sign up.
                    </p>
                @endif

                <ul class="mt-8 grid gap-3 text-sm text-ink-300 sm:grid-cols-2">
                    @foreach (['Member records in one place', 'Front-desk check-in that is quick', 'Payments and invoices that match', 'Your own gym branding'] as $point)
                        <li class="flex items-start gap-2.5">
                            <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-gold-400/15 text-gold-400">
                                <x-icon name="check" class="size-3" />
                            </span>
                            {{ $point }}
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="landing-reveal relative" data-delay="1" aria-hidden="true">
                <div class="absolute -inset-6 rounded-[2.5rem] bg-gold-400/10 blur-2xl"></div>

                <div class="relative rounded-2xl border border-white/10 bg-white p-4 shadow-2xl shadow-black/50 sm:p-5">
                    <div class="flex items-center justify-between gap-3 border-b border-ink-100 pb-3">
                        <div class="flex items-center gap-1.5">
                            <span class="size-2 rounded-full bg-ink-200"></span>
                            <span class="size-2 rounded-full bg-ink-200"></span>
                            <span class="size-2 rounded-full bg-ink-200"></span>
                        </div>
                        <p class="text-xs font-semibold text-ink-500">Dashboard preview</p>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                            Live
                        </span>
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-2">
                        @foreach ([['Today', 'w-8'], ['This week', 'w-6'], ['Renewals', 'w-10']] as [$label, $bar])
                            <div class="rounded-xl border border-ink-100 bg-ink-50/60 p-3">
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-400">{{ $label }}</p>
                                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-ink-200">
                                    <div class="h-full {{ $bar }} rounded-full bg-gold-400"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-3 rounded-xl border border-ink-100 p-3">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-ink-400">Check-ins</p>
                            <p class="text-[10px] text-ink-400">Today</p>
                        </div>
                        <ul class="mt-2 divide-y divide-ink-100 text-xs">
                            @foreach ([['AS', 'Aarav S.', '06:12', 'In gym'], ['MK', 'Meera K.', '06:40', 'In gym'], ['RS', 'Rohit S.', '07:05', 'Out']] as [$initials, $name, $time, $state])
                                <li class="flex items-center gap-2.5 py-2">
                                    <span class="flex size-7 items-center justify-center rounded-full bg-ink-900 text-[10px] font-bold text-white">{{ $initials }}</span>
                                    <span class="flex-1 font-medium text-ink-800">{{ $name }}</span>
                                    <span class="tabular-nums text-ink-400">{{ $time }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $state === 'In gym' ? 'bg-emerald-50 text-emerald-700' : 'bg-ink-100 text-ink-500' }}">{{ $state }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="mt-3 flex items-end gap-1.5 rounded-xl border border-ink-100 p-3">
                        @foreach ([40, 62, 48, 75, 58, 88, 70, 54] as $height)
                            <div class="w-full rounded-t bg-gold-300/80" style="height: {{ $height }}px"></div>
                        @endforeach
                    </div>
                </div>

                <p class="relative mt-4 text-center text-xs text-ink-500">A look at the owner dashboard.</p>
            </div>
        </div>
    </section>

    <section class="border-b border-ink-200 bg-white">
        <div class="mx-auto grid max-w-7xl grid-cols-2 gap-6 px-4 py-8 sm:px-6 lg:grid-cols-4 lg:px-8">
            @foreach ([['users', 'Members'], ['clock', 'Attendance'], ['banknotes', 'Payments'], ['chart', 'Reports']] as [$icon, $label])
                <div class="flex items-center gap-3 text-sm font-semibold text-ink-600">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-ink-50 text-ink-700 ring-1 ring-ink-200/70">
                        <x-icon :name="$icon" class="size-4" />
                    </span>
                    {{ $label }}
                </div>
            @endforeach
        </div>
    </section>

    <section id="features" class="scroll-mt-24 bg-white py-20 sm:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="landing-reveal max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">Features</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">Everything the gym needs, in one place</h2>
                <p class="mt-4 text-base leading-relaxed text-ink-500">
                    Each part of the day has a clear screen: the front desk, the office, the coach and the member.
                </p>
            </div>

            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['users', 'Memberships & renewals', 'Sell plans, renew in one click, and see who expires this week.'],
                    ['clock', 'Attendance & check-in', 'Quick check-in for the front desk, with staff attendance too.'],
                    ['banknotes', 'Payments & invoices', 'Record payments, send invoices, and keep refunds tidy.'],
                    ['user', 'Member portal', 'Members open their own workouts, diet, weight and payments.'],
                    ['briefcase', 'Staff, roles & payroll', 'Give each role the right access. Pay salaries from the same place.'],
                    ['chart', 'Reports & insights', 'Clients, attendance, finance, staff and leads, ready to export.'],
                ] as [$icon, $title, $text])
                    <article class="landing-reveal group rounded-2xl border border-ink-200 bg-white p-6 transition duration-200 hover:border-gold-300 hover:shadow-lg hover:shadow-ink-900/5">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-gold-50 text-gold-700 ring-1 ring-gold-200/70 transition-colors group-hover:bg-gold-100">
                            <x-icon :name="$icon" class="size-5" />
                        </span>
                        <h3 class="mt-5 text-base font-bold text-ink-900">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-ink-500">{{ $text }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="product" class="scroll-mt-24 border-y border-ink-200 bg-ink-50 py-20 sm:py-24">
        <div class="mx-auto max-w-7xl space-y-20 px-4 sm:px-6 lg:px-8">
            <div class="landing-reveal grid gap-10 lg:grid-cols-2 lg:items-center lg:gap-16">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">Front desk</p>
                    <h2 class="mt-3 text-2xl font-extrabold tracking-tight text-ink-900 sm:text-3xl">A check-in that keeps up with the queue</h2>
                    <p class="mt-4 text-base leading-relaxed text-ink-500">
                        Search the member, mark the visit, and the record is saved. Late check-outs close on their own.
                        Staff attendance sits next to member attendance, so the month is easy to close.
                    </p>
                    <ul class="mt-6 space-y-2.5 text-sm text-ink-600">
                        @foreach (['Search by name or phone', 'Member and staff views', 'Daily and monthly records'] as $item)
                            <li class="flex items-center gap-2.5">
                                <span class="flex size-5 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                                    <x-icon name="check" class="size-3" />
                                </span>
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="landing-reveal rounded-2xl border border-ink-200 bg-white p-5 shadow-sm" data-delay="1" aria-hidden="true">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-bold text-ink-900">Attendance</p>
                        <span class="badge-green">3 in gym</span>
                    </div>
                    <div class="mt-4 flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-400">
                        <x-icon name="search" class="size-4" />
                        Search a member
                    </div>
                    <ul class="mt-3 divide-y divide-ink-100">
                        @foreach ([['AS', 'Aarav Sharma', '06:12', 'In gym'], ['MK', 'Meera Kapoor', '06:40', 'In gym'], ['RS', 'Rohit Singh', '07:05', 'Checked out']] as [$initials, $name, $time, $state])
                            <li class="flex items-center gap-3 py-3">
                                <span class="flex size-8 items-center justify-center rounded-full bg-ink-100 text-[11px] font-bold text-ink-700">{{ $initials }}</span>
                                <div class="flex-1">
                                    <p class="text-sm font-semibold text-ink-800">{{ $name }}</p>
                                    <p class="text-xs text-ink-400">{{ $time }} · {{ $state }}</p>
                                </div>
                                <span class="text-xs font-semibold {{ $state === 'In gym' ? 'text-emerald-600' : 'text-ink-400' }}">{{ $state === 'In gym' ? 'Active' : 'Done' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="landing-reveal grid gap-10 lg:grid-cols-2 lg:items-center lg:gap-16">
                <div class="lg:order-2">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">Office</p>
                    <h2 class="mt-3 text-2xl font-extrabold tracking-tight text-ink-900 sm:text-3xl">Every payment has a record</h2>
                    <p class="mt-4 text-base leading-relaxed text-ink-500">
                        Take a payment at the desk or let the member pay online. The invoice is made for you,
                        with your gym name, tax and number series.
                    </p>
                    <ul class="mt-6 space-y-2.5 text-sm text-ink-600">
                        @foreach (['Invoices with your own prefix', 'Paid, pending and refunded states', 'Monthly finance reports'] as $item)
                            <li class="flex items-center gap-2.5">
                                <span class="flex size-5 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                                    <x-icon name="check" class="size-3" />
                                </span>
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="landing-reveal rounded-2xl border border-ink-200 bg-white p-5 shadow-sm lg:order-1" data-delay="1" aria-hidden="true">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-bold text-ink-900">Latest invoices</p>
                        <span class="text-xs text-ink-400">This month</span>
                    </div>
                    <ul class="mt-3 divide-y divide-ink-100">
                        @foreach ([['INV-G1-000021', '12 Months plan', '11,999.00', 'Paid'], ['INV-G1-000020', '3 Months plan', '3,999.00', 'Paid'], ['INV-G1-000019', '1 Month plan', '1,499.00', 'Pending']] as [$number, $planName, $amount, $status])
                            <li class="flex items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-ink-800">{{ $planName }}</p>
                                    <p class="text-xs text-ink-400">{{ $number }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-bold tabular-nums text-ink-900">{{ $symbol }}{{ $amount }}</p>
                                    <p class="text-[11px] font-semibold {{ $status === 'Paid' ? 'text-emerald-600' : 'text-amber-600' }}">{{ $status }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-2 flex items-center justify-between rounded-xl bg-ink-50 px-3 py-2.5">
                        <span class="text-xs font-semibold text-ink-500">Collected</span>
                        <span class="text-sm font-extrabold tabular-nums text-ink-900">{{ $symbol }}15,998.00</span>
                    </div>
                </div>
            </div>

            <div class="landing-reveal grid gap-10 lg:grid-cols-2 lg:items-center lg:gap-16">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">Members</p>
                    <h2 class="mt-3 text-2xl font-extrabold tracking-tight text-ink-900 sm:text-3xl">Members see their own progress</h2>
                    <p class="mt-4 text-base leading-relaxed text-ink-500">
                        Each member gets a login for their plan, workouts, diet and weight history.
                        Fewer questions at the desk. More reasons to stay.
                    </p>
                    <ul class="mt-6 space-y-2.5 text-sm text-ink-600">
                        @foreach (['Membership days left', 'Workout and diet plans', 'Weight history and check-ins'] as $item)
                            <li class="flex items-center gap-2.5">
                                <span class="flex size-5 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                                    <x-icon name="check" class="size-3" />
                                </span>
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="landing-reveal rounded-2xl border border-ink-200 bg-white p-5 shadow-sm" data-delay="1" aria-hidden="true">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-full bg-ink-900 text-sm font-bold text-white">AS</span>
                        <div>
                            <p class="text-sm font-bold text-ink-900">Aarav Sharma</p>
                            <p class="text-xs text-ink-400">12 Months plan</p>
                        </div>
                        <span class="ml-auto badge-green">Active</span>
                    </div>
                    <div class="mt-4 rounded-xl bg-ink-50 p-3">
                        <div class="flex items-center justify-between text-xs font-semibold text-ink-500">
                            <span>Membership</span>
                            <span class="text-ink-800">248 days left</span>
                        </div>
                        <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-ink-200">
                            <div class="h-full w-2/3 rounded-full bg-gold-400"></div>
                        </div>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        @foreach ([['dumbbell', 'Workout', 'Push day'], ['apple', 'Diet', 'High protein']] as [$icon, $label, $value])
                            <div class="rounded-xl border border-ink-100 p-3">
                                <span class="flex size-7 items-center justify-center rounded-lg bg-gold-50 text-gold-700">
                                    <x-icon :name="$icon" class="size-4" />
                                </span>
                                <p class="mt-2 text-[11px] font-semibold uppercase tracking-wider text-ink-400">{{ $label }}</p>
                                <p class="text-xs font-semibold text-ink-800">{{ $value }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="bg-white py-20 sm:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="landing-reveal max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">Roles</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">The right view for each person</h2>
                <p class="mt-4 text-base leading-relaxed text-ink-500">
                    Access follows the role. Nothing more, nothing less.
                </p>
            </div>

            <div class="mt-12 grid gap-4 md:grid-cols-3">
                @foreach ([
                    ['Owner', 'building', 'Full view of members, money, staff and reports. Manage plans, roles and settings.'],
                    ['Coach', 'dumbbell', 'Plans workouts and diets, records progress, and sees the members in their care.'],
                    ['Member', 'user', 'Checks the plan, books a session, pays online and follows progress.'],
                ] as [$role, $icon, $text])
                    <article class="landing-reveal rounded-2xl border border-ink-200 bg-ink-50/60 p-6">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-white text-ink-800 ring-1 ring-ink-200">
                                <x-icon :name="$icon" class="size-5" />
                            </span>
                            <h3 class="text-base font-bold text-ink-900">{{ $role }}</h3>
                        </div>
                        <p class="mt-4 text-sm leading-relaxed text-ink-500">{{ $text }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    @include('landing.pricing')

    <section class="border-y border-ink-200 bg-ink-50 py-20 sm:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="landing-reveal max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">Getting started</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">Three steps to your own workspace</h2>
            </div>

            <ol class="mt-12 grid gap-4 md:grid-cols-3">
                @foreach ([
                    ['1', 'Create your gym', 'Enter the gym name, your name and your email. It takes about a minute.'],
                    ['2', 'Verify your email', 'Enter the six-digit code we send you. Then the workspace opens.'],
                    ['3', 'Add your team', 'Invite staff, set plans and start adding members from the front desk.'],
                ] as [$step, $title, $text])
                    <li class="landing-reveal rounded-2xl border border-ink-200 bg-white p-6">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-ink-900 text-sm font-bold text-white">{{ $step }}</span>
                        <h3 class="mt-5 text-base font-bold text-ink-900">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-ink-500">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    @include('landing.faq', ['trialDays' => $trialDays])

    <section class="relative isolate overflow-hidden bg-ink-950">
        <div class="landing-grid absolute inset-0 opacity-60" aria-hidden="true"></div>
        <div class="landing-glow absolute left-1/2 top-1/2 size-[30rem] -translate-x-1/2 -translate-y-1/2 rounded-full" aria-hidden="true"></div>

        <div class="relative mx-auto max-w-4xl px-4 py-20 text-center sm:px-6 sm:py-24 lg:px-8">
            <h2 class="text-3xl font-extrabold tracking-tight text-white sm:text-4xl">Open your gym workspace today</h2>
            <p class="mx-auto mt-4 max-w-xl text-base leading-relaxed text-ink-300">
                Keep every member, payment and visit in one place.
                @if ($trialDays > 0)
                    The first {{ $trialDays }} days are free.
                @endif
            </p>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <a href="{{ route('register') }}" class="btn-primary btn-lg">
                    Create your gym
                    <x-icon name="arrow-left" class="size-4 rotate-180" />
                </a>
                <a href="{{ route('login') }}"
                   class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/20 px-6 py-3 text-base font-semibold text-white transition-colors hover:bg-white/10">
                    Sign in
                </a>
            </div>
        </div>
    </section>
</main>

<footer class="bg-ink-950 pb-10 pt-4 text-ink-400">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid gap-10 border-t border-white/10 pt-10 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2">
                <div class="flex items-center gap-2.5">
                    @if ($brandLogo)
                        <span class="flex size-9 items-center justify-center rounded-xl bg-white">
                            <img src="{{ $brandLogo }}" alt="{{ $brandName }}" class="size-7 rounded-md object-contain">
                        </span>
                    @else
                        <span class="flex size-9 items-center justify-center rounded-xl bg-gradient-to-br from-gold-300 to-gold-500 text-sm font-extrabold text-ink-950">
                            {{ mb_substr($brandName, 0, 1) }}
                        </span>
                    @endif
                    <span class="text-sm font-bold text-white">{{ $brandName }}</span>
                </div>
                <p class="mt-4 max-w-sm text-sm leading-relaxed">
                    Gym management software for memberships, attendance, payments, staff and member progress.
                </p>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-ink-500">Product</p>
                <ul class="mt-4 space-y-2.5 text-sm">
                    <li><a href="#features" class="transition-colors hover:text-white">Features</a></li>
                    <li><a href="#product" class="transition-colors hover:text-white">Product</a></li>
                    <li><a href="#pricing" class="transition-colors hover:text-white">Pricing</a></li>
                    <li><a href="#faq" class="transition-colors hover:text-white">FAQ</a></li>
                </ul>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-ink-500">Account</p>
                <ul class="mt-4 space-y-2.5 text-sm">
                    <li><a href="{{ route('register') }}" class="transition-colors hover:text-white">Create your gym</a></li>
                    <li><a href="{{ route('login') }}" class="transition-colors hover:text-white">Sign in</a></li>
                    <li><a href="{{ route('password.request') }}" class="transition-colors hover:text-white">Reset password</a></li>
                </ul>
            </div>
        </div>

        <div class="mt-10 flex flex-col gap-2 border-t border-white/10 pt-6 text-xs sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ date('Y') }} {{ $brandName }}. All rights reserved.</p>
            <p>Made for gyms.</p>
        </div>
    </div>
</footer>

@push('scripts')
    <script>
        // Show items as they enter the viewport. Without JavaScript, everything stays visible.
        (() => {
            const items = document.querySelectorAll('.landing-reveal');
            if (!items.length) return;

            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (reduce || !('IntersectionObserver' in window)) return;

            document.documentElement.classList.add('landing-anim');

            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                });
            }, { rootMargin: '0px 0px -8% 0px', threshold: 0.1 });

            items.forEach((item) => {
                const box = item.getBoundingClientRect();
                const onScreen = box.top < window.innerHeight * 0.95 && box.bottom > 0;

                // Items already on screen show at once, without a fade.
                if (onScreen) item.classList.add('is-visible');
                else observer.observe(item);
            });
        })();
    </script>
@endpush
</x-layouts.landing>
