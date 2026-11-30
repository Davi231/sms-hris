@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('cpt::cpt.ui.inbox')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('cpt::cpt.ui.inbox'), 'href' => route('cpt.inbox')]]">
    @include('cpt::feedback')
    <div class="space-y-3">
        @forelse ($rows as $item)
            <x-ui.card><div class="text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $item->project->name }}</h2>@include('cpt::status', ['status' => $item->status])</div>
                <p class="text-muted break-words">{{ $item->site?->name ?? __('cpt::cpt.ui.all_sites') }} · {{ $item->author->name }} · {{ DateText::date($item->created_at) }}@if ($item->rating) · {{ __('cpt::cpt.ui.rating') }} {{ $item->rating }}/5 @endif</p>
                <p class="mt-2 break-words">{{ $item->message }}</p>@if ($item->response)<p class="mt-2 break-words text-muted">{{ __('cpt::cpt.ui.response') }}: {{ $item->response }}</p>@endif</div>
                @if ($canRespond($item))
                    <form method="POST" action="{{ route('cpt.respond', $item) }}" class="mt-3 flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><div class="min-w-48 flex-1"><x-ui.input name="response" :id="'response-'.$item->id" :label="__('cpt::cpt.ui.response')" :required="true" maxlength="2000" /></div><x-ui.button type="submit" variant="secondary">{{ __('cpt::cpt.ui.send') }}</x-ui.button></form>
                @endif
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="chat-bubble-left-right" :title="__('cpt::cpt.ui.no_feedback_title')" :description="__('cpt::cpt.ui.no_feedback_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
    </div>
</x-layouts.management>
