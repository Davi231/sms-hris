@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('trn::trn.ui.title')" :description="__('trn::trn.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('trn::trn.ui.title'), 'href' => route('trn.index')]]">
    <x-nav.administration />
    @include('trn::feedback')
    @include('trn::tabs')
    @if ($canCatalog)<div class="mb-3 flex justify-end"><x-ui.button :href="route('trn.courses')" variant="secondary" icon="cog-6-tooth">{{ __('trn::trn.ui.courses') }}</x-ui.button></div>@endif
    <div class="space-y-3">
        @forelse ($sessions as $s)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"><div class="min-w-0 text-sm"><h2 class="font-display text-base font-bold break-words">{{ $s->course->name }}</h2>
                <p class="text-muted break-words tabular-nums">{{ $s->course->code }} · {{ DateText::date($s->starts_on) }} – {{ DateText::date($s->ends_on) }}@if ($s->location) · {{ $s->location }}@endif</p><p class="text-muted">{{ __('trn::trn.ui.participant_count', ['count' => $s->participants_count]) }}</p></div>
                <x-ui.button :href="route('trn.show', $s)" variant="secondary" size="sm" icon="arrow-right">{{ __('trn::trn.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="academic-cap" :title="__('trn::trn.ui.empty_title')" :description="__('trn::trn.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $sessions->links() }}
        @if ($canCatalog && $courses->isNotEmpty())
            <x-ui.card :title="__('trn::trn.ui.new_session')"><form method="POST" action="{{ route('trn.sessions.store') }}" class="grid gap-3 sm:grid-cols-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.select name="course_id" :label="__('trn::trn.ui.course')">@foreach ($courses as $c)<option value="{{ $c->id }}">{{ $c->code }} · {{ $c->name }}</option>@endforeach</x-ui.select>
                <x-ui.input name="starts_on" type="date" :label="__('trn::trn.ui.starts_on')" :required="true" /><x-ui.input name="ends_on" type="date" :label="__('trn::trn.ui.ends_on')" :required="true" /><x-ui.input name="location" :label="__('trn::trn.ui.location')" maxlength="150" />
                <div><x-ui.button type="submit" icon="plus">{{ __('trn::trn.ui.save') }}</x-ui.button></div></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
