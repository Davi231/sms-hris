@php $layout = app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest'; @endphp
<x-dynamic-component :component="'layouts.'.$layout" :title="__('doc::doc.ui.expired_title')">
    <div class="mx-auto max-w-md space-y-4">
        <x-ui.alert :title="__('doc::doc.ui.expired_title')">{{ __('doc::doc.ui.expired_body') }}</x-ui.alert>
        <x-ui.button :href="route('documents.access', [$version, 'mode' => $mode])" icon="arrow-path">{{ __('doc::doc.ui.request_new_link') }}</x-ui.button>
    </div>
</x-dynamic-component>
