<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ComponentAttributeBag;

/** Logika bersama komponen form `x-ui.*`. */
final class FormControl
{
    /** Kelas kontrol berbingkai: input, select, textarea, file. */
    public const CLASSES = 'block w-full min-h-10 rounded-control border border-line-strong bg-surface px-3 py-2 text-base text-ink placeholder:text-muted aria-[invalid=true]:border-danger disabled:cursor-not-allowed disabled:bg-surface-2 sm:text-sm';

    /**
     * Melengkapi atribut kontrol dengan name, id, dan atribut ARIA.
     *
     * @param  bool  $idPerValue  checkbox dan toggle: beberapa kotak berbagi name, dibedakan oleh value.
     * @return array{?string, ?string, ComponentAttributeBag} name, id, atribut
     */
    public static function make(ComponentAttributeBag $attributes, ?string $name, ?string $id, ?string $hint, ?ViewErrorBag $errors, bool $idPerValue = false): array
    {
        $name = $name ?: $attributes->whereStartsWith('wire:model')->first();
        $value = $attributes->get('value');

        if (! $id && $idPerValue && $name && $value !== null && $value !== false) {
            $value = (string) $value;
            $slug = Str::slug($value);
            // Slug yang mengubah value bisa kembar ("a.b" dan "ab") atau kosong; "_" tidak pernah muncul di slug.
            $id = self::id($name, null).'-'.($slug === $value ? $slug : $slug.'_'.hash('xxh64', $value));
        }

        $id = self::id($name, $id);
        $invalid = self::error($name, $errors) !== '';

        $describedBy = implode(' ', array_filter([
            $id && $invalid ? "{$id}-error" : null,
            $id && filled($hint) ? "{$id}-hint" : null,
            $attributes->get('aria-describedby'),
        ]));

        return [$name, $id, $attributes->except('aria-describedby')->merge([
            'id' => $id,
            'name' => $name,
            'aria-invalid' => $invalid ? 'true' : null,
            'aria-describedby' => $describedBy ?: null,
        ])];
    }

    public static function id(?string $name, ?string $id): ?string
    {
        return $id ?: (str_replace(['.', '[', ']'], '-', (string) $name) ?: null);
    }

    /** Pesan error pertama, atau string kosong. */
    public static function error(?string $name, ?ViewErrorBag $errors): string
    {
        // Nama array HTML (items[0][qty]) dicatat validator sebagai items.0.qty.
        $key = rtrim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');

        return $key === '' ? '' : (string) $errors?->first($key);
    }
}
