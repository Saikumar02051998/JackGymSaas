<x-layouts.guest title="Create Your Gym">
    @php
        $brandLogo = logo_url(brand_logo());
        $brandName = brand_name();
    @endphp
    <div class="flex min-h-screen">
        <div class="relative hidden w-1/2 overflow-hidden bg-ink-950 lg:block">
            <div class="absolute inset-0 bg-gradient-to-br from-ink-900 via-ink-950 to-ink-950"></div>
            <div class="absolute -left-20 top-1/4 size-72 rounded-full bg-gold-400/20 blur-3xl"></div>
            <div class="absolute -right-10 bottom-1/4 size-96 rounded-full bg-gold-500/10 blur-3xl"></div>
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(222,188,64,0.08)_1px,transparent_1px)] [background-size:24px_24px]"></div>

            <div class="relative flex h-full flex-col justify-between p-12">
                <a href="{{ route('home') }}" class="flex items-center gap-3">
                    @if ($brandLogo)
                        <img src="{{ $brandLogo }}" alt="{{ $brandName }}" class="size-11 rounded-xl object-cover shadow-lg shadow-gold-400/30">
                    @else
                        <div class="flex size-11 items-center justify-center rounded-xl bg-gradient-to-br from-gold-300 to-gold-500 text-lg font-extrabold text-ink-950 shadow-lg shadow-gold-400/30">
                            {{ substr($brandName, 0, 1) }}
                        </div>
                    @endif
                    <div>
                        <p class="text-lg font-bold text-white">{{ $brandName }}</p>
                        <p class="text-[10px] font-medium uppercase tracking-widest text-gold-400">Gym Management</p>
                    </div>
                </a>

                <div class="max-w-md">
                    <h1 class="text-4xl font-extrabold leading-tight tracking-tight text-white">
                        Launch your<br>
                        <span class="bg-gradient-to-r from-gold-300 to-gold-500 bg-clip-text text-transparent">own gym.</span>
                    </h1>
                    <p class="mt-4 text-sm leading-relaxed text-ink-300">
                        Set up your gym in minutes — memberships, attendance, payments,
                        coaching and financials in one premium dashboard.
                    </p>
                    <div class="mt-8 space-y-3">
                        @foreach (['Free gym setup & provisioning', 'Membership & renewal management', 'Attendance with secure check-in', 'Razorpay-powered payments'] as $feature)
                            <div class="flex items-center gap-3 text-sm text-ink-200">
                                <span class="flex size-5 items-center justify-center rounded-full bg-gold-400/20 text-gold-400">
                                    <x-icon name="check" class="size-3" />
                                </span>
                                {{ $feature }}
                            </div>
                        @endforeach
                    </div>
                </div>

                <p class="text-xs text-ink-500">&copy; {{ date('Y') }} {{ $brandName }}. All rights reserved.</p>
            </div>
        </div>

        <div class="flex w-full items-center justify-center px-4 py-12 lg:w-1/2">
            <div class="w-full max-w-md">
                <div class="mb-8 lg:hidden">
                    <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                        @if ($brandLogo)
                            <img src="{{ $brandLogo }}" alt="{{ $brandName }}" class="size-10 rounded-xl object-cover">
                        @else
                            <div class="flex size-10 items-center justify-center rounded-xl bg-gradient-to-br from-gold-300 to-gold-500 font-extrabold text-ink-950">
                                {{ substr($brandName, 0, 1) }}
                            </div>
                        @endif
                        <div>
                            <p class="font-bold text-ink-900 dark:text-white">{{ $brandName }}</p>
                            <p class="text-[10px] font-medium uppercase tracking-widest text-gold-600">Gym Management</p>
                        </div>
                    </a>
                </div>

                <div class="animate-slide-up">
                    <h2 class="text-2xl font-bold tracking-tight text-ink-900 dark:text-white">Create your gym account</h2>
                    <p class="mt-1 text-sm text-ink-500 dark:text-ink-400">Set up your gym management workspace in under a minute</p>
                </div>

                @if (session('status'))
                    <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-400">
                        {{ session('status') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('register') }}" class="card mt-8 animate-slide-up" data-ajax-form>
                    @csrf
                    <div class="card-body space-y-5">
                        <div>
                            <label for="gym_name" class="label">Gym name</label>
                            <div class="relative">
                                <x-icon name="building" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                                <input type="text" id="gym_name" name="gym_name" value="{{ old('gym_name') }}"
                                       class="input !pl-10" placeholder="e.g. Fitness Hub Gym" autofocus required>
                            </div>
                            @error('gym_name')
                                <p class="mt-1.5 text-xs font-medium text-red-500">{{ $message }}</p>
                            @enderror
                            <p data-form-error="gym_name" hidden class="mt-1.5 text-xs font-medium text-red-500"></p>
                        </div>

                        <div>
                            <label for="name" class="label">Your name</label>
                            <div class="relative">
                                <x-icon name="user" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                                <input type="text" id="name" name="name" value="{{ old('name') }}"
                                       class="input !pl-10" placeholder="Owner's full name" required>
                            </div>
                            @error('name')
                                <p class="mt-1.5 text-xs font-medium text-red-500">{{ $message }}</p>
                            @enderror
                            <p data-form-error="name" hidden class="mt-1.5 text-xs font-medium text-red-500"></p>
                        </div>

                        <div>
                            <label for="email" class="label">Email</label>
                            <div class="relative">
                                <x-icon name="mail" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                                <input type="email" id="email" name="email" value="{{ old('email') }}"
                                       class="input !pl-10" placeholder="you@example.com" autocomplete="username" required>
                            </div>
                            @error('email')
                                <p class="mt-1.5 text-xs font-medium text-red-500">{{ $message }}</p>
                            @enderror
                            <p data-form-error="email" hidden class="mt-1.5 text-xs font-medium text-red-500"></p>
                        </div>

                        <div>
                            <label for="phone" class="label">Phone <span class="font-normal text-ink-400">(optional)</span></label>
                            <div class="relative">
                                <x-icon name="phone" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                                <input type="tel" id="phone" name="phone" value="{{ old('phone') }}"
                                       class="input !pl-10" placeholder="+91 90000 00000">
                            </div>
                            @error('phone')
                                <p class="mt-1.5 text-xs font-medium text-red-500">{{ $message }}</p>
                            @enderror
                            <p data-form-error="phone" hidden class="mt-1.5 text-xs font-medium text-red-500"></p>
                        </div>

                        <div>
                            <label for="password" class="label">Password</label>
                            <div class="relative">
                                <x-icon name="lock" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                                <input type="password" id="password" name="password"
                                       class="input !pl-10 !pr-11" placeholder="••••••••" autocomplete="new-password" required>
                                <button type="button" x-data="{ show: false }"
                                        @click="const input = $el.closest('.relative').querySelector('input'); input.type = show ? 'password' : 'text'; show = !show"
                                        class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-ink-500 transition-colors hover:text-ink-700 dark:text-ink-200 dark:hover:text-ink-50"
                                        aria-label="Toggle password visibility">
                                    <x-icon name="eye" class="size-4" x-show="!show" />
                                    <x-icon name="eye-slash" class="size-4" x-show="show" x-cloak />
                                </button>
                            </div>
                            @error('password')
                                <p class="mt-1.5 text-xs font-medium text-red-500">{{ $message }}</p>
                            @enderror
                            <p data-form-error="password" hidden class="mt-1.5 text-xs font-medium text-red-500"></p>
                        </div>

                        <div>
                            <label for="password_confirmation" class="label">Confirm password</label>
                            <div class="relative">
                                <x-icon name="lock" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                                <input type="password" id="password_confirmation" name="password_confirmation"
                                       class="input !pl-10 !pr-11" placeholder="••••••••" autocomplete="new-password" required>
                                <button type="button" x-data="{ show: false }"
                                        @click="const input = $el.closest('.relative').querySelector('input'); input.type = show ? 'password' : 'text'; show = !show"
                                        class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-ink-500 transition-colors hover:text-ink-700 dark:text-ink-200 dark:hover:text-ink-50"
                                        aria-label="Toggle password visibility">
                                    <x-icon name="eye" class="size-4" x-show="!show" />
                                    <x-icon name="eye-slash" class="size-4" x-show="show" x-cloak />
                                </button>
                            </div>
                            <p data-form-error="password_confirmation" hidden class="mt-1.5 text-xs font-medium text-red-500"></p>
                        </div>

                        <x-button type="submit" class="w-full py-3">
                            Create gym account
                            <x-icon name="arrow-left" class="size-4 rotate-180" />
                        </x-button>
                    </div>
                </form>

                <div class="mt-6 text-center">
                    <p class="text-xs text-ink-400">
                        Already have an account?
                        <a href="{{ route('login') }}" class="font-semibold text-gold-600 hover:text-gold-500">Sign in</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</x-layouts.guest>
