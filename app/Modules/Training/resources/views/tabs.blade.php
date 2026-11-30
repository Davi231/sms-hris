<div class="mb-3 flex flex-wrap justify-end gap-2">
    <x-ui.button :href="route('trn.index')" variant="secondary" icon="calendar-days">{{ __('trn::trn.ui.sessions') }}</x-ui.button>
    <x-ui.button :href="route('trn.certificates')" variant="secondary" icon="academic-cap">{{ __('trn::trn.ui.certificates') }}</x-ui.button>
    <x-ui.button :href="route('trn.readiness')" variant="secondary" icon="clipboard-document-check">{{ __('trn::trn.ui.readiness') }}</x-ui.button>
</div>
