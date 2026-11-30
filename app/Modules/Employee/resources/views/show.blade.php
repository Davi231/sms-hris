@php
    use Illuminate\Support\Str;
    $layout = $own ? (app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest') : 'management';
    $tabs = ['profile' => 'emp::emp.ui.tab_profile', 'bank' => 'emp::emp.ui.tab_bank', 'documents' => 'emp::emp.ui.tab_documents', 'history' => 'emp::emp.ui.tab_history'] + array_map(fn (array $p) => $p['label'], $panels);
    $route = fn (string $t) => $own ? route('emp.me', ['tab' => $t]) : route('emp.show', [$employee, 'tab' => $t]);
    $unitName = $current ? ($allUnits->get($current->unit_id)?->name ?? '–') : '–';
    $positionName = $current ? ($allPositions->get($current->position_id)?->name ?? '–') : '–';
    $editable = in_array($employee->status, ['draft', 'validated', 'active'], true);
    $identityDirect = in_array($employee->status, ['draft', 'validated'], true);
    $dash = '–';
@endphp
<x-dynamic-component :component="'layouts.'.$layout" :title="$employee->full_name" :description="$own ? null : $employee->employee_number"
                     :breadcrumbs="$own ? [] : [['label' => __('common.nav.management.people_organization')], ['label' => __('emp::emp.ui.title'), 'href' => route('emp.index')], ['label' => $employee->full_name]]">
    <div class="{{ $own ? 'mx-auto max-w-xl' : '' }} space-y-4">
        @unless ($own)<x-nav.people />@endunless
        @include('emp::partials_feedback')

        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        @include('emp::status', ['status' => $employee->status])
                    </div>
                    <p class="mt-1 text-sm text-muted"><code class="text-xs">{{ $employee->employee_number }}</code> · {{ $positionName }} · {{ $unitName }}</p>
                </div>
                @if ($can['update'])
                    <div class="flex flex-wrap gap-2">
                        @if ($employee->status === 'draft')
                            <form method="POST" action="{{ route('emp.validate', $employee) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="check-circle">{{ __('emp::emp.ui.validate') }}</x-ui.button></form>
                        @elseif ($employee->status === 'validated')
                            <form method="POST" action="{{ route('emp.activate', $employee) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="check">{{ __('emp::emp.ui.activate') }}</x-ui.button></form>
                        @elseif ($employee->status === 'active')
                            <x-ui.modal-confirm id="emp-deactivate" :name="$employee->full_name.' · '.$employee->employee_number" :title="__('emp::emp.ui.deactivate_title')" :impact="__('emp::emp.ui.deactivate_impact')" :confirm-label="__('emp::emp.ui.deactivate')"
                                                :action="route('emp.deactivate', $employee)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="no-symbol">{{ __('emp::emp.ui.deactivate') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                @endif
            </div>
        </x-ui.card>

        <nav aria-label="{{ $employee->full_name }}" class="flex gap-4 overflow-x-auto border-b border-line">
            @foreach ($tabs as $key => $label)
                <a href="{{ $route($key) }}" @if ($tab === $key) aria-current="page" @endif
                   @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $tab === $key, 'border-transparent text-muted hover:text-navy' => $tab !== $key])>{{ __($label) }}</a>
            @endforeach
        </nav>

        @if ($tab === 'profile')
            <x-ui.card :title="__('emp::emp.ui.biodata')">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">{{ __('emp::emp.fields.nik') }}</dt>
                        <dd class="flex flex-wrap items-center gap-2"><span class="tabular-nums">{{ $employee->nik_masked ?? $dash }}</span>
                            @if ($can['nik'] && $employee->nik_masked)
                                <form method="POST" action="{{ route('emp.reveal', [$employee, 'nik']) }}">@csrf<x-ui.button type="submit" variant="secondary" size="sm" icon="eye">{{ __('emp::emp.ui.reveal') }}</x-ui.button></form>
                            @endif</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.fields.birth_date') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::date($employee->birth_date) ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.fields.birth_place') }}</dt><dd>{{ $employee->birth_place ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.fields.gender') }}</dt><dd>{{ $employee->gender ? __('emp::emp.gender.'.$employee->gender) : $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.fields.join_date') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::date($employee->join_date) ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.fields.phone') }}</dt><dd class="break-words">{{ $employee->phone ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.fields.personal_email') }}</dt><dd class="break-all">{{ $employee->personal_email ?? $dash }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-muted">{{ __('emp::emp.fields.address') }}</dt><dd class="break-words">{{ $employee->address ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.fields.emergency') }}</dt><dd class="break-words">{{ $employee->emergency_name ?? $dash }}@if ($employee->emergency_relation) ({{ $employee->emergency_relation }})@endif · {{ $employee->emergency_phone ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('emp::emp.ui.account') }}</dt><dd class="break-all">{{ $employee->user?->email ?? __('emp::emp.ui.no_account') }}</dd></div>
                </dl>
            </x-ui.card>

            @if ($editable && ($can['update'] || ($own && $can['submit'])))
                <x-ui.card :title="__('emp::emp.ui.edit_profile')">
                    <form method="POST" action="{{ route('emp.profile', $employee) }}" class="grid gap-3 sm:grid-cols-2">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($employee) }}">
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">@if ($own)<input type="hidden" name="own" value="1">@endif
                        @if ($identityDirect && ! $own)
                            <x-ui.input name="full_name" :label="__('emp::emp.fields.full_name')" :value="old('full_name', $employee->full_name)" />
                            <x-ui.input name="nik" :label="__('emp::emp.fields.nik')" :value="old('nik')" inputmode="numeric" :hint="__('emp::emp.ui.nik_replace_hint')" />
                            <x-ui.input name="birth_date" type="date" :label="__('emp::emp.fields.birth_date')" :value="old('birth_date', $employee->birth_date?->toDateString())" />
                            <x-ui.input name="join_date" type="date" :label="__('emp::emp.fields.join_date')" :value="old('join_date', $employee->join_date?->toDateString())" />
                        @endif
                        <x-ui.input name="phone" :label="__('emp::emp.fields.phone')" :value="old('phone', $employee->phone)" />
                        <x-ui.input name="personal_email" type="email" :label="__('emp::emp.fields.personal_email')" :value="old('personal_email', $employee->personal_email)" />
                        <div class="sm:col-span-2"><x-ui.input name="address" :label="__('emp::emp.fields.address')" :value="old('address', $employee->address)" /></div>
                        <x-ui.input name="emergency_name" :label="__('emp::emp.fields.emergency_name')" :value="old('emergency_name', $employee->emergency_name)" />
                        <x-ui.input name="emergency_relation" :label="__('emp::emp.fields.emergency_relation')" :value="old('emergency_relation', $employee->emergency_relation)" />
                        <x-ui.input name="emergency_phone" :label="__('emp::emp.fields.emergency_phone')" :value="old('emergency_phone', $employee->emergency_phone)" />
                        <div class="sm:col-span-2"><x-ui.button type="submit" icon="check">{{ __('emp::emp.ui.save') }}</x-ui.button></div>
                    </form>
                </x-ui.card>
            @endif

            @if ($employee->status === 'active' && $can['submit'])
                <x-ui.card :title="__('emp::emp.ui.request_identity')">
                    @if ($pending->has('identity'))
                        <x-ui.alert variant="info">{{ __('emp::emp.ui.change_pending') }}</x-ui.alert>
                    @else
                        <p class="mb-3 text-sm text-muted">{{ __('emp::emp.ui.identity_note', ['fields' => collect($sensitive)->map(fn ($f) => __('emp::emp.fields.'.$f))->implode(', ')]) }}</p>
                        <form method="POST" action="{{ route('emp.changes.store', $employee) }}" class="grid gap-3 sm:grid-cols-2">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="kind" value="identity">@if ($own)<input type="hidden" name="own" value="1">@endif
                            @if (in_array('full_name', $sensitive, true))<x-ui.input name="full_name" :label="__('emp::emp.fields.full_name')" />@endif
                            @if (in_array('nik', $sensitive, true))<x-ui.input name="nik" :label="__('emp::emp.fields.nik')" inputmode="numeric" />@endif
                            @if (in_array('birth_date', $sensitive, true))<x-ui.input name="birth_date" type="date" :label="__('emp::emp.fields.birth_date')" />@endif
                            @if (in_array('birth_place', $sensitive, true))<x-ui.input name="birth_place" :label="__('emp::emp.fields.birth_place')" />@endif
                            @if (in_array('gender', $sensitive, true))
                                <x-ui.select name="gender" :label="__('emp::emp.fields.gender')" :placeholder="'—'"><option value="male">{{ __('emp::emp.gender.male') }}</option><option value="female">{{ __('emp::emp.gender.female') }}</option></x-ui.select>
                            @endif
                            <div class="sm:col-span-2"><x-ui.input name="reason" :label="__('emp::emp.ui.reason')" /></div>
                            <div class="sm:col-span-2"><x-ui.button type="submit" icon="paper-airplane">{{ __('emp::emp.ui.submit_change') }}</x-ui.button></div>
                        </form>
                    @endif
                </x-ui.card>
            @endif

            <x-ui.card :title="__('emp::emp.ui.employment')">
                @foreach ($employee->employments as $en)
                    <p class="border-b border-line py-2 text-sm first:pt-0 last:border-0">{{ $allPositions->get($en->position_id)?->name ?? $dash }} · {{ $allUnits->get($en->unit_id)?->name ?? $dash }}
                        <span class="text-xs text-muted tabular-nums">· {{ __('emp::emp.ui.from') }} {{ \App\Support\Locale\DateText::date($en->effective_from) }}@if ($current && $current->id === $en->id) · {{ __('emp::emp.ui.current') }}@endif</span></p>
                @endforeach
                @if ($can['update'] && $editable)
                    <form method="POST" action="{{ route('emp.employment', $employee) }}" class="mt-3 grid gap-3 sm:grid-cols-2 border-t border-line pt-3">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($employee->employments) }}">
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.select name="unit_id" :label="__('emp::emp.ui.unit')" :required="true">@foreach ($units as $u)<option value="{{ $u->unit_id }}">{{ $u->name }}</option>@endforeach</x-ui.select>
                        <x-ui.select name="position_id" :label="__('emp::emp.ui.position')" :required="true" :hint="__('emp::emp.ui.position_hint')">@foreach ($positions as $p)<option value="{{ $p->position_id }}">{{ $p->name }} · {{ $allUnits->get($p->unit_id)?->name }}</option>@endforeach</x-ui.select>
                        <x-ui.input name="effective_from" type="date" :label="__('emp::emp.ui.effective_from')" :value="\App\Support\Time\BusinessDate::now()->addDay()->toDateString()" :required="true" />
                        <x-ui.input name="reason" :label="__('emp::emp.ui.reason')" />
                        <div class="sm:col-span-2"><x-ui.button type="submit" variant="secondary" icon="arrows-right-left">{{ __('emp::emp.ui.change_employment') }}</x-ui.button></div>
                    </form>
                @endif
            </x-ui.card>

            @if ($can['update'] && $employee->user_id === null && $employee->status !== 'inactive')
                <x-ui.card :title="__('emp::emp.ui.link_account')">
                    <form method="POST" action="{{ route('emp.account', $employee) }}" class="flex flex-wrap items-end gap-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <div class="min-w-56 flex-1"><x-ui.input name="email" type="email" :label="__('emp::emp.ui.account_email')" :hint="__('emp::emp.ui.account_hint')" :required="true" /></div>
                        <x-ui.button type="submit" variant="secondary" icon="link">{{ __('emp::emp.ui.link') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        @elseif ($tab === 'bank')
            <x-ui.card :title="__('emp::emp.ui.bank_current')">
                @if ($bank)
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-muted">{{ __('emp::emp.ui.bank_name') }}</dt><dd class="font-semibold">{{ $bank->bank_name }}</dd></div>
                        <div><dt class="text-muted">{{ __('emp::emp.ui.account_number') }}</dt>
                            <dd class="flex flex-wrap items-center gap-2"><span class="tabular-nums">{{ $bank->account_masked }}</span>
                                @if ($can['bank'])<form method="POST" action="{{ route('emp.reveal', [$employee, 'bank_account']) }}">@csrf<x-ui.button type="submit" variant="secondary" size="sm" icon="eye">{{ __('emp::emp.ui.reveal') }}</x-ui.button></form>@endif</dd></div>
                        <div><dt class="text-muted">{{ __('emp::emp.ui.account_holder') }}</dt><dd>{{ $bank->account_holder }}</dd></div>
                        <div><dt class="text-muted">{{ __('emp::emp.ui.from') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::date($bank->effective_from) }}</dd></div>
                    </dl>
                @else
                    <p class="text-sm text-muted">{{ __('emp::emp.ui.no_bank') }}</p>
                @endif
                <p class="mt-3 text-xs text-muted">{{ __('emp::emp.ui.bank_note') }}</p>
            </x-ui.card>
            @if ($can['submit'] && $employee->status !== 'inactive')
                <x-ui.card :title="__('emp::emp.ui.request_bank')">
                    @if ($pending->has('bank'))
                        <x-ui.alert variant="info">{{ __('emp::emp.ui.change_pending') }}</x-ui.alert>
                    @else
                        <form method="POST" action="{{ route('emp.changes.store', $employee) }}" class="grid gap-3 sm:grid-cols-2">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="kind" value="bank">@if ($own)<input type="hidden" name="own" value="1">@endif
                            <x-ui.input name="bank_name" :label="__('emp::emp.ui.bank_name')" :required="true" />
                            <x-ui.input name="account_number" :label="__('emp::emp.ui.account_number')" inputmode="numeric" :required="true" />
                            <x-ui.input name="account_holder" :label="__('emp::emp.ui.account_holder')" :required="true" />
                            <x-ui.input name="reason" :label="__('emp::emp.ui.reason')" />
                            <div class="sm:col-span-2"><x-ui.button type="submit" icon="paper-airplane">{{ __('emp::emp.ui.submit_change') }}</x-ui.button></div>
                        </form>
                    @endif
                </x-ui.card>
            @endif
            @if ($employee->bankAccounts->count() > 1)
                <x-ui.card :title="__('emp::emp.ui.bank_history')">
                    @foreach ($employee->bankAccounts as $b)<p class="border-b border-line py-2 text-sm last:border-0">{{ $b->bank_name }} · <span class="tabular-nums">{{ $b->account_masked }}</span> <span class="text-xs text-muted tabular-nums">· {{ \App\Support\Locale\DateText::date($b->effective_from) }}</span></p>@endforeach
                </x-ui.card>
            @endif
        @elseif ($tab === 'documents')
            <x-ui.card :title="__('emp::emp.ui.tab_documents')">
                @if (! $can['docView'])
                    <p class="text-sm text-muted">{{ __('emp::emp.ui.no_doc_access') }}</p>
                @else
                    @forelse ($documents as $d)
                        <div class="flex items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                            <span class="min-w-0 break-words"><strong>{{ $d->title }}</strong> <span class="text-muted">· {{ __('doc::doc.categories.'.$d->category) }}</span></span>
                            <x-ui.button :href="route('documents.show', $d)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('emp::emp.ui.open') }}</x-ui.button>
                        </div>
                    @empty
                        <x-ui.empty-state icon="document" :title="__('emp::emp.ui.no_documents_title')" :description="__('emp::emp.ui.no_documents_body')" />
                    @endforelse
                @endif
            </x-ui.card>
            @if ($can['docView'] && $can['docCreate'] && ! $own)
                <x-ui.card :title="__('emp::emp.ui.upload_document')">
                    <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="employee_id" value="{{ $employee->id }}">
                        <x-ui.select name="category" :label="__('doc::doc.ui.category')" :required="true">@foreach (\App\Modules\Document\DocumentCategories::keys() as $c)<option value="{{ $c }}">{{ __('doc::doc.categories.'.$c) }}</option>@endforeach</x-ui.select>
                        <x-ui.input name="title" :label="__('doc::doc.ui.doc_title')" />
                        <label class="block text-sm font-medium">{{ __('doc::doc.ui.file') }} <span class="text-danger" aria-hidden="true">*</span>
                            <input type="file" name="file" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white p-2 text-sm file:mr-3 file:min-h-8 file:rounded-control file:border-0 file:bg-light file:px-3 file:font-semibold file:text-royal"></label>
                        <x-ui.button type="submit" icon="arrow-up-tray">{{ __('doc::doc.ui.upload_button') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        @elseif (isset($panels[$tab]))
            {{-- View yang diteruskan sebagai data sudah dirender menjadi teks HTML (isinya di-escape di view panel). --}}
            {!! $panel !!}
        @else
            <x-ui.card :title="__('emp::emp.ui.tab_history')">
                @forelse ($employee->changes as $c)
                    <div class="border-b border-line py-3 first:pt-0 last:border-0 last:pb-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2"><strong>{{ __('emp::emp.kind.'.$c->kind) }}</strong>@include('emp::status', ['status' => $c->status])
                            <span class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::dateTime($c->created_at) }} · {{ $creators[$c->created_by] ?? $dash }}</span></div>
                        @foreach ($c->summary ?? [] as $field => $values)
                            <p class="mt-1 break-words">{{ __('emp::emp.fields.'.$field) }}:
                                @if (is_array($values) && ! empty($values['masked']))
                                    {{ \App\Support\Locale\DateText::value($values['before'] ?? $dash) }} → <strong>{{ \App\Support\Locale\DateText::value($values['after'] ?? __('emp::emp.ui.changed')) }}</strong>
                                @elseif (is_array($values) && array_key_exists('after', $values))
                                    {{ \App\Support\Locale\DateText::value($values['before'] ?? $dash) }} → <strong>{{ \App\Support\Locale\DateText::value($values['after'] ?? $dash) }}</strong>
                                @else
                                    {{ $field === 'unit_id' ? ($allUnits->get($values)?->name ?? $values) : ($field === 'position_id' ? ($allPositions->get($values)?->name ?? $values) : \App\Support\Locale\DateText::value($values)) }}
                                @endif</p>
                        @endforeach
                        @if ($c->reason)<p class="mt-1 text-muted break-words">{{ $c->reason }}</p>@endif
                    </div>
                @empty
                    <x-ui.empty-state icon="clock" :title="__('emp::emp.ui.no_history_title')" :description="__('emp::emp.ui.no_history_body')" />
                @endforelse
            </x-ui.card>
        @endif
    </div>
</x-dynamic-component>
