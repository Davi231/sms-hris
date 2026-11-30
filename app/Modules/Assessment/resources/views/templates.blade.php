@php use Illuminate\Support\Str; $area = 'w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm'; @endphp
<x-layouts.management :title="__('asm::asm.ui.templates')" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('asm::asm.ui.templates')]]">
    @include('asm::feedback')
    <div class="space-y-3">
        @foreach ($templates as $t)
            @php $lines = $t->criteria()->get()->map(fn ($c) => $c->name.' | '.$c->weight.' | '.$c->max_score)->implode("\n"); @endphp
            <x-ui.card :title="$t->code.' · '.$t->name.' (v'.$t->current_version.')'">
                <pre class="mb-2 whitespace-pre-wrap text-sm text-muted break-words">{{ $lines }}</pre>
                @if ($t->status === 'active' && $canUpdate)
                    <details><summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-royal">{{ __('asm::asm.ui.new_version') }}</summary>
                        <form method="POST" action="{{ route('asm.templates.update', $t) }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.input name="name" id="name-{{ $t->id }}" :label="__('asm::asm.ui.name')" :value="$t->name" :required="true" />
                            <x-ui.field :label="__('asm::asm.ui.criteria_hint')" id="criteria-{{ $t->id }}"><textarea id="criteria-{{ $t->id }}" name="criteria" rows="5" required class="{{ $area }}">{{ $lines }}</textarea></x-ui.field>
                            <x-ui.button type="submit" variant="secondary" icon="check">{{ __('asm::asm.ui.save') }}</x-ui.button></form></details>
                    <form method="POST" action="{{ route('asm.templates.retire', $t) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" variant="secondary" size="sm" icon="archive-box">{{ __('asm::asm.ui.retire') }}</x-ui.button></form>
                @elseif ($t->status !== 'active')<p class="text-sm font-semibold">{{ __('asm::asm.ui.retired') }}</p>@endif
            </x-ui.card>
        @endforeach
        @if ($canCreate)
            <x-ui.card :title="__('asm::asm.ui.new_template')"><form method="POST" action="{{ route('asm.templates.store') }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="code" :label="__('asm::asm.ui.code')" :value="old('code')" :required="true" /><x-ui.input name="name" :label="__('asm::asm.ui.name')" :value="old('name')" :required="true" />
                <x-ui.field :label="__('asm::asm.ui.criteria_hint')" id="criteria" :error="$errors->first('criteria') ?: null"><textarea id="criteria" name="criteria" rows="5" required class="{{ $area }}">{{ old('criteria') }}</textarea></x-ui.field>
                <x-ui.button type="submit" icon="plus">{{ __('asm::asm.ui.create') }}</x-ui.button></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
