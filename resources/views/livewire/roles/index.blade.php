<div class="space-y-6">
    <x-ui.page-header title="Role" description="Kelompok hak akses untuk user.">
        @can('access', ['roles', 'create'])
            <x-slot:actions>
                <x-ui.button wire:click="create"><x-lucide-plus class="size-4" aria-hidden="true" /> Tambah role</x-ui.button>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <x-ui.table label="Daftar role">
        <x-slot:head>
            <th scope="col">Nama</th>
            <th scope="col">Jumlah user</th>
            <th scope="col">2FA</th>
            <th scope="col"><span class="sr-only">Aksi</span></th>
        </x-slot:head>

        @foreach ($roles as $role)
            <tr wire:key="role-{{ $role->id }}">
                <td class="font-medium">{{ $role->name }}</td>
                <td>{{ $role->users_count }}</td>
                <td><x-ui.badge :variant="$role->require_2fa ? 'primary' : 'neutral'">{{ $role->require_2fa ? 'Wajib' : 'Opsional' }}</x-ui.badge></td>
                <td>
                    <div class="flex justify-end gap-1">
                        <x-ui.button variant="ghost" size="sm" :href="route('roles.permissions', $role)" wire:navigate aria-label="Hak akses {{ $role->name }}" title="Hak akses">
                            <x-lucide-key-round class="size-4" aria-hidden="true" />
                        </x-ui.button>

                        @if (in_array($role->id, $editable, true))
                            @can('access', ['roles', 'update'])
                                <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $role->id }})" aria-label="Ubah {{ $role->name }}" title="Ubah">
                                    <x-lucide-pencil class="size-4" aria-hidden="true" />
                                </x-ui.button>
                            @endcan

                            @can('access', ['roles', 'delete'])
                                @unless ($role->is_superadmin)
                                    <x-ui.button variant="ghost" size="sm" data-name="{{ $role->name }}" aria-label="Hapus {{ $role->name }}" title="Hapus"
                                        x-on:click="if (await ui.confirm({ title: 'Hapus role?', text: $el.dataset.name + ' akan dihapus.', confirmText: 'Hapus', danger: true })) $wire.delete({{ $role->id }})">
                                        <x-lucide-trash-2 class="size-4 text-danger" aria-hidden="true" />
                                    </x-ui.button>
                                @endunless
                            @endcan
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>

    {{ $roles->links() }}

    <x-ui.modal name="role-form" :title="$editingId ? 'Ubah role' : 'Tambah role'">
        <form id="role-form" wire:submit="save" class="space-y-4">
            <x-ui.input wire:model="form.name" label="Nama role" autocomplete="off" required />
            <x-ui.toggle wire:model="form.require_2fa" label="Wajib 2FA" hint="User role ini harus mengaktifkan 2FA sebelum membuka halaman lain." />
        </form>

        <x-slot:footer>
            <x-ui.button type="submit" form="role-form">Simpan</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'role-form' })">Batal</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
