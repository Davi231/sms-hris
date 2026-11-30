@php
    use Illuminate\Support\Str;
    $tabs = ['profile' => 'cli::cli.ui.tab_profile', 'contacts' => 'cli::cli.ui.tab_contacts', 'documents' => 'cli::cli.ui.tab_documents', 'summary' => 'cli::cli.ui.tab_summary'];
    $dash = '–';
    $unavailable = __('cli::cli.ui.not_available');
@endphp
<x-layouts.management :title="$client->name" :description="$client->code" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('cli::cli.ui.title'), 'href' => route('cli.index')], ['label' => $client->name]]">
    <x-nav.clients />
    @include('cli::partials_feedback')
    <div class="space-y-4">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">@include('cli::status', ['status' => $client->status])@if ($pendingClose)@include('cli::status', ['status' => 'in_review'])@endif</div>
                    <p class="mt-1 text-sm text-muted"><code class="text-xs">{{ $client->code }}</code> · {{ __('cli::cli.ui.pic') }}: {{ $client->primaryContact()?->name ?? $dash }}</p>
                </div>
                @if ($canManage)
                    <div class="flex flex-wrap gap-2">
                        @if ($client->status === 'draft')
                            <form method="POST" action="{{ route('cli.activate', $client) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="check">{{ __('cli::cli.ui.activate') }}</x-ui.button></form>
                        @elseif ($client->status === 'inactive')
                            <x-ui.modal-confirm id="cli-reactivate" :name="$client->code.' · '.$client->name" :title="__('cli::cli.ui.reactivate_title')" :impact="__('cli::cli.ui.reactivate_impact')" :confirm-label="__('cli::cli.ui.reactivate')"
                                                :action="route('cli.activate', $client)" variant="primary" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" icon="arrow-path">{{ __('cli::cli.ui.reactivate') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @elseif ($client->status === 'active' && ! $pendingClose)
                            @if (! $hasRunning)
                                <x-ui.modal-confirm id="cli-deactivate" :name="$client->code.' · '.$client->name" :title="__('cli::cli.ui.deactivate_title')"
                                                    :impact="$hasProjectProvider ? __('cli::cli.ui.deactivate_impact_none') : __('cli::cli.ui.deactivate_impact_unknown')" :confirm-label="__('cli::cli.ui.deactivate')"
                                                    :action="route('cli.deactivate', $client)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                    <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="no-symbol">{{ __('cli::cli.ui.deactivate') }}</x-ui.button></x-slot:trigger>
                                </x-ui.modal-confirm>
                            @else
                                <x-ui.modal-confirm id="cli-override" :name="$client->code.' · '.$client->name" :title="__('cli::cli.ui.override_title')" :impact="$hasHidden ? __('cli::cli.ui.override_impact_hidden') : __('cli::cli.ui.override_impact', ['count' => count($projects)])" :confirm-label="__('cli::cli.ui.override')"
                                                    :action="route('cli.override', $client)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                    <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="no-symbol">{{ __('cli::cli.ui.override') }}</x-ui.button></x-slot:trigger>
                                </x-ui.modal-confirm>
                            @endif
                        @endif
                    </div>
                @endif
            </div>
            @if ($client->status === 'active' && $hasRunning)
                <x-ui.alert variant="info" class="mt-3">{{ $hasHidden ? __('cli::cli.ui.has_hidden_projects') : __('cli::cli.ui.has_projects', ['count' => count($projects), 'names' => collect($projects)->pluck('name')->take(5)->implode(', ')]) }}</x-ui.alert>
            @endif
            @if ($pendingClose)<x-ui.alert variant="info" class="mt-3">{{ __('cli::cli.ui.override_pending') }}</x-ui.alert>@endif
        </x-ui.card>

        <nav aria-label="{{ $client->name }}" class="flex gap-4 overflow-x-auto border-b border-line">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('cli.show', [$client, 'tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $tab === $key, 'border-transparent text-muted hover:text-navy' => $tab !== $key])>{{ __($label) }}</a>
            @endforeach
        </nav>

        @if ($tab === 'profile')
            <div class="grid gap-4 xl:grid-cols-3">
                <div class="space-y-4 xl:col-span-2">
                    <x-ui.card :title="__('cli::cli.ui.profile')">
                        <dl class="grid gap-3 text-sm sm:grid-cols-2">
                            <div><dt class="text-muted">{{ __('cli::cli.ui.code') }}</dt><dd><code class="text-xs">{{ $client->code }}</code></dd></div>
                            <div><dt class="text-muted">{{ __('cli::cli.ui.name') }}</dt><dd class="font-semibold break-words">{{ $client->name }}</dd></div>
                            <div class="sm:col-span-2"><dt class="text-muted">{{ __('cli::cli.ui.address') }}</dt><dd class="break-words">{{ $client->address ?? $dash }}</dd></div>
                        </dl>
                    </x-ui.card>
                    @if ($canManage && $client->status !== 'inactive')
                        <x-ui.card :title="__('cli::cli.ui.edit_profile')">
                            <form method="POST" action="{{ route('cli.update', $client) }}" class="space-y-3">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($client) }}">
                                <input type="hidden" name="key" value="{{ Str::uuid() }}">
                                <x-ui.input name="name" :label="__('cli::cli.ui.name')" :value="old('name', $client->name)" :required="true" />
                                <x-ui.input name="address" :label="__('cli::cli.ui.address')" :value="old('address', $client->address)" />
                                <p class="text-xs text-muted">{{ __('cli::cli.ui.code_fixed') }}</p>
                                <x-ui.button type="submit" icon="check">{{ __('cli::cli.ui.save') }}</x-ui.button>
                            </form>
                        </x-ui.card>
                    @endif
                </div>
                <x-ui.card :title="__('cli::cli.ui.history')" class="xl:self-start">
                    @foreach ($client->history as $h)
                        <div class="border-b border-line py-2 text-sm first:pt-0 last:border-0 last:pb-0">
                            <div class="flex flex-wrap items-center gap-2">@if ($h->from_status)@include('cli::status', ['status' => $h->from_status]) →@endif @include('cli::status', ['status' => $h->to_status])
                                @if ($h->via === 'override')<span class="text-xs text-muted">{{ __('cli::cli.ui.via_override') }}</span>@endif</div>
                            <p class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::dateTime($h->created_at) }}</p>
                            @if ($h->reason)<p class="mt-1 break-words">{{ $h->reason }}</p>@endif
                        </div>
                    @endforeach
                </x-ui.card>
            </div>
        @elseif ($tab === 'contacts')
            <x-ui.card :title="__('cli::cli.ui.tab_contacts')">
                @forelse ($client->contacts as $ct)
                    <div class="border-b border-line py-3 first:pt-0 last:border-0 last:pb-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <strong class="break-words">{{ $ct->name }}</strong>
                            @if ($ct->is_primary && $ct->is_active)<x-ui.status-chip status="approved" :label="__('cli::cli.ui.pic')" />@endif
                            @unless ($ct->is_active)<x-ui.status-chip status="rejected" :label="__('cli::cli.ui.contact_inactive')" />@endunless
                        </div>
                        <p class="mt-0.5 text-muted break-words">{{ collect([$ct->position, $ct->phone, $ct->email])->filter()->implode(' · ') }}</p>
                        @if ($canManage && $client->status !== 'inactive')
                            <details class="mt-2 rounded-control bg-surface p-3">
                                <summary class="min-h-11 cursor-pointer py-2 font-medium">{{ __('cli::cli.ui.edit_contact') }}</summary>
                                <form method="POST" action="{{ route('cli.contacts.update', [$client, $ct]) }}" class="mt-2 grid gap-3 sm:grid-cols-2">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($ct) }}">
                                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                                    <x-ui.input :id="'c'.$ct->id.'-name'" name="name" :label="__('cli::cli.ui.contact_name')" :value="$ct->name" :required="true" />
                                    <x-ui.input :id="'c'.$ct->id.'-position'" name="position" :label="__('cli::cli.ui.position')" :value="$ct->position" />
                                    <x-ui.input :id="'c'.$ct->id.'-phone'" name="phone" :label="__('cli::cli.ui.phone')" :value="$ct->phone" />
                                    <x-ui.input :id="'c'.$ct->id.'-email'" name="email" type="email" :label="__('cli::cli.ui.email')" :value="$ct->email" />
                                    <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium"><input type="checkbox" name="is_primary" value="1" @checked($ct->is_primary) class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">{{ __('cli::cli.ui.make_pic') }}</label>
                                    <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium"><input type="checkbox" name="is_active" value="1" @checked($ct->is_active) class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">{{ __('cli::cli.ui.contact_active') }}</label>
                                    <div class="sm:col-span-2"><x-ui.button type="submit" size="sm" icon="check">{{ __('cli::cli.ui.save') }}</x-ui.button></div>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icon="user-group" :title="__('cli::cli.ui.empty_contacts_title')" :description="__('cli::cli.ui.empty_contacts_body')" />
                @endforelse
            </x-ui.card>
            @if ($canManage && $client->status !== 'inactive')
                <x-ui.card :title="__('cli::cli.ui.add_contact')">
                    <form method="POST" action="{{ route('cli.contacts.store', $client) }}" class="grid gap-3 sm:grid-cols-2">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="name" :label="__('cli::cli.ui.contact_name')" :value="old('name')" :required="true" />
                        <x-ui.input name="position" :label="__('cli::cli.ui.position')" :value="old('position')" />
                        <x-ui.input name="phone" :label="__('cli::cli.ui.phone')" :value="old('phone')" :hint="__('cli::cli.ui.channel_hint')" />
                        <x-ui.input name="email" type="email" :label="__('cli::cli.ui.email')" :value="old('email')" />
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium sm:col-span-2"><input type="checkbox" name="is_primary" value="1" @checked(old('is_primary')) class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">{{ __('cli::cli.ui.make_pic') }}</label>
                        <div class="sm:col-span-2"><x-ui.button type="submit" icon="plus">{{ __('cli::cli.ui.add_contact') }}</x-ui.button></div>
                    </form>
                </x-ui.card>
            @endif
        @elseif ($tab === 'documents')
            <x-ui.card :title="__('cli::cli.ui.tab_documents')">
                @if (! $docView)
                    <p class="text-sm text-muted">{{ __('cli::cli.ui.no_doc_access') }}</p>
                @else
                    @forelse ($documents as $d)
                        <div class="flex items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                            <span class="min-w-0 break-words"><strong>{{ $d->title }}</strong> <span class="text-muted">· {{ __('doc::doc.categories.'.$d->category) }}</span></span>
                            <x-ui.button :href="route('documents.show', $d)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('cli::cli.ui.open') }}</x-ui.button>
                        </div>
                    @empty
                        <x-ui.empty-state icon="document" :title="__('cli::cli.ui.empty_docs_title')" :description="__('cli::cli.ui.empty_docs_body')" />
                    @endforelse
                @endif
            </x-ui.card>
            @if ($docView && $docCreate)
                <x-ui.card :title="__('cli::cli.ui.upload_document')">
                    <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="client_id" value="{{ $client->id }}"><input type="hidden" name="category" value="agreement">
                        <x-ui.input name="title" :label="__('doc::doc.ui.doc_title')" />
                        <label class="block text-sm font-medium">{{ __('doc::doc.ui.file') }} <span class="text-danger" aria-hidden="true">*</span>
                            <input type="file" name="file" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white p-2 text-sm file:mr-3 file:min-h-8 file:rounded-control file:border-0 file:bg-light file:px-3 file:font-semibold file:text-royal"></label>
                        <x-ui.button type="submit" icon="arrow-up-tray">{{ __('doc::doc.ui.upload_button') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        @else
            <x-ui.card :title="__('cli::cli.ui.tab_summary')">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">{{ __('cli::cli.ui.projects_active') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $summary['projects_active'] ?? $unavailable }}</dd></div>
                    <div><dt class="text-muted">{{ __('cli::cli.ui.employees_placed') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $summary['employees_placed'] ?? $unavailable }}</dd></div>
                </dl>
                @if ($summary['projects_active'] === null || $summary['employees_placed'] === null)<p class="mt-3 text-xs text-muted">{{ __('cli::cli.ui.unavailable_note') }}</p>@endif
                @if ($scoped)<p class="mt-3 text-xs text-muted">{{ __('cli::cli.ui.scoped_note') }}</p>@endif
                @if ($projects)
                    <ul class="mt-3 list-disc pl-5 text-sm">@foreach ($projects as $p)<li>{{ $p['name'] }}</li>@endforeach</ul>
                @endif
            </x-ui.card>
        @endif
    </div>
</x-layouts.management>
