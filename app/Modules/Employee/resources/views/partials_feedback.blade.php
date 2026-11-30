@if (session('feedback'))
    @php $fb = session('feedback'); @endphp
    <x-ui.alert :variant="$fb['type'] === 'success' ? 'success' : ($fb['type'] === 'error' ? 'error' : 'info')" class="mb-4" :reference="$fb['id']">{{ $fb['message'] }}</x-ui.alert>
@endif
@if (session('revealed'))
    @php $rv = session('revealed'); @endphp
    <x-ui.alert variant="info" class="mb-4" :title="__('emp::emp.ui.revealed_title', ['field' => __('emp::emp.fields.'.($rv['field'] === 'nik' ? 'nik' : 'bank_account'))])">
        <span class="font-semibold tabular-nums break-all">{{ $rv['value'] ?? __('emp::emp.ui.not_available') }}</span>
        <span class="block text-xs">{{ __('emp::emp.ui.revealed_note') }}</span>
    </x-ui.alert>
@endif
@if ($errors->any())
    <x-ui.alert class="mb-4" :title="__('emp::emp.ui.fix_errors')">
        <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </x-ui.alert>
@endif
