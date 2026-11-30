@php $area = 'w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm'; @endphp
@php use Illuminate\Support\Str; @endphp
<x-layouts.employee :title="__('hlp::hlp.ui.create')">
    @include('hlp::feedback')
    @if ($categories->isEmpty())
        <x-ui.card><x-ui.empty-state icon="lifebuoy" :title="__('hlp::hlp.ui.no_category_title')" :description="__('hlp::hlp.ui.no_category_body')" /></x-ui.card>
    @else
        <x-ui.card><form method="POST" action="{{ route('hlp.mine.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.select name="category_id" :label="__('hlp::hlp.ui.category')" :required="true">@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((int) old('category_id') === $c->id)>{{ $c->name }}</option>@endforeach</x-ui.select>
            <x-ui.input name="subject" :label="__('hlp::hlp.ui.subject')" :value="old('subject')" :required="true" maxlength="150" />
            <x-ui.field :label="__('hlp::hlp.ui.message')" id="message" :required="true" :error="$errors->first('message') ?: null"><textarea id="message" name="message" rows="5" maxlength="5000" required class="{{ $area }}">{{ old('message') }}</textarea></x-ui.field>
            <x-ui.input name="attachment" type="file" :label="__('hlp::hlp.ui.attachment')" accept=".pdf,.jpg,.jpeg,.png" />
            <x-ui.button type="submit" icon="paper-airplane">{{ __('hlp::hlp.ui.send') }}</x-ui.button></form></x-ui.card>
    @endif
</x-layouts.employee>
