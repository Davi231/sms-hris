@if (session('status'))
    <x-ui.alert variant="success" class="mb-4">{{ session('status') }}</x-ui.alert>
@endif
