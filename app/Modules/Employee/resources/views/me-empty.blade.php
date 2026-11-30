@php $layout = app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest'; @endphp
<x-dynamic-component :component="'layouts.'.$layout" :title="__('emp::emp.ui.my_profile')">
    <div class="mx-auto max-w-xl">
        <x-ui.card><x-ui.empty-state icon="user" :title="__('emp::emp.ui.no_profile_title')" :description="__('emp::emp.ui.no_profile_body')" /></x-ui.card>
    </div>
</x-dynamic-component>
