@php use App\Modules\Kpi\KpiText; use App\Support\Concurrency\RecordVersion; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$name" :description="$template->code" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('kpi::kpi.ui.templates'), 'href' => route('kpi.templates')], ['label' => $template->code]]">
    <x-nav.work />
    @include('kpi::feedback')
    <div class="mb-4 flex flex-wrap items-center gap-2">@include('kpi::status', ['status' => $template->status, 'set' => 'template_status'])
        @if ($template->retired_reason)<span class="text-sm text-muted break-words">{{ $template->retired_reason }}</span>@endif</div>
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            @if ($draft)
                @php $total = $draft->indicators->sum(fn ($i) => (int) round($i->weight * 100)) / 100; @endphp
                <x-ui.card :title="__('kpi::kpi.ui.draft_version', ['number' => $draft->version])">
                    @if ($canConfigure)
                        <form method="POST" action="{{ route('kpi.templates.draft.update', $template) }}" class="mb-4 grid gap-3 sm:grid-cols-2">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($draft->withoutRelations()) }}">
                            <x-ui.input name="name" id="draft-name" :label="__('kpi::kpi.ui.name')" :value="$draft->name" :required="true" maxlength="120" />
                            <x-ui.input name="description" id="draft-description" :label="__('kpi::kpi.ui.notes')" :value="$draft->description" maxlength="500" />
                            <div><x-ui.button type="submit" variant="secondary" icon="check">{{ __('kpi::kpi.ui.save_draft') }}</x-ui.button></div>
                        </form>
                    @endif
                    <p class="text-sm font-semibold tabular-nums" data-weight-total>{{ __('kpi::kpi.ui.weight_total', ['total' => KpiText::value((float) $total)]) }}</p>
                    <ul>
                        @foreach ($draft->indicators as $i)
                            <li class="flex flex-col gap-2 border-b border-line py-3 text-sm last:border-0 sm:flex-row sm:items-center sm:justify-between">
                                @include('kpi::indicator_list', ['i' => $i])
                                @if ($canConfigure)
                                    <div class="flex shrink-0 gap-2">
                                        <x-ui.button :href="route('kpi.indicators.edit', [$template, $i])" variant="secondary" size="sm" icon="pencil-square">{{ __('kpi::kpi.ui.edit') }}</x-ui.button>
                                        <form method="POST" action="{{ route('kpi.indicators.remove', [$template, $i]) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                                            <x-ui.button type="submit" variant="secondary" size="sm" icon="trash">{{ __('kpi::kpi.ui.remove') }}</x-ui.button></form>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($canConfigure)
                        <div class="mt-4 flex flex-wrap gap-2">
                            @php $activateVersion = RecordVersion::of($draft->withoutRelations(), $draft->indicators->map->withoutRelations()); @endphp
                            <x-ui.modal-confirm id="activate-kpi" :name="$template->code.' · '.__('kpi::kpi.ui.version', ['number' => $draft->version])" :title="__('kpi::kpi.ui.activate_title')" :impact="__('kpi::kpi.ui.activate_impact')" :confirm-label="__('kpi::kpi.ui.activate')"
                                :action="route('kpi.templates.activate', $template)" variant="primary" :fields="['key' => (string) Str::uuid(), 'version' => $activateVersion]">
                                <x-slot:trigger><x-ui.button type="button" icon="check-badge">{{ __('kpi::kpi.ui.activate') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                            @if ($template->status !== 'draft')
                                <x-ui.modal-confirm id="discard-kpi" :name="$template->code" :title="__('kpi::kpi.ui.discard_title')" :impact="__('kpi::kpi.ui.discard_impact')" :confirm-label="__('kpi::kpi.ui.discard')"
                                    :action="route('kpi.templates.draft.discard', $template)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                    <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('kpi::kpi.ui.discard') }}</x-ui.button></x-slot:trigger>
                                </x-ui.modal-confirm>
                            @endif
                        </div>
                    @endif
                </x-ui.card>
                @if ($canConfigure)
                    <x-ui.card :title="__('kpi::kpi.ui.add_indicator')">
                        <form method="POST" action="{{ route('kpi.indicators.store', $template) }}" class="space-y-3">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            @include('kpi::indicator_fields', ['indicator' => null])
                            <x-ui.button type="submit" icon="plus">{{ __('kpi::kpi.ui.add_indicator') }}</x-ui.button>
                        </form>
                    </x-ui.card>
                @endif
            @endif
            @foreach ($versions->where('status', 'active')->take(1) as $v)
                <x-ui.card :title="__('kpi::kpi.ui.version', ['number' => $v->version]).' · '.$v->name">
                    <p class="text-sm text-muted break-words">{{ $activators->get($v->activated_by, '–') }} · {{ DateText::dateTime($v->activated_at) }} · {{ $v->change_note }}</p>
                    <ul>@foreach ($v->indicators as $i)<li class="border-b border-line py-3 text-sm last:border-0">@include('kpi::indicator_list', ['i' => $i])</li>@endforeach</ul>
                </x-ui.card>
            @endforeach
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($canConfigure && $template->status !== 'retired')
                <x-ui.card :title="__('kpi::kpi.ui.actions')">
                    <div class="flex flex-wrap gap-2">
                        @if (! $draft)
                            <form method="POST" action="{{ route('kpi.templates.draft.start', $template) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                                <x-ui.button type="submit" icon="document-duplicate">{{ __('kpi::kpi.ui.start_draft') }}</x-ui.button></form>
                        @endif
                        <x-ui.modal-confirm id="retire-kpi" :name="$template->code" :title="__('kpi::kpi.ui.retire_title')" :impact="__('kpi::kpi.ui.retire_impact')" :confirm-label="__('kpi::kpi.ui.retire')"
                            :action="route('kpi.templates.retire', $template)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="archive-box">{{ __('kpi::kpi.ui.retire') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    </div>
                </x-ui.card>
            @endif
            @if ($versions->isNotEmpty())
                <x-ui.card :title="__('kpi::kpi.ui.versions')">
                    @php $current = $versions->firstWhere('status', 'active')?->id; @endphp
                    @foreach ($versions as $v)
                        <p class="border-b border-line py-2 text-sm last:border-0 break-words">{{ __('kpi::kpi.ui.version', ['number' => $v->version]) }} · {{ __($v->status === 'discarded' ? 'kpi::kpi.status.cancelled' : ($v->id === $current ? 'kpi::kpi.template_status.active' : 'kpi::kpi.ui.superseded')) }} · {{ $v->change_note }}</p>
                    @endforeach
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
