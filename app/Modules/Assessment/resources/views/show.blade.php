@php use Illuminate\Support\Str; $area = 'w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm'; @endphp
<x-layouts.management :title="$assessment->application->snapshot['name']" :description="$assessment->template->name.' · '.$assessment->evaluator->name" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('asm::asm.ui.title'), 'href' => route('asm.index')], ['label' => '#'.$assessment->id]]">
    @include('asm::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <x-ui.card class="xl:col-span-2">
            <div class="mb-3 flex flex-wrap items-center gap-2">@include('asm::status', ['status' => $assessment->getAttribute('status')])<span class="tabular-nums">{{ __('asm::asm.ui.total') }}: <strong>{{ $assessment->total === null ? __('asm::asm.ui.incomplete') : $assessment->total }}</strong></span></div>
            @if ($canScore)
                <form method="POST" action="{{ route('asm.save', $assessment) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @foreach ($criteria as $c)<x-ui.input name="scores[{{ $c->id }}]" id="score-{{ $c->id }}" :label="$c->name.' (0–'.$c->max_score.', '.$c->weight.'%)'" :value="old('scores.'.$c->id, $assessment->scores[$c->id] ?? '')" inputmode="decimal" :error="$errors->first('scores.'.$c->id) ?: null" />@endforeach
                    <x-ui.field :label="__('asm::asm.ui.summary')" id="summary"><textarea id="summary" name="summary" rows="4" maxlength="2000" class="{{ $area }}">{{ old('summary', $assessment->summary) }}</textarea></x-ui.field>
                    <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="intent" value="save" variant="secondary" icon="check">{{ __('asm::asm.ui.save') }}</x-ui.button><x-ui.button type="submit" name="intent" value="send" icon="paper-airplane">{{ __('asm::asm.ui.send') }}</x-ui.button></div>
                </form>
            @else
                <ul class="text-sm">@foreach ($criteria as $c)<li class="flex justify-between gap-3 border-b border-line py-2"><span class="break-words">{{ $c->name }} ({{ $c->weight }}%)</span><strong class="tabular-nums">{{ $assessment->scores[$c->id] ?? __('asm::asm.ui.incomplete') }} / {{ $c->max_score }}</strong></li>@endforeach</ul>
                <p class="mt-3 whitespace-pre-line text-sm break-words">{{ $assessment->summary }}</p>
            @endif
        </x-ui.card>
        <div class="space-y-4 xl:self-start">
            @if ($assessment->recommendation || $assessment->decision_note)<x-ui.card :title="__('asm::asm.ui.decision')"><p class="font-semibold">{{ $assessment->recommendation ? __('asm::asm.recommendation.'.$assessment->recommendation) : '' }}</p><p class="text-sm break-words">{{ $assessment->decision_note }}</p></x-ui.card>@endif
            @if ($canDecide)
                <x-ui.card :title="__('asm::asm.ui.decision')"><form method="POST" action="{{ route('asm.decide', $assessment) }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.select name="recommendation" :label="__('asm::asm.ui.recommendation')" :placeholder="__('asm::asm.ui.choose')">@foreach (['recommend', 'hold', 'not_recommend'] as $r)<option value="{{ $r }}">{{ __('asm::asm.recommendation.'.$r) }}</option>@endforeach</x-ui.select>
                    <x-ui.input name="note" :label="__('asm::asm.ui.reason')" :required="true" maxlength="500" />
                    <p class="text-sm text-muted">{{ __('asm::asm.ui.not_automatic') }}</p>
                    <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check-badge">{{ __('asm::asm.ui.finalise') }}</x-ui.button><x-ui.button type="submit" name="decision" value="return" variant="secondary">{{ __('asm::asm.ui.return') }}</x-ui.button></div></form></x-ui.card>
            @endif
            @if ($canReopen)
                <x-ui.modal-confirm id="reopen-assessment" :name="'#'.$assessment->id" :title="__('asm::asm.ui.reopen')" :impact="__('asm::asm.ui.reopen_impact')" :confirm-label="__('asm::asm.ui.reopen')" :action="route('asm.reopen', $assessment)" variant="primary" :fields="['key' => (string) Str::uuid()]">
                    <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="arrow-path">{{ __('asm::asm.ui.reopen') }}</x-ui.button></x-slot:trigger></x-ui.modal-confirm>
            @endif
        </div>
    </div>
</x-layouts.management>
