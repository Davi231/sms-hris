@if (session('feedback'))
    @php $fb = session('feedback'); @endphp
    <x-ui.alert :variant="$fb['type'] === 'success' ? 'success' : ($fb['type'] === 'error' ? 'error' : 'info')" class="mb-4" :reference="$fb['id']">{{ $fb['message'] }}</x-ui.alert>
@endif
@if (session('work_warnings'))
    <x-ui.alert variant="info" class="mb-4" :title="__('wrk::wrk.ui.not_saved_title')">
        <ul class="list-disc pl-5">@foreach (session('work_warnings') as $message)<li class="break-words">{{ $message }}</li>@endforeach</ul>
    </x-ui.alert>
@endif
@if ($errors->any())
    <x-ui.alert class="mb-4" :title="__('wrk::wrk.ui.fix_errors')">
        <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li class="break-words">{{ $message }}</li>@endforeach</ul>
    </x-ui.alert>
@endif
