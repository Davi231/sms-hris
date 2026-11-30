@php use Illuminate\Support\Str; @endphp
{{-- Halaman kandidat (ATS): penilaian. Nilai hanya dibuka dari halaman penilaian sesuai akses. --}}
<x-ui.card :title="__('asm::asm.ui.title')">
    @foreach ($assessments as $a)<p class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm"><a href="{{ route('asm.show', $a) }}" class="inline-flex min-h-11 items-center font-semibold text-royal break-words">{{ $a->template->name }} · {{ $a->evaluator->name }}</a>@include('asm::status', ['status' => $a->getAttribute('status')])</p>@endforeach
    @can('ASM.create')
        @if ($templates->isNotEmpty())
            <form method="POST" action="{{ route('asm.assign', $application) }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.select name="template_id" :label="__('asm::asm.ui.templates')" :required="true">@foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</x-ui.select>
                <x-ui.input name="evaluator" :label="__('asm::asm.ui.evaluator')" :required="true" />
                <x-ui.button type="submit" variant="secondary" icon="user-plus">{{ __('asm::asm.ui.assign') }}</x-ui.button></form>
        @else<a href="{{ route('asm.templates') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-royal">{{ __('asm::asm.ui.new_template') }}</a>@endif
    @endcan
</x-ui.card>
