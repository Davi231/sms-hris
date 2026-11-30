@php use Illuminate\Support\Str; $name = $live?->name ?? $open?->name ?? $position->code; $cur = $open ?? $live; @endphp
<x-layouts.management :title="$name" :breadcrumbs="[['label' => __('common.nav.management.people_organization')], ['label' => __('org::org.ui.title'), 'href' => route('org.index', ['tab' => 'positions'])], ['label' => $name]]">
    @include('org::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('org::org.ui.current')">
                <p class="text-sm"><code class="text-xs">{{ $position->code }}</code></p>
                @if ($live)
                    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-muted">{{ __('org::org.ui.name') }}</dt><dd class="font-semibold">{{ $live->name }}</dd></div>
                        <div><dt class="text-muted">{{ __('org::org.ui.unit') }}</dt><dd>{{ $names[$live->unit_id] ?? '–' }}</dd></div>
                        <div><dt class="text-muted">{{ __('org::org.ui.level') }}</dt><dd class="tabular-nums">{{ $live->level }}</dd></div>
                        <div><dt class="text-muted">{{ __('org::org.ui.state') }}</dt><dd>@include('org::status', ['status' => $live->is_active ? 'active' : 'inactive'])</dd></div>
                    </dl>
                @else
                    <p class="mt-2 text-sm text-muted">{{ __('org::org.ui.not_effective_yet') }}</p>
                @endif
            </x-ui.card>

            @if ($open)
                <x-ui.card :title="__('org::org.ui.open_change', ['n' => $open->version])">
                    <div class="flex flex-wrap items-center gap-2 text-sm">@include('org::status', ['status' => $open->status])<span>{{ $open->name }}</span><span class="text-muted tabular-nums">· {{ __('org::org.ui.effective_from') }} {{ \App\Support\Locale\DateText::date($open->effective_from) }}</span></div>
                    @if (in_array($open->status, ['draft', 'returned'], true) && $canSubmit)
                        <form method="POST" action="{{ route('org.submit', ['position', $open->id]) }}" class="mt-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.button type="submit" icon="paper-airplane">{{ __('org::org.ui.submit') }}</x-ui.button></form>
                    @elseif ($open->status === 'in_review')
                        <p class="mt-3 text-sm text-muted">{{ __('org::org.ui.awaiting') }}</p>
                    @endif
                </x-ui.card>
            @endif

            @if ($canUpdate && (! $open || $open->status !== 'in_review'))
                <x-ui.card :title="$open ? __('org::org.ui.edit_draft') : __('org::org.ui.new_version')">
                    <form method="POST" action="{{ route('org.positions.update', $position) }}" class="space-y-3">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($versions) }}">
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="name" :label="__('org::org.ui.name')" :value="old('name', $cur?->name)" :required="true" />
                        <x-ui.select name="unit_id" :label="__('org::org.ui.unit')" :required="true">
                            @foreach ($units as $u)<option value="{{ $u->unit_id }}" @selected((int) old('unit_id', $cur?->unit_id) === $u->unit_id)>{{ $u->name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="level" type="number" :label="__('org::org.ui.level')" :value="old('level', $cur?->level ?? 1)" :required="true" :hint="__('org::org.ui.level_hint')" />
                        <x-ui.select name="is_active" :label="__('org::org.ui.state')" :required="true">
                            <option value="1" @selected((string) old('is_active', ($cur?->is_active ?? true) ? '1' : '0') === '1')>{{ __('org::org.status.active') }}</option>
                            <option value="0" @selected((string) old('is_active', ($cur?->is_active ?? true) ? '1' : '0') === '0')>{{ __('org::org.status.inactive') }}</option>
                        </x-ui.select>
                        <x-ui.input name="effective_from" type="date" :label="__('org::org.ui.effective_from')" :value="old('effective_from', $open?->effective_from?->toDateString() ?? \App\Support\Time\BusinessDate::now()->addDay()->toDateString())" :required="true" />
                        <x-ui.input name="reason" :label="__('org::org.ui.reason')" :value="old('reason', $open?->change_reason)" />
                        <x-ui.button type="submit" icon="check">{{ __('org::org.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        </div>

        <x-ui.card :title="__('org::org.ui.history')" class="xl:self-start">
            @foreach ($versions as $v)
                <div class="border-b border-line py-3 first:pt-0 last:border-0 last:pb-0 text-sm">
                    <div class="flex flex-wrap items-center gap-2"><strong>{{ __('org::org.ui.version_n', ['n' => $v->version]) }}</strong>@include('org::status', ['status' => $v->status])</div>
                    <p class="mt-1 break-words">{{ $v->name }} · {{ $names[$v->unit_id] ?? '–' }} · {{ __('org::org.ui.level') }} {{ $v->level }} · {{ $v->is_active ? __('org::org.status.active') : __('org::org.status.inactive') }}</p>
                    <p class="text-xs text-muted tabular-nums">{{ __('org::org.ui.effective_from') }} {{ \App\Support\Locale\DateText::date($v->effective_from) }}</p>
                    @if ($v->change_reason)<p class="mt-1 break-words">{{ $v->change_reason }}</p>@endif
                </div>
            @endforeach
        </x-ui.card>
    </div>
</x-layouts.management>
