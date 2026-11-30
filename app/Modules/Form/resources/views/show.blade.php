@php use App\Support\Concurrency\RecordVersion; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$name" :description="$template->code"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('frm::frm.ui.title'), 'href' => route('frm.index')], ['label' => $template->code]]">
    <x-nav.work />
    @include('frm::partials_feedback')
    <div class="mb-4 flex flex-wrap items-center gap-2">
        @include('frm::status', ['status' => $template->status])
        @if ($template->status === 'retired')<p class="text-sm text-muted break-words">{{ __('frm::frm.ui.retired_line', ['date' => DateText::date($template->retired_on), 'reason' => $template->retired_reason]) }}</p>@endif
    </div>
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            @if ($draft)
                @php $order = RecordVersion::of($draft->fields); @endphp
                <x-ui.card :title="__('frm::frm.ui.draft_title', ['version' => $draft->version])">
                    <x-ui.button :href="route('frm.preview', [$template, $draft])" variant="secondary" size="sm" icon="device-phone-mobile" class="mb-3">{{ __('frm::frm.ui.preview') }}</x-ui.button>
                    @if ($canConfigure)
                        <form method="POST" action="{{ route('frm.draft.update', $template) }}" class="mb-4 grid gap-3 sm:grid-cols-2">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($draft->withoutRelations()) }}">
                            <x-ui.input name="name" :label="__('frm::frm.ui.name')" :value="old('name', $draft->name)" :required="true" />
                            <x-ui.input name="description" :label="__('frm::frm.ui.description_label')" :value="old('description', $draft->description)" />
                            <div class="sm:col-span-2"><x-ui.button type="submit" variant="secondary" size="sm" icon="check">{{ __('frm::frm.ui.save_details') }}</x-ui.button></div>
                        </form>
                    @else
                        <p class="mb-3 text-sm font-semibold break-words">{{ $draft->name }}</p>
                    @endif
                    <ol class="divide-y divide-line">
                        @forelse ($draft->fields as $field)
                            <li class="flex flex-col gap-2 py-3">
                                <div class="min-w-0"><p class="font-semibold break-words">{{ $field->position }}. {{ $field->label }}</p>@include('frm::rules')</div>
                                @if ($canConfigure)
                                    <div class="flex flex-wrap gap-2">
                                        @foreach (['up' => ! $loop->first, 'down' => ! $loop->last] as $direction => $possible)
                                            @if ($possible)
                                                <form method="POST" action="{{ route('frm.fields.move', [$template, $field]) }}">@csrf
                                                    <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $order }}"><input type="hidden" name="direction" value="{{ $direction }}">
                                                    <x-ui.button type="submit" variant="secondary" size="sm" :icon="'arrow-'.$direction" :aria-label="__('frm::frm.ui.move_'.$direction, ['label' => $field->label])">{{ __('frm::frm.ui.'.$direction) }}</x-ui.button>
                                                </form>
                                            @endif
                                        @endforeach
                                        <x-ui.button :href="route('frm.fields.edit', [$template, $field])" variant="secondary" size="sm" icon="pencil-square">{{ __('frm::frm.ui.edit') }}</x-ui.button>
                                        <x-ui.modal-confirm id="remove-{{ $field->id }}" :name="$field->label" :title="__('frm::frm.ui.remove_title')" :impact="__('frm::frm.ui.remove_impact')" :confirm-label="__('frm::frm.ui.remove')"
                                            :action="route('frm.fields.remove', [$template, $field])" variant="danger" :fields="['key' => (string) Str::uuid(), 'version' => $order]">
                                            <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="trash">{{ __('frm::frm.ui.remove') }}</x-ui.button></x-slot:trigger>
                                        </x-ui.modal-confirm>
                                    </div>
                                @endif
                            </li>
                        @empty
                            <li><x-ui.empty-state icon="document-plus" :title="__('frm::frm.ui.no_fields_title')" :description="__('frm::frm.ui.no_fields_body')" /></li>
                        @endforelse
                    </ol>
                </x-ui.card>
                @if ($canConfigure)
                    <x-ui.card :title="__('frm::frm.ui.add_field')">
                        <form method="POST" action="{{ route('frm.fields.store', $template) }}" class="space-y-3">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            @include('frm::field_form', ['field' => null])
                            <x-ui.button type="submit" icon="plus">{{ __('frm::frm.ui.add_field') }}</x-ui.button>
                        </form>
                    </x-ui.card>
                @endif
            @elseif ($canConfigure && $template->status !== 'retired')
                <x-ui.card>
                    <p class="mb-3 text-sm">{{ __('frm::frm.ui.new_draft_hint') }}</p>
                    <form method="POST" action="{{ route('frm.draft.start', $template) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.button type="submit" icon="document-duplicate">{{ __('frm::frm.ui.new_draft') }}</x-ui.button></form>
                </x-ui.card>
            @endif

            <x-ui.card :title="__('frm::frm.ui.assignments')">
                @forelse ($assignments as $a)
                    @php
                        $state = $a->status === 'cancelled' ? 'cancelled' : ($a->ends_on && $a->ends_on->toDateString() < $today ? 'ended' : ($a->starts_on->toDateString() > $today ? 'scheduled' : 'active'));
                        $target = match ($a->target_type) { 'service' => $a->serviceType->name, 'project' => $a->project->code.' · '.$a->project->name, default => $a->employee->employee_number.' · '.$a->employee->full_name };
                    @endphp
                    <div class="flex flex-col gap-2 border-b border-line py-3 text-sm last:border-0 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><span class="font-semibold break-words">{{ __('frm::frm.level.'.$a->target_type) }}: {{ $target }}</span>@include('frm::status', ['status' => $state])</div>
                            <p class="tabular-nums text-muted">{{ DateText::date($a->starts_on) }} – {{ DateText::date($a->ends_on) ?? __('frm::frm.ui.open_ended') }}@if ($a->end_reason) · {{ $a->end_reason }}@endif</p></div>
                        @if ($endable->has($a->id) && in_array($state, ['active', 'scheduled'], true))
                            @php $cancel = $state === 'scheduled'; @endphp
                            <x-ui.modal-confirm id="end-{{ $a->id }}" :name="$target" :title="__($cancel ? 'frm::frm.ui.cancel_title' : 'frm::frm.ui.end_title')" :impact="__($cancel ? 'frm::frm.ui.cancel_impact' : 'frm::frm.ui.end_impact')"
                                :confirm-label="__($cancel ? 'frm::frm.ui.cancel_assignment' : 'frm::frm.ui.end_assignment')" :action="route('frm.assignments.end', [$template, $a])" variant="danger" :fields="['key' => (string) Str::uuid(), 'version' => RecordVersion::of($a->withoutRelations())]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="x-circle">{{ __($cancel ? 'frm::frm.ui.cancel_assignment' : 'frm::frm.ui.end_assignment') }}</x-ui.button></x-slot:trigger>
                                @unless ($cancel)<x-ui.input name="ends_on" id="ends-{{ $a->id }}" type="date" :label="__('frm::frm.ui.last_day')" :min="$today" :value="$today" :required="true" />@endunless
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('frm::frm.ui.assignments_empty') }}</p>
                @endforelse
                @if ($canAssign && $template->status === 'published')
                    <form method="POST" action="{{ route('frm.assignments.store', $template) }}" x-data="{ target: @js(old('target_type', $companyAssign ? 'service' : 'project')) }" class="mt-4 space-y-3 border-t border-line pt-4">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.select name="target_type" :label="__('frm::frm.ui.target_type')" :required="true" x-model="target">
                            @foreach (array_filter(['service' => $companyAssign, 'project' => true, 'employee' => true]) as $value => $on)<option value="{{ $value }}">{{ __('frm::frm.level.'.$value) }}</option>@endforeach
                        </x-ui.select>
                        @if ($companyAssign)
                            <div x-show="target === 'service'"><x-ui.select name="service_type_id" :label="__('frm::frm.level.service')" :placeholder="__('common.ui.choose')">@foreach ($services as $s)<option value="{{ $s->id }}" @selected((int) old('service_type_id') === $s->id)>{{ $s->name }}</option>@endforeach</x-ui.select></div>
                        @endif
                        <div x-show="target === 'project'"><x-ui.select name="project_id" :label="__('frm::frm.level.project')" :placeholder="__('common.ui.choose')">@foreach ($projects as $p)<option value="{{ $p->id }}" @selected((int) old('project_id') === $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach</x-ui.select></div>
                        <div x-show="target === 'employee'"><x-ui.input name="employee_number" :label="__('frm::frm.ui.employee_number')" :value="old('employee_number')" /></div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-ui.input name="starts_on" type="date" :label="__('frm::frm.ui.starts_on')" :value="old('starts_on', $today)" :required="true" />
                            <x-ui.input name="ends_on" id="new-ends-on" type="date" :label="__('frm::frm.ui.ends_on')" :value="old('ends_on')" :hint="__('frm::frm.ui.ends_on_hint')" />
                        </div>
                        <x-ui.button type="submit" variant="secondary" icon="user-plus">{{ __('frm::frm.ui.assign') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>

            @if ($versions->isNotEmpty())
                <x-ui.card :title="__('frm::frm.ui.versions')">
                    @foreach ($versions as $v)
                        <div class="flex flex-col gap-2 border-b border-line py-3 text-sm last:border-0 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><span class="font-semibold break-words">{{ __('frm::frm.ui.version_line', ['version' => $v->version, 'name' => $v->name]) }}</span>@include('frm::status', ['status' => $v->status])</div>
                                <p class="text-muted break-words">
                                    @if ($v->status === 'published'){{ __('frm::frm.ui.published_line', ['from' => DateText::date($v->effective_from), 'name' => $publishers->get($v->published_by, '–'), 'note' => $v->change_note]) }}
                                    @else{{ $v->discard_reason }}@endif</p></div>
                            <x-ui.button :href="route('frm.preview', [$template, $v])" variant="secondary" size="sm" icon="eye">{{ __('frm::frm.ui.preview') }}</x-ui.button>
                        </div>
                    @endforeach
                </x-ui.card>
            @endif
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($draft && $canPublish)
                <x-ui.card :title="__('frm::frm.ui.publish_title')">
                    @if ($draft->fields->isEmpty())
                        <p class="text-sm text-muted">{{ __('frm::frm.ui.publish_needs_fields') }}</p>
                    @else
                        <p class="mb-3 text-sm">{{ __('frm::frm.ui.publish_hint') }}</p>
                        <x-ui.modal-confirm id="publish" :name="__('frm::frm.ui.version_line', ['version' => $draft->version, 'name' => $draft->name])" :title="__('frm::frm.ui.publish_confirm')" :impact="__('frm::frm.ui.publish_impact')"
                            :confirm-label="__('frm::frm.ui.publish')" :action="route('frm.publish', $template)" variant="primary" :fields="['key' => (string) Str::uuid(), 'version' => RecordVersion::of($draft->withoutRelations(), $draft->fields)]">
                            <x-slot:trigger><x-ui.button type="button" icon="rocket-launch">{{ __('frm::frm.ui.publish') }}</x-ui.button></x-slot:trigger>
                            <x-ui.input name="effective_from" type="date" :label="__('frm::frm.ui.effective_from')" :min="$today" :value="old('effective_from', $today)" :required="true" />
                        </x-ui.modal-confirm>
                    @endif
                </x-ui.card>
            @endif
            @if ($draft && $canConfigure)
                <x-ui.card>
                    <x-ui.modal-confirm id="discard" :name="__('frm::frm.ui.version_line', ['version' => $draft->version, 'name' => $draft->name])" :title="__('frm::frm.ui.discard_title')" :impact="__('frm::frm.ui.discard_impact')" :confirm-label="__('frm::frm.ui.discard')"
                        :action="route('frm.draft.discard', $template)" variant="danger" :fields="['key' => (string) Str::uuid(), 'version' => RecordVersion::of($draft->withoutRelations())]">
                        <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('frm::frm.ui.discard') }}</x-ui.button></x-slot:trigger>
                    </x-ui.modal-confirm>
                </x-ui.card>
            @endif
            @if ($canPublish && $template->status === 'published')
                <x-ui.card>
                    <x-ui.modal-confirm id="retire" :name="$template->code.' · '.$name" :title="__('frm::frm.ui.retire_title')" :impact="__('frm::frm.ui.retire_impact')" :confirm-label="__('frm::frm.ui.retire')"
                        :action="route('frm.retire', $template)" variant="danger" :fields="['key' => (string) Str::uuid(), 'version' => RecordVersion::of($template->withoutRelations())]">
                        <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="archive-box">{{ __('frm::frm.ui.retire') }}</x-ui.button></x-slot:trigger>
                    </x-ui.modal-confirm>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
