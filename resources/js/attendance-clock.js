// Absensi: lokasi hanya diambil di formulir clock (privasi) dan dikirim bersamanya. Server tetap memeriksa semuanya.
document.querySelectorAll('[data-clock-form]').forEach((form) => {
    const status = form.querySelector('[data-location-status]');
    const field = (name) => form.querySelector(`input[name="${name}"]`);
    const show = (key, accuracy) => { status.textContent = status.dataset[key].replace(':accuracy', accuracy ?? ''); };

    const photo = form.querySelector('input[type="file"][name="photo"]');
    const preview = form.querySelector('[data-photo-preview]');
    photo?.addEventListener('change', () => {
        const file = photo.files?.[0];
        if (!preview) return;
        preview.hidden = !file;
        if (file) preview.src = URL.createObjectURL(file);
    });

    if (!window.isSecureContext || !('geolocation' in navigator)) {
        show('unsupported');
        return;
    }

    show('searching');
    const watch = navigator.geolocation.watchPosition(
        (position) => {
            field('latitude').value = position.coords.latitude.toFixed(7);
            field('longitude').value = position.coords.longitude.toFixed(7);
            field('accuracy').value = Math.round(position.coords.accuracy);
            show('found', Math.round(position.coords.accuracy));
        },
        (error) => {
            field('latitude').value = '';
            field('longitude').value = '';
            field('accuracy').value = '';
            show(error.code === error.PERMISSION_DENIED ? 'denied' : 'failed');
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    );
    form.addEventListener('submit', () => navigator.geolocation.clearWatch(watch));
});
