@php use App\Support\Locale\DateText; @endphp
<ol class="space-y-3">
    @foreach ($ticket->messages as $m)
        <li class="rounded-card p-4 text-sm shadow-soft {{ $m->from_agent ? 'bg-light' : 'bg-white' }}">
            <p class="flex flex-wrap justify-between gap-2 font-semibold"><span class="break-words">{{ $m->author->name }} · {{ __('hlp::hlp.ui.'.($m->from_agent ? 'by_agent' : 'by_employee')) }}</span><span class="text-xs font-normal text-muted tabular-nums">{{ DateText::dateTime($m->created_at) }}</span></p>
            <p class="mt-1 whitespace-pre-line break-words">{{ $m->body }}</p>
            @if ($m->attachment_path)<a href="{{ route($attachmentRoute, [$ticket, $m]) }}" class="mt-2 inline-flex min-h-11 items-center gap-2 font-semibold text-royal break-all"><x-ui.icon name="paper-clip" class="size-5 shrink-0" />{{ $m->attachment_name }}</a>@endif
        </li>
    @endforeach
</ol>
<details class="mt-3 rounded-card bg-white p-4 text-sm shadow-soft">
    <summary class="min-h-11 cursor-pointer font-semibold">{{ __('hlp::hlp.ui.history') }}</summary>
    <ul class="mt-2 space-y-1">
        @foreach ($ticket->events as $e)
            <li class="break-words"><span class="tabular-nums text-muted">{{ DateText::dateTime($e->created_at) }}</span> · {{ __('hlp::hlp.event.'.$e->action) }} · {{ __('hlp::hlp.status.'.$e->to_status) }}@if ($e->reason) — {{ $e->reason }}@endif</li>
        @endforeach
    </ul>
</details>
