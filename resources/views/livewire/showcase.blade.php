<div class="space-y-6">
    <x-ui.page-header title="Komponen" description="Contoh semua komponen antarmuka. Pengalih tema ada di bilah atas.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('komponen.tamu')">Contoh halaman tamu</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card title="Tombol">
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button>Utama</x-ui.button>
            <x-ui.button variant="secondary">Sekunder</x-ui.button>
            <x-ui.button variant="danger">Bahaya</x-ui.button>
            <x-ui.button variant="ghost">Polos</x-ui.button>
            <x-ui.button size="sm">Kecil</x-ui.button>
            <x-ui.button disabled>Nonaktif</x-ui.button>
            <x-ui.button variant="ghost" :href="route('dashboard')">Tautan</x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.card title="Badge">
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.badge>Netral</x-ui.badge>
            <x-ui.badge variant="primary">Utama</x-ui.badge>
            <x-ui.badge variant="success">Berhasil</x-ui.badge>
            <x-ui.badge variant="warning">Peringatan</x-ui.badge>
            <x-ui.badge variant="danger">Bahaya</x-ui.badge>
        </div>
    </x-ui.card>

    <x-ui.card title="Alert">
        <div class="space-y-3">
            <x-ui.alert title="Informasi">Pesan informasi biasa.</x-ui.alert>
            <x-ui.alert variant="success" title="Berhasil">Data sudah tersimpan.</x-ui.alert>
            <x-ui.alert variant="warning" title="Peringatan">Periksa kembali isian sebelum melanjutkan.</x-ui.alert>
            <x-ui.alert variant="danger" title="Gagal">Data tidak bisa disimpan.</x-ui.alert>
        </div>
    </x-ui.card>

    <x-ui.card title="Formulir">
        <form wire:submit="save" novalidate class="max-w-xl space-y-4">
            <x-ui.input wire:model="form.name" label="Nama" hint="Wajib diisi." required />
            <x-ui.input wire:model="form.email" type="email" label="Email" placeholder="nama@contoh.test" />
            <x-ui.input name="kode" label="Kode (nonaktif)" value="TPL-001" disabled />
            <x-ui.select wire:model="form.role" label="Peran" placeholder="Pilih peran" :options="['admin' => 'Admin', 'operator' => 'Operator']" />
            <x-ui.textarea wire:model="form.note" label="Catatan" />

            <fieldset>
                <legend class="text-sm font-medium">Kanal notifikasi</legend>
                <x-ui.checkbox wire:model="form.channels" value="email" label="Email" />
                <x-ui.checkbox wire:model="form.channels" value="aplikasi" label="Di aplikasi" />
            </fieldset>

            <x-ui.toggle wire:model="form.active" label="Aktif" />
            <x-ui.file name="lampiran" label="Lampiran" hint="Contoh tampilan; berkas tidak diunggah." />

            <x-ui.field id="contoh-rentang" label="Kontrol kustom" hint="x-ui.field membungkus kontrol apa pun dengan label dan petunjuk.">
                <input type="range" id="contoh-rentang" aria-describedby="contoh-rentang-hint" class="block min-h-10 w-full accent-button">
            </x-ui.field>

            <x-ui.button type="submit">Simpan</x-ui.button>
        </form>
    </x-ui.card>

    <section aria-labelledby="judul-tabel" class="space-y-3">
        <h2 id="judul-tabel" class="text-base font-semibold">Tabel dan paginasi</h2>

        <x-ui.table aria-labelledby="judul-tabel">
            <x-slot:head>
                <th scope="col">No.</th>
                <th scope="col">Nama</th>
                <th scope="col">Status</th>
            </x-slot:head>

            @foreach ($rows as $row)
                <tr wire:key="baris-{{ $row['number'] }}">
                    <td>{{ $row['number'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>
                        <x-ui.badge :variant="$row['active'] ? 'success' : 'neutral'">{{ $row['active'] ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $rows->links(data: ['scrollTo' => '#judul-tabel']) }}
    </section>

    <x-ui.card title="Empty state">
        <x-ui.empty-state title="Belum ada data" description="Tambahkan data pertama untuk memulai.">
            <x-slot:action>
                <x-ui.button size="sm">Tambah data</x-ui.button>
            </x-slot:action>
        </x-ui.empty-state>
    </x-ui.card>

    <x-ui.card title="Kolom">
        <x-ui.columns>
            <x-ui.card title="Kiri"><p class="text-sm text-muted">Satu kolom, dua kolom mulai lebar xl.</p></x-ui.card>
            <x-ui.card title="Kanan"><p class="text-sm text-muted">Kartu selebar penuh memakai xl:col-span-2.</p></x-ui.card>
        </x-ui.columns>
    </x-ui.card>

    <x-ui.card title="Item menu">
        <nav aria-label="Contoh item menu" class="max-w-64 space-y-1 rounded-card bg-sidebar p-3 text-sidebar-fg">
            <x-ui.nav-item :href="route('komponen')" icon="blocks" :active="true">Menu aktif</x-ui.nav-item>
            <x-ui.nav-item :href="route('dashboard')" icon="layout-dashboard">Menu biasa</x-ui.nav-item>
            <x-ui.nav-item :href="route('dashboard')" icon="file-text">{{ $longName }}</x-ui.nav-item>
        </nav>
    </x-ui.card>

    <x-ui.card title="Modal dan konfirmasi">
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button x-on:click="$dispatch('open-modal', { name: 'contoh' })">Buka modal</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="window.ui.confirm({ title: 'Kirim data contoh?', text: 'Data akan dikirim ke penerima.' }).then((ok) => ok && window.ui.toast('Data contoh dikirim'))">Konfirmasi biasa</x-ui.button>
            <x-ui.button variant="danger" x-on:click="window.ui.confirm({ title: 'Hapus data contoh?', text: 'Tindakan ini tidak bisa dibatalkan.', confirmText: 'Ya, hapus', danger: true }).then((ok) => ok && window.ui.toast('Data contoh dihapus'))">Konfirmasi berbahaya</x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.card title="Toast">
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button variant="secondary" x-on:click="window.ui.toast('Data tersimpan')">Berhasil</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="window.ui.toast('Data gagal disimpan', 'error')">Gagal</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="window.ui.toast('Kuota hampir penuh', 'warning')">Peringatan</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="window.ui.toast('<b>x</b>', 'info')">Teks berisi HTML</x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.card :title="$longName">
        <div class="space-y-3">
            <p class="text-sm wrap-anywhere">Nama yang sangat panjang tidak boleh menggeser halaman: {{ $longName }}</p>
            <x-ui.badge variant="primary">{{ $longName }}</x-ui.badge>
            <x-ui.alert>{{ $longName }}</x-ui.alert>
        </div>
    </x-ui.card>

    <x-ui.modal name="contoh" title="Contoh modal">
        <x-ui.input name="catatan_modal" label="Catatan singkat" hint="Tekan Escape, tombol tutup, atau klik latar untuk menutup." />

        <x-slot:footer>
            <x-ui.button wire:click="saveModal">Simpan</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'contoh' })">Batal</x-ui.button>
            <x-ui.button variant="ghost" x-on:click="window.ui.confirm({ title: 'Buang catatan?', danger: true }).then((ok) => ok && $dispatch('close-modal', { name: 'contoh' }))">Buang</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
