// Teks tombol SweetAlert dirender sebagai HTML; judul dan isi dikirim lewat titleText dan text.
const escapeHtml = (value) => {
    const element = document.createElement('span');
    element.textContent = value;

    return element.innerHTML;
};

// Selama <dialog> modal terbuka, isi body di luarnya inert: popup harus berada di dalam dialog teratas.
const target = () => [...document.querySelectorAll('dialog:modal')].pop() ?? document.body;

// Indikator <x-ui.input meter>. Hanya petunjuk: server tetap penentu (Password::defaults), regex disamakan dengannya.
// Password hanya diperiksa di sini, tidak disimpan atau dikirim.
window.passwordStrength = (value, common) => {
    const missing = [
        [[...value].length >= 8, 'minimal 8 karakter'],
        [/\p{Lu}/u.test(value), 'huruf besar'],
        [/\p{Ll}/u.test(value), 'huruf kecil'],
        [/\p{N}/u.test(value), 'angka'],
        [/[\p{Z}\p{S}\p{P}]/u.test(value), 'simbol'],
        [! common.includes(value.toLowerCase().replace(/[^\p{L}]/gu, '')), 'bukan password umum'],
    ].filter(([met]) => ! met).map(([, label]) => label);
    const level = missing.length === 0 ? 'Kuat' : missing.length === 1 && missing[0] !== 'bukan password umum' ? 'Kurang' : 'Lemah';

    return { level, missing };
};

// Disimpan agar popup bisa ditutup secara sinkron saat berpindah halaman.
let Swal;
const load = async () => (Swal = await window.libs.swal());

window.ui = {
    confirm: async ({ title, text, confirmText = 'Ya, lanjutkan', cancelText = 'Batal', danger = false }) => {
        await load();

        const { isConfirmed } = await Swal.fire({
            titleText: title,
            text,
            icon: danger ? 'warning' : 'question',
            showCancelButton: true,
            confirmButtonText: escapeHtml(confirmText),
            cancelButtonText: escapeHtml(cancelText),
            focusCancel: danger,
            customClass: danger ? { confirmButton: 'swal-danger' } : {},
            target: target(),
        });

        // Popup yang digantikan popup lain selesai tanpa isConfirmed.
        return isConfirmed === true;
    },

    // shortcut: hanya satu popup sekaligus, jadi toast baru membatalkan konfirmasi yang masih terbuka
    // (hasilnya false). Pakai pustaka toast terpisah bila ada toast yang datang sendiri secara berkala.
    toast: async (message, type = 'success') => {
        await load();

        // Error tidak hilang sendiri: harus sempat dibaca, lalu ditutup lewat tombolnya.
        const failed = type === 'error' || type === 'danger';

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: failed ? 'error' : type,
            titleText: message,
            showConfirmButton: false,
            showCloseButton: failed,
            closeButtonAriaLabel: 'Tutup',
            timer: failed ? undefined : 4000,
            timerProgressBar: ! failed,
            target: target(),
            didOpen: (popup) => {
                popup.addEventListener('mouseenter', Swal.stopTimer);
                popup.addEventListener('mouseleave', Swal.resumeTimer);
            },
        });
    },
};

// Event tanpa pesan diabaikan: toast kosong akan menutup konfirmasi yang masih terbuka.
window.addEventListener('toast', ({ detail }) => {
    if (detail?.message) window.ui.toast(detail.message, detail.type);
});

// Popup di dalam dialog yang ditutup ikut tersembunyi: pindahkan ke body. `close` tidak bubbling.
document.addEventListener(
    'close',
    (event) => {
        const popup = event.target.querySelector?.('.swal2-container');
        if (popup) document.body.append(popup);
    },
    true,
);

// Tombol yang meminta modal ke server dinonaktifkan selama request dan kehilangan fokus, sehingga
// browser tidak tahu ke mana fokus dikembalikan saat modal ditutup: diingat sendiri.
let opener = null;

document.addEventListener(
    'click',
    ({ target }) => {
        const trigger = target.closest?.('button, a[href]');
        if (trigger && ! trigger.closest('dialog')) opener = trigger;
    },
    true,
);

document.addEventListener(
    'close',
    ({ target }) => {
        if (! (target instanceof HTMLDialogElement) || ! opener?.isConnected) return;

        // Fokus bisa tertinggal di dalam dialog yang sudah tersembunyi (area gulirnya ikut bisa difokus).
        if (document.activeElement === document.body || target.contains(document.activeElement)) opener.focus();
    },
    true,
);

// wire:ignore.self hanya menjaga atribut <dialog>: tanpa ini render ulang Livewire menghapus popup di dalamnya.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('morph.removing', ({ el, skip }) => {
        if (el.classList.contains('swal2-container')) skip();
    });

    // 403 (misalnya konfirmasi password yang sudah lewat 15 menit) dan 419 (sesi berakhir) jadi pesan.
    // Halaman dimuat ulang agar form konfirmasi tampil lagi; isian yang belum disimpan ikut hilang.
    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            const message = {
                403: 'Akses ditolak atau konfirmasi password sudah berakhir. Halaman dimuat ulang.',
                419: 'Sesi berakhir, mungkin akun ini login di perangkat lain. Halaman dimuat ulang.',
            }[status];
            if (! message) return;

            preventDefault();
            window.ui.toast(message, 'error');
            setTimeout(() => window.location.reload(), 2500);
        });
    });
});

// Livewire menyimpan HTML halaman setelah event ini. Popup yang ikut tersimpan kembali tanpa instance
// (tombol mati, gulir terkunci), dan dialog terbuka kembali tanpa sifat modal.
document.addEventListener('livewire:navigating', () => {
    Swal?.close();
    // Popup baru dihapus setelah animasi tutupnya selesai: selesaikan sekarang.
    Swal?.getPopup()?.dispatchEvent(new Event('animationend'));
    document.querySelectorAll('dialog[open]').forEach((dialog) => dialog.close());
});

// PWA: service worker kosong (tanpa cache) agar sistem bisa dipasang; data login tidak disimpan di perangkat.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
