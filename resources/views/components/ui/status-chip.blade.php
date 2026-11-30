@props(['status', 'label' => null])

@php
    use App\Support\Ui\StatusTone;

    $tone = $status instanceof StatusTone ? $status : StatusTone::from($status);
    $classes = match ($tone) {
        StatusTone::Pending => 'bg-pending-bg text-pending',
        StatusTone::Approved => 'bg-approved-bg text-approved',
        StatusTone::New => 'bg-new-bg text-new',
        StatusTone::Rejected => 'bg-danger-bg text-danger',
    };
@endphp

{{-- Status = warna + ikon + teks (tidak pernah hanya warna). --}}
<span {{ $attributes->class(['inline-flex items-center gap-1 rounded-pill px-2.5 py-1 text-xs font-semibold', $classes]) }}>
    <x-ui.icon :name="$tone->icon()" class="size-3.5" />
    {{ $label ?? $tone->label() }}
</span>
