<?php

use App\Models\ActivityLog;
use App\Services\FileVault;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    menu('laporan');
});

function simpan(string $isi = '<script>alert(1)</script>', string $nama = 'catatan résumé.html')
{
    return app(FileVault::class)->store(UploadedFile::fake()->createWithContent($nama, $isi), 'laporan');
}

it('meminta login', function () {
    $this->get('/files/'.simpan()->uuid)->assertRedirect(route('login'));
});

it('menolak user tanpa hak lihat menu pemilik file', function () {
    $file = simpan();

    $this->actingAs(userDengan())->get("/files/$file->uuid")->assertForbidden();

    expect(ActivityLog::where('action', 'download')->count())->toBe(0);
});

it('mengirim isi asli sebagai lampiran dan mencatatnya sekali', function () {
    $file = simpan();
    $this->actingAs($user = userDengan(['laporan' => ['view']]));

    $balasan = $this->get("/files/$file->uuid")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($balasan->streamedContent())->toBe('<script>alert(1)</script>')
        ->and($balasan->headers->get('Content-Disposition'))->toStartWith('attachment;')->toContain('resume.html', "filename*=utf-8''catatan%20r%C3%A9sum%C3%A9.html");

    $log = ActivityLog::where('action', 'download')->sole();
    expect($log->only('user_id', 'module', 'description'))->toBe(['user_id' => $user->id, 'module' => 'laporan', 'description' => "Mengunduh file $file->uuid"])
        ->and(ActivityLog::get()->toJson())->not->toContain('sum.html')
        ->and(ActivityLog::where('action', 'viewed')->count())->toBe(0);
});

it('hanya menampilkan gambar secara langsung', function (string $nama, string $isi, string $disposisi) {
    $file = simpan($isi, $nama);

    $balasan = $this->actingAs(superAdmin())->get("/files/$file->uuid")->assertOk();

    expect($balasan->headers->get('Content-Disposition'))->toStartWith($disposisi);
})->with([
    'png' => ['a.png', fn () => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 'inline'],
    'svg' => ['a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'attachment'],
    'html bernama png' => ['a.png', '<!DOCTYPE html><html><script>alert(1)</script></html>', 'attachment'],
]);

it('tetap bisa mengunduh nama yang berisi garis miring atau hanya simbol', function (string $nama) {
    $file = simpan('abc');
    $file->forceFill(['name' => $nama])->save();

    $this->actingAs(superAdmin())->get("/files/$file->uuid")->assertOk();
})->with(['a/b\\c.txt', '📄', '100%.txt', "baris\nbaru.txt"]);

it('tidak mengirim apa pun dari file yang rusak', function () {
    $file = simpan('isi yang akan dirusak');
    Storage::disk('local')->put($file->path, 'sampah');

    $this->actingAs(superAdmin())->get("/files/$file->uuid")
        ->assertStatus(500)->assertSee('File tidak bisa dibuka.')->assertDontSee('vault/');

    expect(ActivityLog::where('action', 'download')->count())->toBe(0);
});

it('menjawab 404 untuk file yang tidak ada', function () {
    $this->actingAs(superAdmin())->get('/files/tidak-ada')->assertNotFound();
});
