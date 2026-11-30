{{-- Inline dan sebelum stylesheet supaya tema terpasang sebelum halaman digambar. --}}
<script data-navigate-once>
    (() => {
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const clean = (value) => (['light', 'dark', 'system'].includes(value) ? value : 'system');

        // Pilihan juga disimpan di memori agar tetap berlaku saat localStorage diblokir.
        let mode = 'system';
        try {
            mode = clean(localStorage.getItem('theme'));
        } catch (error) {}

        const apply = () => {
            const dark = mode === 'dark' || (mode === 'system' && media.matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        };

        window.theme = {
            get: () => mode,
            set: (value) => {
                mode = clean(value);
                try {
                    localStorage.setItem('theme', mode);
                } catch (error) {}
                apply();
            },
        };

        apply();
        media.addEventListener('change', apply);
        // wire:navigate menimpa atribut <html>: onSwap memasang ulang sebelum halaman baru digambar.
        document.addEventListener('livewire:navigating', (event) => event.detail.onSwap(apply));
        document.addEventListener('livewire:navigated', apply);
    })();
</script>
