@php
    use Illuminate\Support\HtmlString;
    use Illuminate\Support\Facades\Blade;
    use App\Support\Scope\Access;
    use Illuminate\Support\Str;

    $tone = ['queued' => 'new', 'retry' => 'pending', 'failed' => 'rejected', 'delivered' => 'approved', 'dead_letter' => 'rejected'];
    $columns = [
        ['key' => 'time', 'label' => __('ntf::ntf.ui.time'), 'render' => fn ($d) => \App\Support\Locale\DateText::dateTime($d->created_at)],
        ['key' => 'event', 'label' => __('ntf::ntf.ui.event'), 'render' => fn ($d) => new HtmlString('<code class="text-xs">'.e($d->message->event_key).'</code>')],
        ['key' => 'recipient', 'label' => __('ntf::ntf.ui.recipient'), 'render' => fn ($d) => $d->message->recipient?->name],
        ['key' => 'channel', 'label' => __('ntf::ntf.ui.channel'), 'render' => fn ($d) => $d->channel],
        ['key' => 'status', 'label' => __('ntf::ntf.ui.status'), 'render' => fn ($d) => new HtmlString(Blade::render('<x-ui.status-chip :status="$s" :label="$l" />', ['s' => $tone[$d->status] ?? 'new', 'l' => __('ntf::ntf.status.'.$d->status)]))],
        ['key' => 'attempts', 'label' => __('ntf::ntf.ui.attempts'), 'render' => fn ($d) => (string) $d->attempts],
        ['key' => 'error', 'label' => __('ntf::ntf.ui.error'), 'render' => fn ($d) => $d->last_error ? new HtmlString('<span class="text-xs text-danger">'.e($d->last_error).'</span>') : null],
        ['key' => 'actions', 'label' => __('ntf::ntf.ui.actions'), 'render' => fn ($d) => in_array($d->status, ['dead_letter', 'failed', 'retry'], true) && Access::allows('NTF.retry')
            ? new HtmlString('<form method="POST" action="'.e(route('ntf.retry', $d)).'">'.csrf_field().'<input type="hidden" name="key" value="'.e((string) Str::uuid()).'">'
                .Blade::render('<x-ui.button type="submit" variant="secondary" size="sm" icon="arrow-path">{{ $l }}</x-ui.button>', ['l' => __('ntf::ntf.ui.retry')]).'</form>')
            : null],
    ];
@endphp

<x-layouts.management :title="__('ntf::ntf.ui.log_title')" :description="__('ntf::ntf.ui.log_description')"
                      :breadcrumbs="[['label' => __('common.settings.title')], ['label' => __('common.settings.notifications')]]">
    <x-nav.settings />
    @if (session('feedback'))
        <x-ui.alert :variant="session('feedback.type') === 'success' ? 'success' : (session('feedback.type') === 'error' ? 'error' : 'info')" class="mb-4" :reference="session('feedback.id')">{{ session('feedback.message') }}</x-ui.alert>
    @endif

    <x-ui.data-table :caption="__('ntf::ntf.ui.log_title')" :columns="$columns" :rows="$rows" :searchable="false" :active-filters="$status !== '' ? 1 : 0">
        <x-slot:filters>
            <div class="w-48">
                <x-ui.select name="status" :label="__('ntf::ntf.ui.status')" :placeholder="__('ntf::ntf.ui.all')">
                    @foreach (['queued', 'retry', 'delivered', 'failed', 'dead_letter'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('ntf::ntf.status.'.$s) }}</option>@endforeach
                </x-ui.select>
            </div>
        </x-slot:filters>
    </x-ui.data-table>
</x-layouts.management>
