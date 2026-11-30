@php use App\Support\Locale\DateText; $attendance = $home['attendance']; $schedule = $home['schedule']; @endphp
{{-- Beranda Employee (acuan docs/design/employee-mobile.png). Data milik sendiri dari EmployeeHome. --}}
<x-layouts.employee :title="__('common.nav.employee.home')" :overlap="$attendance !== null">
    <x-slot:hero>
        <div class="mt-6 flex items-center gap-4">
            <span class="grid size-16 shrink-0 place-items-center rounded-full bg-light font-display text-xl font-bold text-royal ring-2 ring-white/20" aria-hidden="true">{{ $home['initials'] }}</span>
            <div class="min-w-0">
                <h1 class="font-display text-2xl font-extrabold break-words">{{ __('common.home.greeting', ['name' => $home['name']]) }}</h1>
                @if ($home['affiliation'])<p class="text-sm text-on-navy break-words">{{ $home['affiliation'] }}</p>@endif
            </div>
        </div>
    </x-slot:hero>

    @if ($home['employee'] === null)
        <x-ui.card class="mb-5"><x-ui.empty-state icon="user" :title="__('common.home.unlinked_title')" :description="__('common.home.unlinked_body')" /></x-ui.card>
    @endif

    @if ($attendance)
        @php $today = $attendance['shift_today']; $action = $attendance['action']; @endphp
        <section aria-labelledby="home-attendance" class="relative mb-6 rounded-3xl bg-white p-5 shadow-raised">
            <div class="flex items-center gap-4">
                <x-ui.attendance-ring :value="$attendance['rate']" :label="__('common.home.month_title')" tone="light" class="size-24 shrink-0" />
                <div class="min-w-0">
                    <h2 id="home-attendance" class="text-sm text-muted">{{ __('common.home.month_title') }}</h2>
                    <p class="font-display text-2xl font-extrabold tabular-nums">{{ __('common.home.work_days', ['count' => $attendance['present']]) }}</p>
                    <p class="text-xs text-muted">{{ $attendance['rate'] === null ? __('common.home.no_rate') : __('common.home.ratio', ['present' => $attendance['attended'], 'scheduled' => $attendance['scheduled']]) }}</p>
                    <p class="text-xs text-muted tabular-nums">
                        @if ($today?->kind === 'shift'){{ __('common.home.today_shift', ['time' => DateText::clock($today->localStart()).'–'.DateText::clock($today->localEnd())]) }}
                        @elseif ($today?->kind === 'off'){{ __('common.home.today_off') }}
                        @else{{ __('common.home.no_schedule_today') }}@endif
                    </p>
                </div>
            </div>
            <div class="mt-3 flex justify-end">
                <x-ui.button :href="route('att.mine')" :variant="$action ? 'accent' : 'secondary'" :arrow="true" :data-clock-action="$action ?? 'none'">{{ __($action === 'in' ? 'att::att.ui.clock_in' : ($action === 'out' ? 'att::att.ui.clock_out' : 'att::att.ui.mine_title')) }}</x-ui.button>
            </div>
        </section>
    @endif

    <section aria-labelledby="home-menu">
        <h2 id="home-menu" class="mb-3 font-display text-lg font-bold">{{ __('common.home.menu_title') }}</h2>
        <x-nav.quick-access />
    </section>

    @if ($home['notices'] !== [])
        <section class="mt-6" aria-labelledby="home-notices">
            <div class="mb-2 flex items-center justify-between gap-2">
                <h2 id="home-notices" class="font-display text-lg font-bold">{{ __('ess::ess.ui.notices') }}</h2>
                <a href="{{ route('inbox.index') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-royal">{{ __('common.home.see_all') }}</a>
            </div>
            <ul class="space-y-2">
                @foreach ($home['notices'] as $notice)
                    <li class="flex gap-3 rounded-card bg-white p-4 text-sm shadow-soft"><x-ui.icon :name="$notice['icon']" class="size-5 shrink-0 text-royal" /><span class="min-w-0"><span class="block font-semibold break-words">{{ $notice['title'] }}</span><span class="text-muted break-words">{{ $notice['body'] }}</span></span></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($schedule)
        @php $next = $schedule['next']; @endphp
        <section class="mt-6" aria-labelledby="home-schedule">
            <div class="mb-2 flex items-center justify-between gap-2">
                <h2 id="home-schedule" class="font-display text-lg font-bold">{{ __('common.home.schedule_title') }}</h2>
                <a href="{{ route('shf.mine') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-royal">{{ __('common.home.see_all') }}</a>
            </div>
            <div class="on-dark flex items-center gap-4 rounded-3xl bg-hero p-5 text-white shadow-soft">
                @if ($next)
                    @php $block = DateText::dateBlock($next->work_date); @endphp
                    <div data-date-block class="grid w-16 shrink-0 place-items-center rounded-2xl bg-white/10 py-2 ring-1 ring-white/20">
                        <span class="text-xs font-bold uppercase text-on-navy">{{ $block['month'] }}</span>
                        <span class="font-display text-2xl font-extrabold tabular-nums">{{ $block['day'] }}</span>
                    </div>
                    <div class="min-w-0">
                        <span class="inline-block rounded-md bg-accent px-2.5 py-0.5 text-xs font-bold text-navy break-words">{{ $next->templateVersion?->template?->name ?? $next->shift_code }}</span>
                        <p class="mt-1 font-display text-xl font-extrabold tabular-nums">{{ DateText::clock($next->localStart()) }}–{{ DateText::clock($next->localEnd()) }}</p>
                        <p class="text-sm text-on-navy break-words">{{ $next->site?->name }}</p>
                    </div>
                @else
                    <x-ui.icon name="calendar-days" class="size-8 shrink-0" />
                    <p class="text-sm">{{ __('common.home.no_next_shift') }}</p>
                @endif
            </div>
        </section>
    @endif
</x-layouts.employee>
