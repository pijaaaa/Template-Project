<x-layouts::guest title="Contoh halaman tamu">
    <x-ui.page-header title="Masuk" description="Contoh tampilan; formulir ini tidak mengirim apa pun." />

    {{-- method="dialog" di luar <dialog>: submit tidak mengirim apa pun. --}}
    <form method="dialog" class="space-y-4">
        <x-ui.input name="email" type="email" label="Email" autocomplete="off" />
        <x-ui.input name="password" type="password" label="Password" autocomplete="off" />
        <x-ui.checkbox name="ingat" label="Ingat saya" />
        <x-ui.button type="submit" class="w-full">Masuk</x-ui.button>
    </form>

    <x-ui.button variant="ghost" :href="route('komponen')">Kembali ke halaman komponen</x-ui.button>
</x-layouts::guest>
