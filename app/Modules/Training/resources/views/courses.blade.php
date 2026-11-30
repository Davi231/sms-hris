@php use App\Modules\Training\Models\Course; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('trn::trn.ui.courses')" :breadcrumbs="[['label' => __('trn::trn.ui.title'), 'href' => route('trn.index')], ['label' => __('trn::trn.ui.courses')]]">
    @include('trn::feedback')
    <div class="space-y-3">
        @foreach ($courses->push(new Course(['status' => 'active'])) as $c)
            <x-ui.card><h2 class="mb-3 font-display text-base font-bold break-words">{{ $c->exists ? $c->code.' · '.$c->name : __('trn::trn.ui.new_course') }}</h2>
                <form method="POST" action="{{ $c->exists ? route('trn.courses.update', $c) : route('trn.courses.store') }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @if ($c->exists)<input type="hidden" name="version" value="{{ $c->record_version }}">@else<x-ui.input name="code" :label="__('trn::trn.ui.code')" :required="true" maxlength="30" />@endif
                    <x-ui.input name="name" :label="__('trn::trn.ui.name')" :value="$c->name" :required="true" maxlength="150" /><x-ui.input name="provider" :label="__('trn::trn.ui.provider')" :value="$c->provider" :required="true" maxlength="150" />
                    <x-ui.input name="valid_months" type="number" min="1" :label="__('trn::trn.ui.valid_months')" :value="$c->valid_months" />
                    <x-ui.select name="position_id" :label="__('trn::trn.ui.position')" :placeholder="__('trn::trn.ui.no_position')">@foreach ($positions as $id => $label)<option value="{{ $id }}" @selected($c->position_id === $id)>{{ $label }}</option>@endforeach</x-ui.select>
                    <x-ui.select name="status" :label="__('trn::trn.ui.status')">@foreach (['active', 'inactive'] as $s)<option value="{{ $s }}" @selected($c->status === $s)>{{ __('trn::trn.course_status.'.$s) }}</option>@endforeach</x-ui.select>
                    <div><x-ui.button type="submit" variant="secondary" icon="check">{{ __('trn::trn.ui.save') }}</x-ui.button></div></form></x-ui.card>
        @endforeach
    </div>
</x-layouts.management>
