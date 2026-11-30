<div>
    @include('rbac::partials.nav')

    @if ($feedback)
        <x-ui.alert :variant="$feedback['type'] === 'success' ? 'success' : 'error'" class="mb-4" :reference="$feedback['id']">{{ $feedback['message'] }}</x-ui.alert>
    @endif
    @include('rbac::partials.feedback')

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('rbac::rbac.ui.permissions')">
                @if (! $canEdit)
                    <x-ui.alert variant="info" class="mb-3">{{ __('rbac::rbac.ui.read_only_note') }}</x-ui.alert>
                @endif
                <p class="mb-3 text-sm text-muted">{{ __('rbac::rbac.ui.draft_note') }}</p>
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($modules as $module => $items)
                        <fieldset class="rounded-control bg-surface p-3">
                            <legend class="px-1 font-display text-sm font-bold">{{ $module }}</legend>
                            @foreach ($items as $permission)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm has-[:disabled]:cursor-not-allowed">
                                    <input type="checkbox" wire:model="selected.{{ str_replace('.', '__', $permission->key) }}" @disabled(! $canEdit)
                                           class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">
                                    <span>{{ $permission->action }}
                                        @if ($permission->is_critical)<x-ui.status-chip status="pending" :label="__('rbac::rbac.ui.critical')" class="ml-1" />@endif
                                    </span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
            </x-ui.card>

            <x-ui.card :title="__('rbac::rbac.ui.fields')">
                <div class="grid gap-3 md:grid-cols-2">
                    @foreach ($fieldCatalog as $field => $label)
                        <label class="block text-sm font-medium">
                            {{ $label }} <span class="text-xs font-normal text-muted">({{ $field }})</span>
                            <select wire:model="fieldLevels.{{ str_replace('.', '__', $field) }}" @disabled(! $canEdit)
                                    class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft disabled:bg-light sm:text-sm">
                                <option value="">{{ __('rbac::rbac.ui.field_none') }}</option>
                                <option value="view">{{ __('rbac::rbac.ui.field_view') }}</option>
                                <option value="edit">{{ __('rbac::rbac.ui.field_edit') }}</option>
                            </select>
                        </label>
                    @endforeach
                </div>
            </x-ui.card>

            @if ($canEdit)
                <x-ui.card>
                    <div class="mb-3 space-y-3">
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
                            <input type="checkbox" wire:model="requiresMfa" class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">
                            {{ __('rbac::rbac.ui.requires_mfa') }}
                        </label>
                        <label class="block text-sm font-medium">{{ __('rbac::rbac.ui.changes_note') }}
                            <input type="text" wire:model="note" maxlength="500" class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                        </label>
                    </div>
                    <x-ui.button wire:click="save" icon="document-check">{{ __('rbac::rbac.ui.save_draft') }}</x-ui.button>
                    <span wire:loading wire:target="save" class="ml-2 text-sm text-muted">{{ __('common.ui.loading') }}</span>
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card :title="__('rbac::rbac.ui.versions')">
                <ul class="divide-y divide-line text-sm">
                    @foreach ($versions as $version)
                        @php $tone = ['draft' => 'new', 'reviewed' => 'pending', 'active' => 'approved', 'superseded' => 'rejected'][$version->status]; @endphp
                        <li class="py-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">v{{ $version->version }}</span>
                                <x-ui.status-chip :status="$tone" :label="__('rbac::rbac.version_status.'.$version->status)" />
                            </div>
                            @if ($version->note)<p class="mt-1 text-muted">{{ $version->note }}</p>@endif
                            <div class="mt-2 flex flex-wrap gap-2">
                                @if ($version->status === 'draft')
                                    @access('RBAC.review')
                                        <form method="POST" action="{{ route('rbac.versions.review', [$role, $version]) }}">@csrf
                                            <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                            <x-ui.button type="submit" size="sm" variant="secondary" icon="eye">{{ __('rbac::rbac.ui.review') }}</x-ui.button>
                                        </form>
                                    @endaccess
                                @elseif ($version->status === 'reviewed')
                                    @access('RBAC.update')
                                        <form method="POST" action="{{ route('rbac.versions.activate', [$role, $version]) }}">@csrf
                                            <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                            <x-ui.button type="submit" size="sm" icon="check-circle">{{ __('rbac::rbac.ui.activate') }}</x-ui.button>
                                        </form>
                                    @endaccess
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            @access('RBAC.revoke')
                @if (! $role->revoked_at)
                    <x-ui.card :title="__('rbac::rbac.ui.danger_zone')">
                        <x-ui.modal-confirm id="revoke-role" :name="$role->name" :impact="__('rbac::rbac.ui.revoke_role_impact')" :title="__('rbac::rbac.ui.revoke_role_title')"
                                            :confirm-label="__('rbac::rbac.ui.revoke_role')" :action="route('rbac.roles.revoke', $role)" :fields="['key' => (string) \Illuminate\Support\Str::uuid()]">
                            <x-slot:trigger><x-ui.button variant="danger" icon="no-symbol">{{ __('rbac::rbac.ui.revoke_role') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    </x-ui.card>
                @endif
            @endaccess
        </div>
    </div>
</div>
