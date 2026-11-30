@php
    use Illuminate\Support\Str;
    $layout = app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest';
    $tone = ['quarantine' => 'pending', 'available' => 'approved', 'rejected' => 'rejected', 'superseded' => 'new', 'archived' => 'new'];
@endphp
<x-dynamic-component :component="'layouts.'.$layout" :title="$document->title">
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ route('documents.index') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-royal"><x-ui.icon name="chevron-left" class="size-4" />{{ __('doc::doc.ui.title') }}</a>
        @include('doc::partials_feedback')

        <x-ui.card>
            <p class="text-sm text-muted">{{ __('doc::doc.categories.'.$document->category) }} · {{ __('doc::doc.state.'.$document->status) }}
                @if ($document->retention_until) · {{ __('doc::doc.ui.retention_until') }} <span class="tabular-nums">{{ \App\Support\Locale\DateText::date($document->retention_until) }}</span>@endif</p>
            <p class="mt-2 text-xs text-muted">{{ __('doc::doc.ui.private_note') }}</p>
        </x-ui.card>

        <x-ui.card :title="__('doc::doc.ui.versions')">
            @foreach ($versions as $v)
                <div class="border-b border-line py-3 first:pt-0 last:border-0 last:pb-0 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <strong>{{ __('doc::doc.ui.version_n', ['n' => $v->version]) }}</strong>
                        <x-ui.status-chip :status="$tone[$v->status]" :label="__('doc::doc.status.'.$v->status)" />
                        @if ($v->is_final)<x-ui.status-chip status="approved" :label="__('doc::doc.ui.final')" />@endif
                    </div>
                    <p class="mt-1 break-words">{{ $v->original_name }} · <span class="tabular-nums">{{ Number::fileSize($v->size) }}</span></p>
                    <p class="text-xs text-muted">{{ __('doc::doc.ui.uploaded_by', ['name' => $uploaders[$v->uploaded_by] ?? '–']) }} · <span class="tabular-nums">{{ \App\Support\Locale\DateText::dateTime($v->created_at) }}</span></p>
                    @if ($v->status === 'quarantine')<p class="mt-1 text-muted">{{ __('doc::doc.ui.scanning') }}</p>@endif
                    @if ($v->status === 'rejected')<p class="mt-1 text-danger">{{ __('doc::doc.ui.rejected_note') }}</p>@endif
                    @if ($v->isDownloadable() && $canDownload)
                        <div class="mt-2 flex flex-wrap gap-2">
                            <x-ui.button :href="route('documents.access', $v)" size="sm" icon="arrow-down-tray">{{ __('doc::doc.ui.download') }}</x-ui.button>
                            @if (in_array($v->extension, \App\Modules\Document\DocumentCategories::PREVIEWABLE, true))
                                <x-ui.button :href="route('documents.access', [$v, 'mode' => 'preview'])" variant="secondary" size="sm" icon="eye" target="_blank" rel="noopener">{{ __('doc::doc.ui.preview') }}</x-ui.button>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </x-ui.card>

        @if ($canUpdate && $document->status === 'active')
            <x-ui.card :title="__('doc::doc.ui.new_version')">
                <form method="POST" action="{{ route('documents.versions.store', $document) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <label class="block text-sm font-medium">{{ __('doc::doc.ui.file') }}
                        <input type="file" name="file" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white p-2 text-sm file:mr-3 file:min-h-8 file:rounded-control file:border-0 file:bg-light file:px-3 file:font-semibold file:text-royal">
                    </label>
                    <x-ui.button type="submit" icon="arrow-up-tray">{{ __('doc::doc.ui.upload_version') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endif

        @if ($canArchive && $document->status === 'active')
            <x-ui.modal-confirm id="doc-archive" :name="$document->title" :title="__('doc::doc.ui.archive_title')" :impact="__('doc::doc.ui.archive_impact')" :confirm-label="__('doc::doc.ui.archive')"
                                :action="route('documents.archive', $document)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="archive-box">{{ __('doc::doc.ui.archive') }}</x-ui.button></x-slot:trigger>
            </x-ui.modal-confirm>
        @endif
    </div>
</x-dynamic-component>
