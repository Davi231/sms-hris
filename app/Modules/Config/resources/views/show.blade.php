@php
    use App\Modules\Config\ParameterFormatter as F;
    use App\Support\Scope\Access;
    use Illuminate\Support\Str;
    $d = $definition;
    $tone = ['draft' => 'new', 'validated' => 'pending', 'scheduled' => 'approved', 'effective' => 'approved', 'retired' => 'rejected'];
    $draftValue = $open ? F::input($d, $open->value) : F::input($d, $current);
    $canConfigure = Access::allows('CFG.configure');
    $canPublish = Access::allows('CFG.publish');
@endphp
<x-layouts.management :title="$label" :description="$impact" :breadcrumbs="[['label' => __('common.settings.title')], ['label' => __('cfg::cfg.ui.title'), 'href' => route('cfg.index')], ['label' => $label]]">
    <x-nav.settings />
    @include('cfg::partials.feedback')

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('cfg::cfg.ui.current_value')">
                <p class="text-2xl font-bold tabular-nums break-words">{{ F::display($d, $current) }}</p>
                <p class="mt-1 text-sm text-muted">{{ $currentVersion ? __('cfg::cfg.ui.version_n', ['n' => $currentVersion->version]).' · '.__('cfg::cfg.ui.effective_from').' '.\App\Support\Locale\DateText::date($currentVersion->effective_from) : __('cfg::cfg.ui.default_value') }}</p>
                @if ($d['dec'] && ! $currentVersion)
                    <x-ui.alert variant="info" class="mt-3">{{ __('cfg::cfg.ui.provisional_note', ['dec' => $d['dec']]) }}</x-ui.alert>
                @endif
                <dl class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">{{ __('cfg::cfg.ui.key') }}</dt><dd><code class="text-xs">{{ $d['key'] }}</code></dd></div>
                    <div><dt class="text-muted">{{ __('cfg::cfg.ui.type') }}</dt><dd>{{ __('cfg::cfg.types.'.$d['type']) }}</dd></div>
                    <div><dt class="text-muted">{{ __('cfg::cfg.ui.range') }}</dt><dd class="tabular-nums">{{ ($d['min'] ?? null) !== null || ($d['max'] ?? null) !== null ? ($d['min'] ?? '–').' – '.($d['max'] ?? '–') : '–' }}</dd></div>
                    <div><dt class="text-muted">{{ __('cfg::cfg.ui.approval') }}</dt><dd>{{ $d['critical'] ? __('cfg::cfg.ui.needs_second_person') : __('cfg::cfg.ui.publisher_only') }}</dd></div>
                </dl>
            </x-ui.card>

            @if ($open)
                <x-ui.card :title="__('cfg::cfg.ui.open_version', ['n' => $open->version])">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <x-ui.status-chip :status="$tone[$open->status]" :label="__('cfg::cfg.state.'.$open->status)" />
                        <span>{{ __('cfg::cfg.ui.new_value') }}: <strong class="tabular-nums">{{ F::display($d, $open->value) }}</strong></span>
                        <span class="text-muted">· {{ __('cfg::cfg.ui.effective_from') }} <span class="tabular-nums">{{ \App\Support\Locale\DateText::date($open->effective_from) }}</span></span>
                    </div>
                    @if ($open->return_reason)<x-ui.alert variant="info" class="mt-3">{{ __('cfg::cfg.ui.returned_reason') }}: {{ $open->return_reason }}</x-ui.alert>@endif
                    <p class="mt-3 text-sm text-muted">{{ __('cfg::cfg.ui.impact_note', ['date' => \App\Support\Locale\DateText::date($open->effective_from)]) }}</p>
                    <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                        @if ($open->status === 'draft' && $canConfigure)
                            <form method="POST" action="{{ route('cfg.validate', [$d['key'], $open->version]) }}">@csrf
                                <input type="hidden" name="key" value="{{ Str::uuid() }}">
                                <x-ui.button type="submit" icon="check-circle">{{ __('cfg::cfg.ui.validate') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($open->status === 'validated' && $canPublish)
                            <x-ui.modal-confirm id="cfg-publish" :name="$label.' · '.__('cfg::cfg.ui.version_n', ['n' => $open->version])" :title="__('cfg::cfg.ui.publish_title')" :impact="__('cfg::cfg.ui.impact_note', ['date' => \App\Support\Locale\DateText::date($open->effective_from)])"
                                                :confirm-label="__('cfg::cfg.ui.publish')" :action="route('cfg.publish', [$d['key'], $open->version])" variant="primary" :reason="false" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" icon="check">{{ __('cfg::cfg.ui.publish') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                            <x-ui.modal-confirm id="cfg-return" :name="$label.' · '.__('cfg::cfg.ui.version_n', ['n' => $open->version])" :title="__('cfg::cfg.ui.return_title')" :impact="__('cfg::cfg.ui.return_impact')"
                                                :confirm-label="__('cfg::cfg.ui.return')" :action="route('cfg.return', [$d['key'], $open->version])" variant="primary" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="arrow-uturn-left">{{ __('cfg::cfg.ui.return') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                </x-ui.card>
            @endif

            @if ($canConfigure)
                <x-ui.card :title="$open ? __('cfg::cfg.ui.edit_draft') : __('cfg::cfg.ui.new_draft')">
                    <form method="POST" action="{{ route('cfg.draft', $d['key']) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        @if ($d['type'] === 'bool')
                            <x-ui.select name="value" :label="__('cfg::cfg.ui.new_value')" :required="true">
                                <option value="true" @selected(old('value', $draftValue) === 'true')>{{ __('cfg::cfg.ui.yes') }}</option>
                                <option value="false" @selected(old('value', $draftValue) === 'false')>{{ __('cfg::cfg.ui.no') }}</option>
                            </x-ui.select>
                        @else
                            <x-ui.input name="value" :label="__('cfg::cfg.ui.new_value')" :value="old('value', $draftValue)" :required="$d['type'] !== 'int_nullable'"
                                        :hint="__('cfg::cfg.hint.'.$d['type'])" />
                        @endif
                        <x-ui.input name="effective_from" type="date" :label="__('cfg::cfg.ui.effective_from')" :value="old('effective_from', $open?->effective_from->toDateString() ?? \App\Support\Time\BusinessDate::now()->addDay()->toDateString())" :required="true" />
                        <x-ui.input name="reason" :label="__('cfg::cfg.ui.reason')" :value="old('reason', $open?->change_reason)" />
                        @if ($open && $open->status === 'validated')<p class="text-sm text-muted">{{ __('cfg::cfg.ui.edit_resets') }}</p>@endif
                        <x-ui.button type="submit" icon="check">{{ __('cfg::cfg.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        </div>

        <x-ui.card :title="__('cfg::cfg.ui.history')" class="xl:self-start">
            @forelse ($versions as $v)
                @php $state = $states[$v->id]; @endphp
                <div class="border-b border-line py-3 first:pt-0 last:border-0 last:pb-0 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <strong>{{ __('cfg::cfg.ui.version_n', ['n' => $v->version]) }}</strong>
                        <x-ui.status-chip :status="$tone[$state]" :label="__('cfg::cfg.state.'.$state)" />
                        @if ($v->source_version)<span class="text-xs text-muted">{{ __('cfg::cfg.ui.rollback_of', ['n' => $v->source_version]) }}</span>@endif
                    </div>
                    <p class="mt-1 tabular-nums break-words">{{ F::display($d, $before[$v->id]) }} → <strong>{{ F::display($d, $v->value) }}</strong></p>
                    <p class="text-xs text-muted tabular-nums">{{ __('cfg::cfg.ui.effective_from') }} {{ \App\Support\Locale\DateText::date($v->effective_from) }}</p>
                    <p class="text-xs text-muted">{{ __('cfg::cfg.ui.made_by', ['name' => $names[$v->last_edited_by ?? $v->created_by] ?? '–']) }}@if ($v->approved_by) · {{ __('cfg::cfg.ui.approved_by', ['name' => $names[$v->approved_by] ?? '–']) }} <span class="tabular-nums">{{ \App\Support\Locale\DateText::dateTime($v->approved_at) }}</span>@endif</p>
                    @if ($v->change_reason)<p class="mt-1 break-words">{{ $v->change_reason }}</p>@endif
                    @if ($v->status === 'approved' && $canConfigure && ! $open && $state !== 'effective')
                        <form method="POST" action="{{ route('cfg.rollback', $d['key']) }}" class="mt-2">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="source_version" value="{{ $v->version }}">
                            <x-ui.button type="submit" variant="secondary" size="sm" icon="arrow-uturn-left">{{ __('cfg::cfg.ui.rollback') }}</x-ui.button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('cfg::cfg.ui.no_versions') }}</p>
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.management>
