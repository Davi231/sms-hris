@php use App\Support\Scope\Access; @endphp
@if (Access::allows('PER.view'))
    <x-ui.button :href="route('per.mine')" variant="secondary" :arrow="true" class="mb-3 w-full justify-center">{{ __('per::per.ui.mine_link') }}</x-ui.button>
@endif
