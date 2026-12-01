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

        // User login: pilihan di akun mengalahkan pilihan di browser, dan disalin agar halaman login mengikutinya.
        const account = () => document.querySelector('meta[name="theme-preference"]');
        if (account()) {
            mode = clean(account().content);
            try {
                localStorage.setItem('theme', mode);
            } catch (error) {}
        }

        const saveToAccount = () => {
            const meta = account();
            if (! meta) return;

            meta.content = mode;
            // Kegagalan jaringan diabaikan: pilihan tetap berlaku di browser ini.
            fetch(meta.dataset.url, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ theme: mode }),
            }).catch(() => {});
        };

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
                saveToAccount();
                window.dispatchEvent(new CustomEvent('theme-changed', { detail: mode }));
            },
        };

        apply();
        media.addEventListener('change', apply);
        // wire:navigate menimpa atribut <html>: onSwap memasang ulang sebelum halaman baru digambar.
        document.addEventListener('livewire:navigating', (event) => event.detail.onSwap(apply));
        document.addEventListener('livewire:navigated', apply);
    })();
</script>
