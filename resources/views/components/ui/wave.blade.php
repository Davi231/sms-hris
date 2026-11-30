{{-- Gelombang aksen (dekorasi, bukan gambar). Warna dari token accent. Ujung kiri menyatu dengan dasar
     sehingga aman dipasang selebar sebagian layar tanpa tepi tegak. --}}
<svg {{ $attributes->merge(['class' => 'pointer-events-none absolute']) }} viewBox="0 0 400 120" preserveAspectRatio="none" aria-hidden="true">
    <path d="M0 120 C 70 118, 120 30, 200 62 S 340 8, 400 42 L400 120 Z" class="fill-accent" />
    <path d="M0 120 C 90 120, 160 70, 240 96 S 350 60, 400 84 L400 120 Z" class="fill-accent-soft" />
</svg>
