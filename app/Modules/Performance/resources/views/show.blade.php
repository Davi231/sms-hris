@php use App\Modules\Kpi\KpiText; use App\Support\Locale\DateText; use Illuminate\Support\Str; $status = $review->getAttribute('status'); @endphp
<x-layouts.management :title="$review->number()" :description="$review->employee->full_name.' · '.KpiText::period($review->period_start)"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('per::per.ui.title'), 'href' => route('per.index')], ['label' => $review->number()]]">
    <x-nav.work />
    @include('per::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card>
                <div class="flex flex-wrap items-center gap-2">@include('per::status', ['status' => $status])
                    <span class="text-sm text-muted break-words tabular-nums">{{ $review->employee->employee_number }}@if ($review->site) · {{ $review->site->name }} · {{ $review->project?->name }}@endif</span></div>
                @if ($own)<p class="mt-2 text-sm font-semibold">{{ __('per::per.ui.own_hidden') }}</p>@endif
                @if (! $own && $current->revision_reason)<p class="mt-2 text-sm break-words">{{ __('per::per.ui.revision_reason', ['reason' => $current->revision_reason]) }}</p>@endif
                @if (! $own && $status === 'returned' && $current->decision_note)<p class="mt-2 text-sm font-semibold break-words">{{ __('per::per.ui.return_note', ['note' => $current->decision_note]) }}</p>@endif
                @if ($stale && $status !== 'published')<x-ui.alert variant="error" class="mt-3">{{ __('per::per.ui.stale') }}</x-ui.alert>@endif
            </x-ui.card>

            @if ($shown)
                @if ($shown->revision !== $review->revision)<x-ui.alert variant="info">{{ __('per::per.ui.old_revision') }}</x-ui.alert>@endif
                <x-ui.card :title="__('per::per.ui.kpi_snapshot', ['number' => $shown->kpi_revision])">
                    <p class="font-display text-2xl font-bold tabular-nums">{{ KpiText::score($shown->kpi_total) }}</p>
                    <p class="text-sm text-muted">{{ __('per::per.ui.kpi_total') }}</p>
                    <ul class="mt-2">@foreach ($shown->kpi_lines as $line)@include('kpi::line', ['line' => $line])@endforeach</ul>
                </x-ui.card>

                <x-ui.card :title="__('per::per.ui.assessment', ['number' => $shown->revision])">
                    @if ($canAssess)
                        <form method="POST" action="{{ route('per.assess', $review) }}" enctype="multipart/form-data" class="space-y-3">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                            <x-ui.input name="manual_score" :label="__('per::per.ui.manual_score').' (0–'.$maxScore.')'" :value="old('manual_score', $current->manual_score)" inputmode="decimal" />
                            @include('per::textarea', ['name' => 'manual_reason', 'label' => __('per::per.ui.reason'), 'value' => $current->manual_reason, 'max' => 1000])
                            @include('per::textarea', ['name' => 'feedback', 'label' => __('per::per.ui.feedback'), 'value' => $current->feedback, 'hint' => __('per::per.ui.shared_hint'), 'max' => 3000])
                            @include('per::textarea', ['name' => 'improvement_plan', 'label' => __('per::per.ui.improvement_plan'), 'value' => $current->improvement_plan, 'hint' => __('per::per.ui.shared_hint'), 'max' => 3000])
                            @include('per::textarea', ['name' => 'private_note', 'label' => __('per::per.ui.private_note'), 'value' => $myNote, 'hint' => __('per::per.ui.private_hint'), 'max' => 3000])
                            <x-ui.input name="evidence" type="file" :label="__('per::per.ui.evidence')" accept="image/jpeg,image/png,image/webp,application/pdf" :hint="$current->evidence_path ? __('per::per.ui.evidence_replace') : null" />
                            @if ($current->evidence_path)<p class="text-sm">{{ __('per::per.ui.evidence_attached') }}@if ($evidence) · <a href="{{ $evidence }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ __('per::per.ui.evidence_open') }}</a>@endif</p>@endif
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button type="submit" name="intent" value="save" variant="secondary" icon="check">{{ __('per::per.ui.save_draft') }}</x-ui.button>
                                <x-ui.button type="submit" name="intent" value="send" icon="paper-airplane">{{ __('per::per.ui.send') }}</x-ui.button>
                            </div>
                        </form>
                    @else
                        <dl class="space-y-3 text-sm">
                            <div><dt class="text-muted">{{ __('per::per.ui.manual_score') }}</dt><dd class="font-display text-xl font-bold tabular-nums">{{ $shown->manual_score === null ? __('per::per.ui.not_available') : KpiText::value($shown->manual_score) }}</dd></div>
                            @foreach (['reason' => $shown->manual_reason, 'feedback' => $shown->feedback, 'improvement_plan' => $shown->improvement_plan] as $key => $text)
                                <div><dt class="text-muted">{{ __('per::per.ui.'.$key) }}</dt><dd class="whitespace-pre-line break-words">{{ $text ?? __('per::per.ui.not_available') }}</dd></div>
                            @endforeach
                        </dl>
                        @if ($evidence)<a href="{{ $evidence }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-royal">{{ __('per::per.ui.evidence_open') }}</a>
                        @elseif ($shown->evidence_path)<p class="mt-3 text-sm">{{ __('per::per.ui.evidence_attached') }}</p>@endif
                    @endif
                    @php $others = $canAssess ? $notes->reject(fn ($n) => $n->author_id === auth()->id()) : $notes; @endphp
                    @if ($others->isNotEmpty())
                        <div class="mt-4 border-t border-line pt-3 text-sm" data-private-notes>
                            <h3 class="font-semibold">{{ __('per::per.ui.private_notes') }}</h3>
                            @foreach ($others as $note)<p class="mt-2 whitespace-pre-line break-words"><span class="text-muted">{{ $users->get($note->author_id, '–') }}:</span> {{ $note->note }}</p>@endforeach
                        </div>
                    @endif
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4 xl:self-start">
            @if ($canSubmit || $canPublish || $canRevise)
                <x-ui.card :title="__('per::per.ui.actions')">
                    <div class="flex flex-wrap gap-2">
                        @if ($canSubmit)
                            <form method="POST" action="{{ route('per.submit', $review) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                                <x-ui.button type="submit" icon="paper-airplane">{{ __('per::per.ui.submit') }}</x-ui.button></form>
                        @endif
                        @if ($canPublish)
                            <x-ui.modal-confirm id="publish-review" :name="$review->number().' · '.$review->employee->full_name" :title="__('per::per.ui.publish_title')" :impact="__('per::per.ui.publish_impact')" :confirm-label="__('per::per.ui.publish')"
                                :action="route('per.publish', $review)" variant="primary" :reason="false" :fields="['key' => (string) Str::uuid(), 'version' => $version]">
                                <x-slot:trigger><x-ui.button type="button" icon="megaphone">{{ __('per::per.ui.publish') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                        @if ($canRevise)
                            <x-ui.modal-confirm id="revise-review" :name="$review->number().' · '.$review->employee->full_name" :title="__('per::per.ui.revise_title')" :impact="__('per::per.ui.revise_impact')" :confirm-label="__('per::per.ui.revise')"
                                :action="route('per.revise', $review)" variant="primary" :fields="['key' => (string) Str::uuid(), 'version' => $version]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="arrow-path">{{ __('per::per.ui.revise') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                </x-ui.card>
            @endif
            @if ($blockedDecide)<x-ui.alert variant="info">{{ __('per::per.ui.author_cannot_decide') }}</x-ui.alert>@endif
            @if ($canDecide)
                <x-ui.card :title="__('per::per.ui.decision')">
                    <form method="POST" action="{{ route('per.decide', $review) }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="decision" value="approve"><input type="hidden" name="version" value="{{ $version }}">
                        <x-ui.input name="note" :label="__('per::per.ui.note')" :value="old('note')" />
                        <x-ui.button type="submit" icon="check-badge" :disabled="$stale">{{ __('per::per.ui.approve') }}</x-ui.button>
                    </form>
                    <div class="mt-3">
                        <x-ui.modal-confirm id="return-review" :name="$review->number().' · '.$review->employee->full_name" :title="__('per::per.ui.return_title')" :impact="__('per::per.ui.return_impact')" :confirm-label="__('per::per.ui.return')"
                            :action="route('per.decide', $review)" variant="danger" :fields="['key' => (string) Str::uuid(), 'decision' => 'return', 'version' => $version]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="arrow-uturn-left">{{ __('per::per.ui.return') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    </div>
                </x-ui.card>
            @endif
            @unless ($own)
                <x-ui.card :title="__('per::per.ui.history')">
                    @foreach ($versions->sortByDesc('revision') as $v)
                        <div class="border-b border-line py-3 text-sm last:border-0">
                            <div class="flex flex-wrap items-center justify-between gap-2"><a href="{{ route('per.show', ['review' => $review, 'revision' => $v->revision]) }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ __('per::per.ui.revision', ['number' => $v->revision]) }}</a>@include('per::status', ['status' => $v->status])</div>
                            @if ($v->revision === $review->published_revision)<p class="font-semibold">{{ __('per::per.ui.published_mark') }}</p>@endif
                            @if ($v->revision_reason)<p class="text-muted break-words">{{ __('per::per.ui.revision_reason', ['reason' => $v->revision_reason]) }}</p>@endif
                            @if ($v->decided_at)<p class="text-muted break-words">{{ __('per::per.ui.decided', ['name' => $users->get($v->decided_by, '–'), 'date' => DateText::dateTime($v->decided_at)]) }}@if ($v->decision_note) · {{ $v->decision_note }}@endif</p>@endif
                            @if ($v->published_at)<p class="text-muted">{{ __('per::per.ui.published_at', ['date' => DateText::dateTime($v->published_at)]) }}</p>@endif
                        </div>
                    @endforeach
                </x-ui.card>
            @endunless
        </div>
    </div>
</x-layouts.management>
