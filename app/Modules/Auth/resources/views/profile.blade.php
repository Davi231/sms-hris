{{-- Profil sendiri. Layout mengikuti portal pengguna; tanpa portal (mis. wajib ganti password) memakai layout tamu. --}}
<x-dynamic-component :component="'layouts.'.$layout" :title="__('auth::auth.profile.title')">
    <div class="mx-auto max-w-2xl space-y-4">
        @if ($layout === 'guest')
            {{-- Layout tamu tidak menampilkan judul halaman; h1 diberikan di sini. --}}
            <h1 class="font-display text-2xl font-extrabold">{{ __('auth::auth.profile.title') }}</h1>
        @endif
        @include('auth::partials.status')

        @if ($user->must_change_password)
            <x-ui.alert variant="info" :title="__('auth::auth.profile.must_change')">{{ __('auth::auth.profile.must_change_body') }}</x-ui.alert>
        @endif

        <x-ui.card :title="__('auth::auth.profile.account')">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-muted">{{ __('auth::auth.name') }}</dt><dd class="font-semibold">{{ $user->name }}</dd></div>
                <div><dt class="text-muted">{{ __('auth::auth.email') }}</dt><dd class="font-semibold break-all">{{ $user->email }}</dd></div>
                @if ($user->username)
                    <div><dt class="text-muted">{{ __('auth::auth.username') }}</dt><dd class="font-semibold">{{ $user->username }}</dd></div>
                @endif
                <div><dt class="text-muted">{{ __('auth::auth.profile.status') }}</dt><dd class="font-semibold">{{ $user->status->label() }}</dd></div>
            </dl>
        </x-ui.card>

        @if (\Illuminate\Support\Facades\Route::has('emp.me') && \App\Support\Scope\Access::allows('EMP.view'))
            <a href="{{ route('emp.me') }}" class="flex min-h-11 items-center justify-between gap-2 rounded-card bg-white p-4 text-sm font-semibold text-royal shadow-soft hover:shadow-raised">
                <span>{{ __('emp::emp.ui.my_profile') }}</span><x-ui.icon name="arrow-right" class="size-4" />
            </a>
        @endif

        <x-ui.card :title="__('auth::auth.profile.change_password')">
            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                @csrf
                <x-ui.input name="current_password" type="password" :label="__('auth::auth.profile.current_password')" icon="lock-closed" autocomplete="current-password" :required="true" />
                <x-ui.input name="password" type="password" :label="__('auth::auth.profile.new_password')" icon="lock-closed" autocomplete="new-password" :required="true"
                            :hint="__('auth::auth.password_hint', ['min' => app(\App\Modules\Config\Parameters::class)->get('auth.password.min_length')])" />
                <x-ui.input name="password_confirmation" type="password" :label="__('auth::auth.password_confirmation')" icon="lock-closed" autocomplete="new-password" :required="true" />
                <p class="text-sm text-muted">{{ __('auth::auth.profile.revokes_others') }}</p>
                <x-ui.button type="submit">{{ __('auth::auth.profile.change_password') }}</x-ui.button>
            </form>
        </x-ui.card>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-ui.button type="submit" variant="secondary" icon="arrow-right-start-on-rectangle" class="w-full">{{ __('auth::auth.logout') }}</x-ui.button>
        </form>
    </div>
</x-dynamic-component>
