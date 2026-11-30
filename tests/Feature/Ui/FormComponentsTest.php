<?php

it('tombol bawaan', function () {
    $this->blade('<x-ui.button>Simpan</x-ui.button>')
        ->assertSee('type="button"', false)
        ->assertSee('bg-button', false)
        ->assertSee('wrap-break-word', false)
        ->assertSee('Simpan')
        ->assertDontSee('wire:loading', false);
});

it('tombol tautan', function () {
    $this->blade('<x-ui.button href="/x">Buka</x-ui.button>')
        ->assertSee('<a', false)
        ->assertSee('href="/x"', false)
        ->assertDontSee('type=', false);
});

it('tombol submit mati saat loading', function () {
    $this->blade('<x-ui.button type="submit">Kirim</x-ui.button>')
        ->assertSee('wire:loading.attr="disabled"', false);
});

it('tombol wire:click mati saat loading', function () {
    $this->blade('<x-ui.button wire:click.prevent="hapus">Hapus</x-ui.button>')
        ->assertSee('wire:click.prevent="hapus"', false)
        ->assertSee('wire:loading.attr="disabled"', false);
});

it('komponen tidak menambahkan wire:target', function () {
    $this->blade('<x-ui.button wire:click="delete(5)">Hapus</x-ui.button>')
        ->assertDontSee('wire:target', false);
});

it('hint checkbox dan toggle tampil sebagai teks bantuan', function (string $component) {
    $this->blade("<x-ui.{$component} name=\"aktif\" label=\"Aktif\" hint=\"Bisa diubah\" />")
        ->assertSee('aria-describedby="aktif-hint"', false)
        ->assertSee('id="aktif-hint"', false)
        ->assertSee('Bisa diubah')
        ->assertDontSee('hint="', false);
})->with(['checkbox', 'toggle']);

it('label terhubung', function () {
    $this->blade('<x-ui.input name="email" label="Email" />')
        ->assertSee('for="email"', false)
        ->assertSee('id="email"', false);
});

it('error wire:model bertitik', function () {
    $this->withViewErrors(['form.email' => 'Kolom email wajib diisi.'])
        ->blade('<x-ui.input label="Email" wire:model="form.email" />')
        ->assertSee('wire:model="form.email"', false)
        ->assertSee('name="form.email"', false)
        ->assertSee('id="form-email"', false)
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-describedby="form-email-error"', false)
        ->assertSee('id="form-email-error"', false)
        ->assertSee('Kolom email wajib diisi.');
});

it('error nama array dicari dengan kunci bertitik', function () {
    $this->withViewErrors(['items.0.qty' => 'Jumlah wajib diisi.'])
        ->blade('<x-ui.input name="items[0][qty]" hint="Contoh" />')
        ->assertSee('Jumlah wajib diisi.')
        ->assertSee('aria-describedby="items-0--qty--error items-0--qty--hint"', false);
});

it('error tampil di semua kontrol', function (string $component) {
    $this->withViewErrors(['form.x' => 'Wajib diisi.'])
        ->blade("<x-ui.{$component} label=\"Isian\" wire:model.live=\"form.x\" />")
        ->assertSee('for="form-x"', false)
        ->assertSee('id="form-x"', false)
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-describedby="form-x-error"', false)
        ->assertSee('Wajib diisi.');
})->with(['input', 'select', 'textarea', 'file', 'checkbox', 'toggle']);

it('tanpa error', function () {
    $this->blade('<x-ui.input name="email" label="Email" />')
        ->assertDontSee('aria-invalid', false)
        ->assertDontSee('aria-describedby', false);
});

it('hint', function () {
    $this->blade('<x-ui.input name="email" hint="Contoh" />')
        ->assertSee('aria-describedby="email-hint"', false)
        ->assertSee('id="email-hint"', false)
        ->assertSee('Contoh');
});

it('select', function () {
    $this->blade('<x-ui.select name="s" :options="[\'a\' => \'Pilihan A\']" placeholder="Pilih" />')
        ->assertSee('<option value="a"', false)
        ->assertSee('<option value="">Pilih</option>', false)
        ->assertSee('Pilihan A');
});

it('select memakai slot bila options kosong', function () {
    $this->blade('<x-ui.select name="s"><option value="b">B</option></x-ui.select>')
        ->assertSee('<option value="b">B</option>', false);
});

it('nilai di-escape', function () {
    $this->blade('<x-ui.input name="a" value=\'"><script>\' />')
        ->assertDontSee('<script>', false);

    // Nilai terikat di-escape tepat sekali.
    $this->blade('<x-ui.input name="a" :value="$value" />', ['value' => '"><script>'])
        ->assertSee('value="&quot;&gt;&lt;script&gt;"', false);
});

it('kelas tambahan dan atribut diteruskan ke kontrol', function () {
    $this->blade('<x-ui.textarea name="catatan" class="font-mono" maxlength="50" required>Isi</x-ui.textarea>')
        ->assertSee('font-mono', false)
        ->assertSee('maxlength="50"', false)
        ->assertSee('required="required"', false)
        ->assertSee('rows="4"', false)
        ->assertSee('>Isi</textarea>', false);
});

it('kotak dengan name sama mendapat id unik', function (string $component) {
    $values = ['admin', 'staff', 'a.b', 'a-b', 'ab', 'Admin', '管理', '職員', '', 1];
    $html = (string) $this->withViewErrors(['roles' => 'Pilih peran.'])->blade(
        "@foreach (\$values as \$value)<x-ui.{$component} wire:model=\"roles\" :value=\"\$value\" label=\"Peran\" />@endforeach",
        ['values' => $values],
    );

    preg_match_all('/<input[^>]* id="([^"]+)"/', $html, $ids);
    preg_match_all('/<label\s+for="([^"]+)"/', $html, $labels);
    preg_match_all('/aria-describedby="([^"]+)"/', $html, $described);
    preg_match_all('/<p\s+id="([^"]+)"/', $html, $messages);
    $errorIds = array_map(fn (string $id) => "{$id}-error", $ids[1]);

    expect(array_unique($ids[1]))->toHaveCount(count($values))
        ->and($ids[1][0])->toBe('roles-admin')
        ->and($ids[1][1])->toBe('roles-staff')
        ->and($ids[1][9])->toBe('roles-1')
        ->and($labels[1])->toBe($ids[1])
        ->and($described[1])->toBe($errorIds)
        ->and($messages[1])->toBe($errorIds);
})->with(['checkbox', 'toggle']);

it('id kotak yang diberikan pemakai dipertahankan', function () {
    $this->blade('<x-ui.checkbox name="roles" value="admin" id="peran-admin" label="Admin" />')
        ->assertSee('for="peran-admin"', false)
        ->assertSee('id="peran-admin"', false);
});

it('toggle', function () {
    $this->blade('<x-ui.toggle name="aktif" label="Aktif" />')
        ->assertSee('type="checkbox"', false)
        ->assertSee('role="switch"', false);
});

it('file', function () {
    $this->blade('<x-ui.file name="foto" accept="image/*" />')
        ->assertSee('type="file"', false)
        ->assertSee('accept="image/*"', false);
});
