@php use Illuminate\Support\Str; @endphp
<x-layouts.employee :title="__('rei::rei.ui.create')">
    @include('rei::feedback')
    @if ($categories->isEmpty())
        <x-ui.card><x-ui.empty-state icon="receipt-percent" :title="__('rei::rei.ui.no_category_title')" :description="__('rei::rei.ui.no_category_body')" /></x-ui.card>
    @else
        <x-ui.card><form method="POST" action="{{ route('rei.mine.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            @include('rei::fields')
            <x-ui.button type="submit" icon="paper-airplane">{{ __('rei::rei.ui.submit') }}</x-ui.button></form></x-ui.card>
    @endif
</x-layouts.employee>
