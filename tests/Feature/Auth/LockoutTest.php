<?php

use App\Models\LoginHistory;
use App\Services\LoginLock;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    keamanan(['max_attempts' => 3, 'lock_minutes' => 10]);
});

/** Pesan error email dari satu percobaan login, atau null bila berhasil. */
function coba(string $email, string $password = 'salah-sekali', string $ip = '10.0.0.1'): ?string
{
    session()->forget('errors');
    test()->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['email' => $email, 'password' => $password]);
    // Session Laravel 13 diserialisasi JSON: error bisa kembali sebagai array.
    $errors = session('errors');
    $pesan = is_array($errors) ? data_get($errors, 'default.messages.email.0') : $errors?->first('email');
    if (auth()->check()) {
        test()->post('/logout');
    }

    return $pesan;
}

function terkunci(int $menit): string
{
    return "Terlalu banyak percobaan gagal. Coba lagi dalam $menit menit.";
}

it('mengunci setelah batas, juga untuk password yang benar, lalu membuka setelah waktunya', function () {
    $user = userDengan(['dashboard' => ['view']]);

    expect([coba($user->email), coba($user->email), coba($user->email)])->toBe(array_fill(0, 3, __('auth.failed')))
        ->and(coba($user->email, 'password'))->toBe(terkunci(10));

    $this->travel(9)->minutes();
    expect(coba($user->email, 'password'))->toBe(terkunci(1));

    // Percobaan saat terkunci tidak memperpanjang.
    $this->travel(61)->seconds();
    expect(coba($user->email, 'password'))->toBeNull();

    // Hitungan mulai dari nol.
    expect([coba($user->email), coba($user->email)])->toBe(array_fill(0, 2, __('auth.failed')))
        ->and(coba($user->email, 'password'))->toBeNull();
});

it('memperlakukan email tak terdaftar persis sama', function () {
    $user = userDengan();
    $urutan = fn (string $email, string $ip) => array_map(fn () => coba($email, 'salah-sekali', $ip), range(1, 5));

    expect($urutan('tidak.ada@contoh.test', '10.0.0.2'))->toBe($urutan($user->email, '10.0.0.3'));
});

it('tidak memberi hitungan baru untuk huruf besar atau spasi', function () {
    $user = userDengan(attributes: ['email' => 'sasaran@contoh.test']);

    coba('sasaran@contoh.test');
    coba('SASARAN@Contoh.test');
    coba('  sasaran@contoh.test  ');

    expect(coba('sasaran@contoh.test', 'password'))->toBe(terkunci(10));
});

// Collation MySQL menganggap huruf beraksen sama: tidak boleh jadi jalan pintas atau pembeda.
it('tidak menerima varian beraksen sebagai akun yang sama', function () {
    userDengan(attributes: ['email' => 'sasaran@contoh.test']);

    expect(coba('sásaran@contoh.test', 'password'))->toBe(__('auth.failed'));

    coba('sásaran@contoh.test');
    coba('sásaran@contoh.test');
    expect(coba('sasaran@contoh.test', 'password'))->toBe(terkunci(10));
});

it('menghapus hitungan setelah berhasil login', function () {
    $user = userDengan(['dashboard' => ['view']]);

    coba($user->email);
    coba($user->email);
    expect(coba($user->email, 'password'))->toBeNull();
    coba($user->email);
    coba($user->email);

    expect(coba($user->email, 'password'))->toBeNull();
});

it('melupakan kegagalan yang sudah lebih lama dari lama kunci', function () {
    $user = userDengan(['dashboard' => ['view']]);

    coba($user->email);
    coba($user->email);
    $this->travel(11)->minutes();
    coba($user->email);
    coba($user->email);

    expect(coba($user->email, 'password'))->toBeNull();
});

it('menghitung percobaan sebelum memeriksa password', function () {
    // Percobaan serentak tidak boleh semuanya lolos pemeriksaan "belum terkunci".
    $lock = app(LoginLock::class);

    expect([$lock->hit('a@contoh.test', '1.1.1.1'), $lock->hit('a@contoh.test', '1.1.1.1'), $lock->hit('a@contoh.test', '1.1.1.1')])->toBe([0, 0, 0])
        ->and($lock->hit('a@contoh.test', '1.1.1.1'))->toBe(10);
});

it('memblokir satu IP yang mencoba banyak email setelah empat kali batas', function () {
    $user = userDengan(['dashboard' => ['view']]);

    foreach (range(1, 12) as $ke) {
        expect(coba("asing$ke@contoh.test", 'x', '10.9.9.9'))->toBe(__('auth.failed'));
    }

    expect(coba($user->email, 'password', '10.9.9.9'))->toBe(terkunci(10))
        ->and(coba($user->email, 'password', '10.8.8.8'))->toBeNull();
});

it('tidak menghitung login berhasil terhadap batas IP', function () {
    $user = userDengan(['dashboard' => ['view']]);

    foreach (range(1, 15) as $ke) {
        expect(coba($user->email, 'password', '10.7.7.7'))->toBeNull();
    }
});

it('langsung memakai pengaturan baru', function () {
    $user = userDengan();
    keamanan(['max_attempts' => 5]);

    foreach (range(1, 4) as $ke) {
        coba($user->email);
    }
    expect(coba($user->email))->toBe(__('auth.failed'))->and(coba($user->email))->toBe(terkunci(15));
});

it('mencatat riwayat berhasil, gagal, dan logout masing-masing sekali', function () {
    $user = userDengan(['dashboard' => ['view']]);

    coba($user->email, 'tebakan-rahasia-9');
    coba($user->email, 'password');

    expect(LoginHistory::orderBy('id')->pluck('event')->all())->toBe(['failed', 'success', 'logout'])
        ->and(LoginHistory::first()->only('user_id', 'email', 'ip'))->toBe(['user_id' => $user->id, 'email' => $user->email, 'ip' => '10.0.0.1'])
        ->and(DB::table('login_histories')->get()->toJson())->not->toContain('tebakan-rahasia', 'password');
});

it('mencatat percobaan yang ditolak karena terkunci atau nonaktif', function () {
    $nonaktif = userDengan(attributes: ['is_active' => false]);
    coba($nonaktif->email, 'password');
    coba('x@contoh.test');
    coba('x@contoh.test');
    coba('x@contoh.test');
    coba('x@contoh.test');

    expect(LoginHistory::where('event', 'failed')->count())->toBe(5);
});

it('tidak error oleh email panjang, array, atau byte rusak', function (mixed $email) {
    $this->post('/login', ['email' => $email, 'password' => 'x'])->assertSessionHasErrors('email');
})->with(['panjang' => [str_repeat('a', 3000).'@x.test'], 'array' => [['a']], 'byte rusak' => ["a\xff@x.test"]]);

it('membuka kunci lewat command', function () {
    $user = userDengan(['dashboard' => ['view']]);
    coba($user->email);
    coba($user->email);
    coba($user->email);

    $this->artisan('auth:unlock', ['email' => strtoupper($user->email)])->assertSuccessful();

    expect(coba($user->email, 'password'))->toBeNull();
});

it('membuka blokir IP lewat command', function () {
    $user = userDengan(['dashboard' => ['view']]);
    foreach (range(1, 12) as $ke) {
        coba("asing$ke@contoh.test", 'x', '10.9.9.9');
    }

    $this->artisan('auth:unlock', ['email' => $user->email, '--ip' => '10.9.9.9'])->assertSuccessful();

    expect(coba($user->email, 'password', '10.9.9.9'))->toBeNull();
});

// Cookie "ingat saya" memicu event Login tanpa percobaan yang dihitung.
it('tidak mengurangi hitungan gagal lewat cookie ingat-saya', function () {
    $user = userDengan(['dashboard' => ['view']]);
    $respons = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);
    $nama = auth()->guard()->getRecallerName();
    $cookie = $respons->getCookie($nama)->getValue();
    $this->flushSession();
    auth()->forgetGuards();

    foreach (range(1, 4) as $ke) {
        coba("asing$ke@contoh.test");
        $this->flushSession();
        auth()->forgetGuards();
    }
    coba($user->email);
    auth()->forgetGuards();
    $sebelum = DB::table('login_throttles')->orderBy('key')->pluck('attempts', 'key')->all();

    $this->flushSession();
    $this->withCookie($nama, $cookie)->get('/')->assertOk();

    expect(auth()->check())->toBeTrue()
        ->and(DB::table('login_throttles')->orderBy('key')->pluck('attempts', 'key')->all())->toBe($sebelum)
        ->and(array_sum($sebelum))->toBeGreaterThan(0);
});

// INSERT IGNORE mengambil kunci bersama yang lalu saling menunggu saat dinaikkan: percobaan serentak berakhir 500.
it('mengunci baris hitungan secara eksklusif sejak awal', function () {
    DB::enableQueryLog();
    app(LoginLock::class)->hit('a@contoh.test', '1.1.1.1');
    $sql = collect(DB::getQueryLog())->pluck('query')->implode("\n");

    expect($sql)->toContain('on duplicate key update')->not->toContain('insert ignore');
});

// Hanya email terdaftar yang membayar bcrypt, jadi balasan ditahan sampai waktu minimum yang lebih lama darinya.
it('menahan balasan gagal agar waktunya tidak membedakan email terdaftar', function (string $url) {
    $mulai = microtime(true);
    $this->post($url, ['email' => 'tidak.ada@contoh.test', 'password' => 'salah-sekali']);

    expect(microtime(true) - $mulai)->toBeGreaterThanOrEqual(0.5);
})->with(['/login', '/forgot-password']);
