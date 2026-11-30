@php use App\Modules\Reimbursement\Models\ClaimCategory; use App\Support\Locale\DateText; use Illuminate\Support\Number; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('rei::rei.ui.categories')" :description="__('rei::rei.ui.categories_help')" :breadcrumbs="[['label' => __('rei::rei.ui.title'), 'href' => route('rei.index')], ['label' => __('rei::rei.ui.categories')]]">
    @include('rei::feedback')
    <div class="space-y-3">
        @foreach ($categories->push(new ClaimCategory(['status' => 'active'])) as $c)
            <x-ui.card><h2 class="mb-3 font-display text-base font-bold break-words">{{ $c->exists ? $c->code.' · '.$c->name : __('rei::rei.ui.new_category') }}</h2>
                <form method="POST" action="{{ $c->exists ? route('rei.categories.update', $c) : route('rei.categories.store') }}" class="grid gap-3 sm:grid-cols-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @if ($c->exists)<input type="hidden" name="version" value="{{ $c->record_version }}">@else<x-ui.input name="code" :label="__('rei::rei.ui.code')" :required="true" maxlength="30" />@endif
                    <x-ui.input name="name" :label="__('rei::rei.ui.name')" :value="$c->name" :required="true" maxlength="120" />
                    <x-ui.input name="limit_amount" :id="'limit-'.($c->id ?? 'new')" type="number" min="1" :label="__('rei::rei.ui.limit')" :value="$c->exists ? $c->limitOn($today) : null" />
                    <x-ui.input name="effective_from" :id="'from-'.($c->id ?? 'new')" type="date" :label="__('rei::rei.ui.effective_from')" :value="$today" />
                    <x-ui.select name="status" :label="__('rei::rei.ui.status')">@foreach (['active', 'inactive'] as $s)<option value="{{ $s }}" @selected($c->status === $s)>{{ __('rei::rei.category_status.'.$s) }}</option>@endforeach</x-ui.select>
                    <div class="self-end"><x-ui.button type="submit" variant="secondary" icon="check">{{ __('rei::rei.ui.save') }}</x-ui.button></div>
                </form>
                @if ($c->exists && $c->limits->isNotEmpty())<ul class="mt-3 text-sm text-muted tabular-nums">@foreach ($c->limits as $l)<li>{{ DateText::date($l->effective_from) }} · {{ $l->limit_amount === null ? __('rei::rei.ui.no_limit') : Number::currency($l->limit_amount, 'IDR', precision: 0) }}</li>@endforeach</ul>@endif
            </x-ui.card>
        @endforeach
    </div>
</x-layouts.management>
