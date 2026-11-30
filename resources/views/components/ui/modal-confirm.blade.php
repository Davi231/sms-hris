@props([
    'id',
    'name',                   // nama objek yang terdampak (wajib ditampilkan)
    'impact',                 // dampak aksi
    'title',
    'confirmLabel',
    'action' => '#',
    'method' => 'POST',
    'variant' => 'danger',    // danger (aksi destruktif) | primary (publish, pembayaran)
    'reason' => true,         // minta alasan
    'fields' => [],           // input tersembunyi tambahan (mis. kunci idempotensi)
])

{{-- Dialog konfirmasi: nama objek, dampak, alasan. <dialog> asli: fokus terjebak di dalam,
     Esc menutup, fokus kembali ke pemicu. Slot "trigger" = tombol pembuka. --}}
<div x-data="{ submitting: false }" {{ $attributes }}>
    <span x-on:click="$refs.dialog.showModal()">{{ $trigger }}</span>

    <dialog x-ref="dialog" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-impact"
            x-on:click.self="$refs.dialog.close()"
            class="m-auto w-[min(32rem,calc(100%-2rem))] rounded-card bg-white p-0 text-navy shadow-raised backdrop:bg-navy/60">
        <form method="{{ strtoupper($method) === 'GET' ? 'GET' : 'POST' }}" action="{{ $action }}" x-on:submit="submitting = true" class="p-5 sm:p-6">
            @csrf
            @foreach ($fields as $fieldName => $fieldValue)
                <input type="hidden" name="{{ $fieldName }}" value="{{ $fieldValue }}">
            @endforeach
            @if (! in_array(strtoupper($method), ['GET', 'POST'])) @method($method) @endif

            <div class="flex items-start gap-3">
                <span @class([
                    'grid size-11 shrink-0 place-items-center rounded-full',
                    'bg-danger-bg text-danger' => $variant === 'danger',
                    'bg-light text-royal' => $variant !== 'danger',
                ])>
                    <x-ui.icon :name="$variant === 'danger' ? 'exclamation-triangle' : 'question-mark-circle'" class="size-6" />
                </span>
                <div class="min-w-0">
                    <h2 id="{{ $id }}-title" class="font-display text-lg font-bold">{{ $title }}</h2>
                    <dl class="mt-2 space-y-1 text-sm">
                        <div class="flex gap-2"><dt class="shrink-0 text-muted">{{ __('common.ui.object') }}</dt><dd class="font-semibold break-words">{{ $name }}</dd></div>
                        <div class="flex gap-2"><dt class="shrink-0 text-muted">{{ __('common.ui.impact') }}</dt><dd id="{{ $id }}-impact">{{ $impact }}</dd></div>
                    </dl>
                </div>
            </div>

            {{-- Isian tambahan khusus konfirmasi (mis. tanggal berlaku). --}}
            @if ($slot->hasActualContent())
                <div class="mt-4 space-y-3">{{ $slot }}</div>
            @endif

            @if ($reason)
                <div class="mt-4">
                    <x-ui.field :label="__('common.ui.reason')" :id="$id.'-reason'" :required="true" :hint="__('common.ui.reason_hint')">
                        <textarea id="{{ $id }}-reason" name="reason" rows="3" required minlength="5" aria-describedby="{{ $id }}-reason-hint"
                                  class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base shadow-soft hover:border-royal sm:text-sm"></textarea>
                    </x-ui.field>
                </div>
            @endif

            <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                {{-- Fokus awal di Batal (aksi paling aman), bukan di aksi destruktif --}}
                <x-ui.button variant="secondary" autofocus x-on:click="$refs.dialog.close()">{{ __('common.actions.cancel') }}</x-ui.button>
                <x-ui.button type="submit" :variant="$variant" x-bind:disabled="submitting" x-bind:aria-busy="submitting.toString()">
                    <x-ui.spinner x-cloak x-show="submitting" />
                    {{ $confirmLabel }}
                </x-ui.button>
            </div>
        </form>
    </dialog>
</div>
