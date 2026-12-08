@php
    $actions = \App\Services\Access::LABELS;
@endphp

<div class="space-y-6">
    <x-ui.page-header title="User" description="Kelola akun, role, dan hak khusus.">
        @can('access', ['users', 'create'])
            <x-slot:actions>
                <x-ui.button wire:click="create"><x-lucide-plus class="size-4" aria-hidden="true" /> Tambah user</x-ui.button>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <x-ui.input wire:model.live.debounce.300ms="search" type="search" label="Cari nama atau email" class="max-w-sm" />

    @if ($users->isEmpty())
        <x-ui.empty-state title="Tidak ada user" description="Ubah kata pencarian." icon="users" />
    @else
        <x-ui.table label="Daftar user">
            <x-slot:head>
                <th scope="col">Nama</th>
                <th scope="col">Email</th>
                <th scope="col">Role</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Aksi</span></th>
            </x-slot:head>

            @foreach ($users as $user)
                <tr wire:key="user-{{ $user->id }}">
                    <td class="font-medium">{{ $user->name }}</td>
                    <td>
                        <span class="break-all">{{ $user->email }}</span>
                        @unless ($user->hasVerifiedEmail())
                            <x-ui.badge variant="warning">Belum terverifikasi</x-ui.badge>
                        @endunless
                    </td>
                    <td>{{ $user->role->name }}</td>
                    <td><x-ui.badge :variant="$user->is_active ? 'success' : 'neutral'">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
                    <td>
                        @if (in_array($user->id, $manageable, true))
                            @php($self = $user->is(auth()->user()))
                            <div class="flex justify-end gap-1">
                                @can('access', ['users', 'update'])
                                    <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $user->id }})" aria-label="Ubah {{ $user->name }}" title="Ubah">
                                        <x-lucide-pencil class="size-4" aria-hidden="true" />
                                    </x-ui.button>

                                    @unless ($self)
                                        <x-ui.button variant="ghost" size="sm" wire:click="editPermissions({{ $user->id }})" aria-label="Hak khusus {{ $user->name }}" title="Hak khusus">
                                            <x-lucide-key-round class="size-4" aria-hidden="true" />
                                        </x-ui.button>
                                        <x-ui.button variant="ghost" size="sm" wire:click="toggleActive({{ $user->id }})" aria-label="{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }} {{ $user->name }}" title="{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                            <x-dynamic-component :component="$user->is_active ? 'lucide-user-x' : 'lucide-user-check'" class="size-4" aria-hidden="true" />
                                        </x-ui.button>
                                    @endunless
                                @endcan

                                @if (! $self && auth()->user()->role->is_superadmin && $user->two_factor_secret !== null)
                                    <x-ui.button variant="ghost" size="sm" data-name="{{ $user->name }}" aria-label="Reset 2FA {{ $user->name }}" title="Reset 2FA"
                                        x-on:click="if (await ui.confirm({ title: 'Reset 2FA?', text: '2FA milik ' + $el.dataset.name + ' akan dimatikan.', confirmText: 'Reset', danger: true })) $wire.resetTwoFactor({{ $user->id }})">
                                        <x-lucide-shield-off class="size-4" aria-hidden="true" />
                                    </x-ui.button>
                                @endif

                                @can('access', ['users', 'delete'])
                                    @unless ($self)
                                        <x-ui.button variant="ghost" size="sm" data-name="{{ $user->name }}" aria-label="Hapus {{ $user->name }}" title="Hapus"
                                            x-on:click="if (await ui.confirm({ title: 'Hapus user?', text: $el.dataset.name + ' akan dihapus permanen.', confirmText: 'Hapus', danger: true })) $wire.delete({{ $user->id }})">
                                            <x-lucide-trash-2 class="size-4 text-danger" aria-hidden="true" />
                                        </x-ui.button>
                                    @endunless
                                @endcan
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $users->links() }}
    @endif

    <x-ui.modal name="user-form" :title="$editingId ? 'Ubah user' : 'Tambah user'">
        <form id="user-form" wire:submit="save" class="space-y-4">
            <x-ui.input wire:model="form.name" label="Nama" autocomplete="off" required />
            <x-ui.input wire:model="form.email" type="email" label="Email" autocomplete="off" required />
            <x-ui.input wire:model="form.password" type="password" label="Password" autocomplete="new-password" meter
                :hint="$editingId ? 'Kosongkan jika tidak diganti.' : 'Minimal 8 karakter dengan huruf besar, huruf kecil, angka, dan simbol.'" />
            @if ($editingId === auth()->id())
                <x-ui.input wire:model="currentPassword" type="password" label="Password saat ini" hint="Diperlukan untuk mengubah email atau password akun sendiri." autocomplete="current-password" />
            @endif
            <x-ui.select wire:model="form.role_id" label="Role" placeholder="Pilih role" :options="$roles" required />
            <x-ui.toggle wire:model="form.is_active" label="Akun aktif" />
        </form>

        <x-slot:footer>
            <x-ui.button type="submit" form="user-form">Simpan</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'user-form' })">Batal</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="user-permissions" title="Hak khusus" class="sm:max-w-3xl">
        <form id="user-permissions" wire:submit="savePermissions" class="space-y-4">
            <p class="text-sm text-muted">Pilihan di sini menimpa hak dari role. Tanpa hak lihat, hak lain tidak berlaku.</p>

            @foreach ($menus as $menu)
                <fieldset wire:key="permission-{{ $menu->id }}" class="grid gap-3 sm:grid-cols-4">
                    <legend class="mb-1 text-sm font-semibold">{{ $menu->name }}</legend>
                    @foreach ($actions as $action => $label)
                        <x-ui.select wire:model="overrides.{{ $menu->id }}.{{ $action }}" :label="$label" aria-label="{{ $menu->name }}: {{ $label }}">
                            <option value="">Ikuti role ({{ ($fromRole[$menu->key][$action] ?? false) ? 'ya' : 'tidak' }})</option>
                            <option value="1">Izinkan</option>
                            <option value="0">Tolak</option>
                        </x-ui.select>
                    @endforeach
                </fieldset>
            @endforeach
        </form>

        <x-slot:footer>
            <x-ui.button type="submit" form="user-permissions">Simpan</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'user-permissions' })">Batal</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
