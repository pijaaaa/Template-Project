<?php

use Barryvdh\DomPDF\Facade\Pdf;
use DeviceDetector\DeviceDetector;
use Livewire\Component;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

it('registrasi publik tertutup', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register')->assertNotFound();
});

it('livewire merender komponen', function () {
    Livewire::test(new class extends Component
    {
        public function render(): string
        {
            return '<div>ok</div>';
        }
    })->assertSee('ok');
});

it('captcha menghasilkan gambar', function () {
    $response = $this->get('/captcha/default')->assertOk();

    expect($response->headers->get('content-type'))->toStartWith('image/');
});

it('dompdf membuat PDF', function () {
    expect(Pdf::loadHTML('<p>Halo</p>')->output())->toStartWith('%PDF');
});

it('excel membuat xlsx', function () {
    $export = new class implements FromArray
    {
        public function array(): array
        {
            return [['a', 'b']];
        }
    };

    expect(Excel::raw($export, ExcelType::XLSX))->toStartWith('PK');
});

it('device detector mengenali browser dan OS', function () {
    $detector = new DeviceDetector('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36');
    $detector->parse();

    expect($detector->getClient('name'))->toBe('Chrome')
        ->and($detector->getOs('name'))->toBe('Windows');
});
