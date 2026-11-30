{{-- Beranda akun pelamar. --}}
<ul class="grid gap-3 sm:grid-cols-3">
    @foreach (['career.public.jobs' => ['magnifying-glass', 'all_jobs'], 'car.applications' => ['clipboard-document-list', 'applications_title'], 'car.profile' => ['user', 'profile_title']] as $route => [$icon, $label])
        <li><a href="{{ route($route) }}" class="flex min-h-11 items-center gap-3 rounded-card bg-white p-4 font-semibold shadow-soft"><x-ui.icon :name="$icon" class="size-6 text-royal" /><span>{{ __('car::car.ui.'.$label) }}</span></a></li>
    @endforeach
</ul>
