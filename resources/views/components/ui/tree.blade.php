@props([
    'nodes',            // [['label' => '...', 'meta' => '...', 'href' => '...', 'children' => [...]], ...]
    'level' => 0,
    'label' => null,    // nama pohon untuk pembaca layar (hanya di tingkat teratas)
])

{{-- Pohon bertingkat (bagan organisasi), pola disclosure: tombol buka/tutup (aria-expanded) di samping tautan, keduanya bertarget >= 44 px.
     Tingkat 0-1 terbuka. Tanpa JS semua cabang tetap tampil. --}}
<ul @if ($level === 0) aria-label="{{ $label }}" @endif {{ $attributes->class(['space-y-1', 'ml-5 border-l border-line pl-3' => $level > 0]) }}>
    @foreach ($nodes as $node)
        <li x-data="{ open: {{ $level < 2 ? 'true' : 'false' }} }">
            <div class="flex items-center gap-1">
                @if (! empty($node['children']))
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-label="{{ __('common.ui.toggle_branch', ['name' => $node['label']]) }}"
                            class="grid size-11 shrink-0 place-items-center rounded-control text-muted hover:bg-light focus-visible:outline-2 focus-visible:outline-bright">
                        <x-ui.icon name="chevron-right" class="size-4 transition" x-bind:class="open ? 'rotate-90' : ''" />
                    </button>
                @else
                    <span class="size-11 shrink-0" aria-hidden="true"></span>
                @endif
                <div class="min-w-0 text-sm">
                    @if (! empty($node['href']))
                        <a href="{{ $node['href'] }}" class="inline-flex min-h-11 items-center font-semibold text-royal hover:underline">{{ $node['label'] }}</a>
                    @else
                        <span class="font-semibold">{{ $node['label'] }}</span>
                    @endif
                    @if (! empty($node['meta']))<span class="ml-1 text-xs text-muted">{{ $node['meta'] }}</span>@endif
                </div>
            </div>
            @if (! empty($node['children']))
                <div x-show="open" @if ($level >= 2) x-cloak @endif><x-ui.tree :nodes="$node['children']" :level="$level + 1" /></div>
            @endif
        </li>
    @endforeach
</ul>
