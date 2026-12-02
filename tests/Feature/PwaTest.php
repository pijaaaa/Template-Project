<?php

use App\Models\Setting;
use App\Models\User;
use App\Support\Brand;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
});

it('manifest memuat nama sistem dan ikon 192 dan 512', function () {
    Setting::put('app_name', 'Sistem Uji');
    Brand::apply();

    $json = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();

    expect($json['name'])->toBe('Sistem Uji')
        ->and($json['display'])->toBe('standalone')
        ->and(collect($json['icons'])->pluck('sizes')->all())->toBe(['192x192', '512x512']);
});

it('ikon PWA berupa PNG persegi, hanya ukuran yang diizinkan', function () {
    $png = $this->get('/pwa/icon-192.png')->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();

    expect(getimagesizefromstring($png)[0])->toBe(192);
    $this->get('/pwa/icon-100.png')->assertNotFound();
});

it('head memuat tautan manifest di halaman login dan aplikasi', function () {
    $this->get('/login')->assertSee('rel="manifest"', false);
    $this->actingAs(User::sole())->get('/')->assertSee('rel="manifest"', false)->assertSee('name="theme-color"', false);
});
