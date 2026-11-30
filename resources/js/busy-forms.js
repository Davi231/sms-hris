// State "memuat" untuk formulir biasa: tombol kirim dinonaktifkan sampai halaman berikutnya tampil, sehingga tidak terkirim dua kali
// (kunci idempotensi tetap pengaman di server). Formulir yang hanya mengunduh berkas tidak berpindah halaman: beri atribut data-no-busy.
const SUBMITS = 'button[type="submit"], input[type="submit"]';

function reset() {
    document.querySelectorAll('form[aria-busy="true"]').forEach((form) => {
        form.removeAttribute('aria-busy');
        form.querySelectorAll('[data-busy]').forEach((button) => button.removeAttribute('data-busy'));
        form.querySelectorAll('[data-busy-disabled]').forEach((button) => {
            button.disabled = false;
            button.removeAttribute('data-busy-disabled');
        });
    });
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    // defaultPrevented: ditangani skrip lain (mis. Livewire), yang punya state memuat sendiri.
    if (event.defaultPrevented || form.hasAttribute('data-no-busy') || form.getAttribute('method') === 'dialog') {
        return;
    }

    if (form.getAttribute('aria-busy') === 'true') {
        event.preventDefault();

        return;
    }

    form.setAttribute('aria-busy', 'true');
    event.submitter?.setAttribute('data-busy', '');

    // Ditunda satu putaran agar nama, nilai, dan formaction tombol pengirim ikut terkirim.
    setTimeout(() => {
        form.querySelectorAll(SUBMITS).forEach((button) => {
            if (!button.disabled) {
                button.disabled = true;
                button.setAttribute('data-busy-disabled', '');
            }
        });
    }, 0);
});

// Kembali lewat tombol Back (bfcache) tidak boleh meninggalkan formulir terkunci.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        reset();
    }
});
