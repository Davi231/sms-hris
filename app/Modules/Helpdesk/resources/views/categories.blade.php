@php use App\Modules\Helpdesk\Models\TicketCategory; use App\Modules\Helpdesk\TicketAccess; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('hlp::hlp.ui.categories')" :description="__('hlp::hlp.ui.categories_help')" :breadcrumbs="[['label' => __('hlp::hlp.ui.title'), 'href' => route('hlp.index')], ['label' => __('hlp::hlp.ui.categories')]]">
    @include('hlp::feedback')
    <div class="space-y-3">
        @foreach ($categories->push(new TicketCategory(['queue' => 'general', 'default_priority' => 'normal', 'status' => 'active'])) as $c)
            <x-ui.card>
                <h2 class="mb-3 font-display text-base font-bold break-words">{{ $c->exists ? $c->code.' · '.$c->name : __('hlp::hlp.ui.new_category') }}</h2>
                <form method="POST" action="{{ $c->exists ? route('hlp.categories.update', $c) : route('hlp.categories.store') }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @if ($c->exists)<input type="hidden" name="version" value="{{ $c->record_version }}">@else<x-ui.input name="code" :label="__('hlp::hlp.ui.code')" :required="true" maxlength="40" />@endif
                    <x-ui.input name="name" :label="__('hlp::hlp.ui.name')" :value="$c->name" :required="true" maxlength="120" />
                    <x-ui.select name="queue" :label="__('hlp::hlp.ui.queue')">@foreach (array_keys(TicketAccess::QUEUES) as $q)<option value="{{ $q }}" @selected($c->queue === $q)>{{ __('hlp::hlp.queue.'.$q) }}</option>@endforeach</x-ui.select>
                    <x-ui.select name="default_priority" :label="__('hlp::hlp.ui.priority')">@foreach (TicketCategory::PRIORITIES as $p)<option value="{{ $p }}" @selected($c->default_priority === $p)>{{ __('hlp::hlp.priority.'.$p) }}</option>@endforeach</x-ui.select>
                    <x-ui.input name="first_response_hours" type="number" min="1" :label="__('hlp::hlp.ui.response_hours')" :value="$c->first_response_hours" />
                    <x-ui.input name="resolve_hours" type="number" min="1" :label="__('hlp::hlp.ui.resolve_hours')" :value="$c->resolve_hours" />
                    <x-ui.select name="status" :label="__('hlp::hlp.ui.status')">@foreach (['active', 'inactive'] as $s)<option value="{{ $s }}" @selected($c->status === $s)>{{ __('hlp::hlp.category_status.'.$s) }}</option>@endforeach</x-ui.select>
                    <div class="self-end"><x-ui.button type="submit" variant="secondary" icon="check">{{ __('hlp::hlp.ui.save') }}</x-ui.button></div>
                </form>
            </x-ui.card>
        @endforeach
    </div>
</x-layouts.management>
