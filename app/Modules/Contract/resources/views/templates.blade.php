@php use App\Modules\Contract\MergeData; use App\Modules\Contract\Models\ContractTemplate; use Illuminate\Support\Str; use Illuminate\Support\Facades\Gate;
    $area = 'w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm'; @endphp
<x-layouts.management :title="__('ctr::ctr.ui.templates')" :description="__('ctr::ctr.ui.placeholders', ['list' => implode(', ', MergeData::KEYS)])" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('ctr::ctr.ui.title'), 'href' => route('ctr.index')]]">
    @include('ctr::feedback')
    <div class="space-y-3">
        @foreach ($templates as $t)
            @php $latest = $t->versions->first(); @endphp
            <x-ui.card :title="$t->code.' · '.$t->name.' ('.strtoupper($t->type).')'">
                <p class="mb-2 text-sm">{{ __('ctr::ctr.ui.version', ['number' => $latest->version]) }} · <strong>{{ __('ctr::ctr.status.'.$latest->status()) }}</strong></p>
                <div class="mb-2 max-h-48 overflow-y-auto whitespace-pre-wrap rounded-control border border-line p-3 text-sm break-words">{{ $latest->body }}</div>
                @if ($canUpdate && $latest->status() !== 'in_review')<details><summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-royal">{{ __('ctr::ctr.ui.edit_body') }}</summary>
                    <form method="POST" action="{{ route('ctr.templates.update', $t) }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><textarea name="body" rows="10" required class="{{ $area }}" aria-label="{{ __('ctr::ctr.ui.body') }}">{{ $latest->body }}</textarea><x-ui.button type="submit" variant="secondary" icon="check">{{ __('ctr::ctr.ui.save') }}</x-ui.button></form></details>@endif
                @if ($canSubmit && in_array($latest->status(), ['draft', 'returned']))<form method="POST" action="{{ route('ctr.versions.submit', $latest) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" size="sm" icon="paper-airplane">{{ __('ctr::ctr.ui.submit_template') }}</x-ui.button></form>@endif
                @if ($latest->status() === 'in_review' && Gate::forUser($user)->allows('CTR.approve', $latest))<form method="POST" action="{{ route('ctr.versions.decide', $latest) }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.input name="reason" id="reason-{{ $latest->id }}" :label="__('ctr::ctr.ui.note')" />
                    <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check-badge">{{ __('ctr::ctr.ui.approve_template') }}</x-ui.button><x-ui.button type="submit" name="decision" value="return" variant="secondary">{{ __('ctr::ctr.ui.return') }}</x-ui.button></div></form>@endif
            </x-ui.card>
        @endforeach
        @if ($canCreate)<x-ui.card :title="__('ctr::ctr.ui.new_template')"><form method="POST" action="{{ route('ctr.templates.store') }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="code" :label="__('ctr::ctr.ui.code')" :value="old('code')" :required="true" /><x-ui.input name="name" :label="__('ctr::ctr.ui.name')" :value="old('name')" :required="true" />
            <x-ui.select name="type" :label="__('ctr::ctr.ui.type')">@foreach (ContractTemplate::TYPES as $type)<option value="{{ $type }}">{{ __('ctr::ctr.type.'.$type) }}</option>@endforeach</x-ui.select>
            <x-ui.field :label="__('ctr::ctr.ui.body')" id="body" :error="$errors->first('body') ?: null"><textarea id="body" name="body" rows="10" required class="{{ $area }}">{{ old('body') }}</textarea></x-ui.field>
            <x-ui.button type="submit" icon="plus">{{ __('ctr::ctr.ui.create') }}</x-ui.button></form></x-ui.card>@endif
    </div>
</x-layouts.management>
