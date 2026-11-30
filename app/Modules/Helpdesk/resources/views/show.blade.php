@php $area = 'w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm'; @endphp
@php use App\Modules\Helpdesk\Models\TicketCategory; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$ticket->number" :description="$ticket->subject" :breadcrumbs="[['label' => __('hlp::hlp.ui.title'), 'href' => route('hlp.index')], ['label' => $ticket->number]]">
    @include('hlp::feedback')
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @include('hlp::thread', ['attachmentRoute' => 'hlp.attachment'])
            @if ($canReply)
                <x-ui.card><form method="POST" action="{{ route('hlp.reply', $ticket) }}" enctype="multipart/form-data" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.field :label="__('hlp::hlp.ui.reply')" id="message" :required="true" :error="$errors->first('message') ?: null"><textarea id="message" name="message" rows="4" maxlength="5000" required class="{{ $area }}">{{ old('message') }}</textarea></x-ui.field>
                    <x-ui.input name="attachment" type="file" :label="__('hlp::hlp.ui.attachment')" accept=".pdf,.jpg,.jpeg,.png" />
                    <x-ui.checkbox name="need_info" value="1" :label="__('hlp::hlp.ui.need_info')" />
                    <x-ui.button type="submit" icon="paper-airplane">{{ __('hlp::hlp.ui.send') }}</x-ui.button></form></x-ui.card>
            @endif
        </div>
        <div class="space-y-3">
            <x-ui.card><dl class="space-y-2 text-sm">
                <div>@include('hlp::status', ['status' => $ticket->status]) @if ($ticket->isOverdue())<x-ui.status-chip status="rejected" :label="__('hlp::hlp.ui.overdue')" />@endif @if ($ticket->escalated_at)<x-ui.status-chip status="pending" :label="__('hlp::hlp.ui.escalated')" />@endif</div>
                @foreach ([['category', $ticket->category->name], ['queue', __('hlp::hlp.queue.'.$ticket->queue)], ['requester', $ticket->employee->full_name], ['priority', __('hlp::hlp.priority.'.$ticket->priority)],
                    ['assignee', $ticket->assignee?->name ?? __('hlp::hlp.ui.unassigned')], ['response_due', $ticket->first_response_due_at ? DateText::dateTime($ticket->first_response_due_at) : __('hlp::hlp.ui.no_sla')],
                    ['resolve_due', $ticket->resolve_due_at ? DateText::dateTime($ticket->resolve_due_at) : __('hlp::hlp.ui.no_sla')]] as [$label, $value])
                    <div><dt class="text-muted">{{ __('hlp::hlp.ui.'.$label) }}</dt><dd class="font-semibold break-words">{{ $value }}</dd></div>
                @endforeach
                @if ($ticket->resolution)<div><dt class="text-muted">{{ __('hlp::hlp.ui.resolution') }}</dt><dd class="whitespace-pre-line break-words">{{ $ticket->resolution }}</dd></div>@endif
            </dl></x-ui.card>
            @if ($canAssign)
                <x-ui.card><form method="POST" action="{{ route('hlp.assign', $ticket) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.select name="assignee_id" :label="__('hlp::hlp.ui.assignee')" :required="true">@foreach ($assignees as $u)<option value="{{ $u->id }}" @selected($ticket->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach</x-ui.select>
                    <x-ui.select name="priority" :label="__('hlp::hlp.ui.priority')" :required="true">@foreach (TicketCategory::PRIORITIES as $p)<option value="{{ $p }}" @selected($ticket->priority === $p)>{{ __('hlp::hlp.priority.'.$p) }}</option>@endforeach</x-ui.select>
                    <x-ui.button type="submit" variant="secondary" icon="user-plus">{{ __('hlp::hlp.ui.assign') }}</x-ui.button></form></x-ui.card>
            @endif
            @foreach ($steps as $step)
                <x-ui.card><form method="POST" action="{{ route('hlp.step', [$ticket, $step]) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.input name="reason" :label="__('hlp::hlp.reason.'.$step)" :required="$step !== 'close'" maxlength="2000" />
                    <x-ui.button type="submit" :variant="$step === 'resolve' ? 'primary' : 'secondary'">{{ __('hlp::hlp.step.'.$step) }}</x-ui.button></form></x-ui.card>
            @endforeach
        </div>
    </div>
</x-layouts.management>
