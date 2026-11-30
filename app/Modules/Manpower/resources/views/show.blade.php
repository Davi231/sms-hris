@php
    use Illuminate\Support\Str;
    $dash = '–';
    $stored = $request->getAttribute('status');
    $label = $request->number().' · '.$request->project->name;
    $replacement = $request->type === 'replacement';
    $period = fn ($a) => \App\Support\Locale\DateText::date($a->start_date).' – '.\App\Support\Locale\DateText::date($a->end_date);
@endphp
<x-layouts.management :title="$request->number()" :description="__('man::man.type.'.$request->type)" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('man::man.ui.title'), 'href' => route('man.index', ['tab' => 'requests'])], ['label' => $request->number()]]">
    <x-nav.clients />
    @include('man::partials_feedback')
    <div class="space-y-4">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">@include('man::status', ['status' => $progress['status']])</div>
                    <p class="mt-1 text-sm text-muted break-words">{{ $position ?? $dash }} · {{ $request->project->name }} · {{ $request->site?->name ?? __('man::man.ui.all_sites') }}</p>
                    <p class="mt-1 text-sm font-semibold">{{ __('man::man.ui.filled_of', ['filled' => $progress['filled'], 'required' => $progress['required']]) }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($editable && $isCreator)
                        <form method="POST" action="{{ route('man.submit', $request) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="paper-airplane">{{ __('man::man.ui.submit') }}</x-ui.button></form>
                    @endif
                    @if ($editable)
                        <x-ui.modal-confirm id="man-cancel" :name="$label" :title="__('man::man.ui.cancel_title')" :impact="__('man::man.ui.cancel_impact')" :confirm-label="__('man::man.ui.cancel')"
                                            :action="route('man.cancel', $request)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('man::man.ui.cancel') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endif
                    @if ($canClose)
                        <x-ui.modal-confirm id="man-close" :name="$label" :title="__('man::man.ui.close_title')" :impact="__('man::man.ui.close_impact')" :confirm-label="__('man::man.ui.close')"
                                            :action="route('man.close', $request)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="lock-closed">{{ __('man::man.ui.close') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endif
                </div>
            </div>
            @if ($stored === 'in_review')<x-ui.alert variant="info" class="mt-3">{{ __('man::man.ui.awaiting') }}</x-ui.alert>@endif
        </x-ui.card>

        <div class="grid gap-4 xl:grid-cols-2">
            <x-ui.card :title="__('man::man.ui.detail')" class="xl:self-start">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">{{ __('man::man.ui.client') }}</dt><dd class="break-words">{{ $request->project->client?->name ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('man::man.ui.project') }}</dt><dd class="break-words">{{ $request->project->name }}</dd></div>
                    <div><dt class="text-muted">{{ __('man::man.ui.site') }}</dt><dd class="break-words">{{ $request->site?->name ?? __('man::man.ui.all_sites') }}</dd></div>
                    <div><dt class="text-muted">{{ __('man::man.ui.position') }}</dt><dd class="break-words">{{ $position ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('man::man.ui.quantity') }}</dt><dd class="tabular-nums">{{ $request->quantity }}</dd></div>
                    <div><dt class="text-muted">{{ __('man::man.ui.target_date') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::date($request->target_date) }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-muted">{{ __('man::man.ui.reason') }}</dt><dd class="break-words">{{ $request->reason }}</dd></div>
                    @if ($request->overfill_reason)<div class="sm:col-span-2"><dt class="text-muted">{{ __('man::man.ui.overfill_reason') }}</dt><dd class="break-words">{{ $request->overfill_reason }}</dd></div>@endif
                    @if ($request->close_reason)<div class="sm:col-span-2"><dt class="text-muted">{{ __('man::man.ui.close_reason') }}</dt><dd class="break-words">{{ $request->close_reason }}</dd></div>@endif
                    @if ($request->parent)
                        <div class="sm:col-span-2"><dt class="text-muted">{{ __('man::man.ui.origin') }}</dt><dd><a href="{{ route('man.show', $request->parent) }}" class="inline-flex min-h-11 items-center font-semibold text-royal underline">{{ $request->parent->number() }}</a></dd></div>
                    @endif
                </dl>
            </x-ui.card>

            @if ($editable)
                <x-ui.card :title="__('man::man.ui.edit')">
                    <form method="POST" action="{{ route('man.update', $request) }}" class="grid gap-3 sm:grid-cols-2">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($request->fresh()) }}">
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        @if ($replacement)
                            <x-ui.input name="target_date" type="date" :label="__('man::man.ui.target_date')" :value="old('target_date', $request->target_date->toDateString())" :required="true" />
                            <x-ui.input name="reason" :label="__('man::man.ui.reason')" :value="old('reason', $request->reason)" :required="true" />
                            @if ($canOverfill)<div class="sm:col-span-2"><x-ui.input name="overfill_reason" :label="__('man::man.ui.overfill_reason')" :value="old('overfill_reason', $request->overfill_reason)" :hint="__('man::man.ui.overfill_hint')" /></div>@endif
                        @else
                            @include('man::fields', ['current' => $request])
                        @endif
                        <div class="sm:col-span-2"><x-ui.button type="submit" icon="check">{{ __('man::man.ui.save') }}</x-ui.button></div>
                    </form>
                </x-ui.card>
            @endif
        </div>

        @if (in_array($stored, ['approved', 'closed'], true))
            <x-ui.card :title="__('man::man.ui.linked')">
                @forelse ($links as $link)
                    @php $a = $link->assignment; $seen = in_array($a->id, $visible, true); $successor = $replacedBy->get($a->id); @endphp
                    <div class="space-y-3 border-b border-line py-3 text-sm first:pt-0 last:border-0 last:pb-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                @if ($seen)
                                    <p class="break-words"><a href="{{ route('asn.show', $a) }}" class="font-semibold text-royal underline">{{ $a->employee->full_name }}</a> <code class="text-xs">{{ $a->employee->employee_number }}</code></p>
                                    <p class="text-xs text-muted tabular-nums">{{ $a->site->name }} · {{ $period($a) }}</p>
                                @else
                                    <p class="text-muted">{{ __('man::man.ui.placement_hidden') }}</p>
                                @endif
                                @if (in_array($a->id, $needing, true))<x-ui.status-chip status="pending" :label="__('man::man.ui.needs_replacement')" />@endif
                                @if ($successor)<p class="mt-1">{{ __('man::man.ui.replaced_by') }} <a href="{{ route('man.show', $successor) }}" class="font-semibold text-royal underline">{{ $successor->number() }}</a></p>@endif
                            </div>
                            @if ($canWrite && $stored === 'approved' && ! $successor)
                                <x-ui.modal-confirm :id="'man-unlink-'.$link->id" :name="$label" :title="__('man::man.ui.unlink_title')" :impact="__('man::man.ui.unlink_impact')" :confirm-label="__('man::man.ui.unlink')"
                                                    :action="route('man.unlink', [$request, $link])" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                    <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="x-mark">{{ __('man::man.ui.unlink') }}</x-ui.button></x-slot:trigger>
                                </x-ui.modal-confirm>
                            @endif
                        </div>
                        @if ($canWrite && $seen && ! $successor)
                            <details @if (in_array($a->id, $needing, true)) open @endif>
                                <summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-royal">{{ __('man::man.ui.create_replacement') }}</summary>
                                <form method="POST" action="{{ route('man.replace', $request) }}" class="mt-2 grid gap-3 sm:grid-cols-2">@csrf
                                    <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="assignment_id" value="{{ $a->id }}">
                                    <x-ui.input name="target_date" :id="'replace-date-'.$a->id" type="date" :label="__('man::man.ui.target_date')" :value="max(\App\Support\Time\BusinessDate::today(), $a->end_date->copy()->addDay()->toDateString())" :required="true" />
                                    <x-ui.input name="reason" :id="'replace-reason-'.$a->id" :label="__('man::man.ui.reason')" :required="true" />
                                    @if ($canOverfill)<div class="sm:col-span-2"><x-ui.input name="overfill_reason" :id="'replace-over-'.$a->id" :label="__('man::man.ui.overfill_reason')" /></div>@endif
                                    <div class="sm:col-span-2"><x-ui.button type="submit" size="sm" icon="user-plus">{{ __('man::man.ui.create_replacement') }}</x-ui.button></div>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icon="link" :title="__('man::man.ui.linked_none_title')" :description="__('man::man.ui.linked_none_body')" />
                @endforelse
            </x-ui.card>

            @if ($candidates->isNotEmpty())
                <x-ui.card :title="__('man::man.ui.candidates')">
                    @foreach ($candidates as $a)
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                            <span class="break-words">{{ $a->employee->full_name }} <code class="text-xs">{{ $a->employee->employee_number }}</code> · {{ $a->site->name }} <span class="text-xs text-muted tabular-nums">{{ $period($a) }}</span></span>
                            <form method="POST" action="{{ route('man.link', $request) }}">@csrf
                                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="assignment_id" value="{{ $a->id }}">
                                <x-ui.button type="submit" size="sm" icon="link">{{ __('man::man.ui.link') }}</x-ui.button>
                            </form>
                        </div>
                    @endforeach
                </x-ui.card>
            @endif
        @endif

        @if ($request->replacements->isNotEmpty())
            <x-ui.card :title="__('man::man.ui.replacements')">
                @foreach ($request->replacements as $r)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                        <span class="flex flex-wrap items-center gap-2 tabular-nums">{{ $r->number() }} @include('man::status', ['status' => $r->getAttribute('status')]) {{ \App\Support\Locale\DateText::date($r->target_date) }}</span>
                        <x-ui.button :href="route('man.show', $r)" variant="secondary" size="sm" icon="arrow-right">{{ __('man::man.ui.open') }}</x-ui.button>
                    </div>
                @endforeach
            </x-ui.card>
        @endif

        <x-ui.card :title="__('man::man.ui.history')">
            @foreach ($request->changes as $c)
                <div class="border-b border-line py-3 text-sm first:pt-0 last:border-0 last:pb-0">
                    <p><strong>{{ __('man::man.kind.'.$c->kind) }}</strong> <span class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::dateTime($c->created_at) }} · {{ $actors[$c->actor_id] ?? $dash }}</span></p>
                    @if ($c->kind === 'status')
                        <p class="mt-1 flex flex-wrap items-center gap-2">@include('man::status', ['status' => $c->summary['from']]) → @include('man::status', ['status' => $c->summary['to']])</p>
                    @elseif ($c->kind === 'saved' && isset($c->summary['quantity']))
                        <p class="mt-1 tabular-nums">{{ __('man::man.ui.quantity') }} {{ $c->summary['quantity'] }} · {{ __('man::man.ui.target_date') }} {{ \App\Support\Locale\DateText::value($c->summary['target_date']) }}</p>
                    @endif
                    @if ($c->reason)<p class="mt-1 text-muted break-words">{{ $c->reason }}</p>@endif
                </div>
            @endforeach
        </x-ui.card>
    </div>
</x-layouts.management>
