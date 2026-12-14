@php
    $faqs = [
        ['How long is the free trial?', $trialDays > 0
            ? 'A new gym gets '.$trialDays.' days of access. You can pick a paid plan before the trial ends.'
            : 'You can pick a plan that fits your gym. Contact us if you need help to choose.'],
        ['Do I need a card to sign up?', 'No. You create the gym, verify your email and start with the trial. Payment is only needed when you choose a paid plan.'],
        ['Can my staff have their own logins?', 'Yes. Each staff member gets a login with a role. You choose what each role can see and change.'],
        ['Is each gym separate?', 'Yes. Each gym has its own private workspace. Members, payments and staff stay inside that gym.'],
        ['Can members see their own progress?', 'Yes. Members get a portal for their plan, workouts, diet, weight history, payments and support.'],
        ['How do payments work?', 'You can record a payment at the desk, or let the member pay online through the payment gateway set up for your gym.'],
    ];
@endphp

<section id="faq" class="scroll-mt-24 bg-white py-20 sm:py-24">
    <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
        <div class="landing-reveal">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-gold-600">FAQ</p>
            <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">Questions, answered</h2>
        </div>

        <div class="mt-10 divide-y divide-ink-200 border-y border-ink-200">
            @foreach ($faqs as [$question, $answer])
                <details class="landing-reveal group">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-5 text-left text-base font-semibold text-ink-900 [&::-webkit-details-marker]:hidden">
                        {{ $question }}
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full border border-ink-200 text-ink-500 transition-transform duration-200 group-open:rotate-180">
                            <x-icon name="chevron-right" class="size-4 rotate-90" />
                        </span>
                    </summary>
                    <p class="pb-5 pr-12 text-sm leading-relaxed text-ink-500">{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
