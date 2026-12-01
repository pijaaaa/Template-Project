<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/** Pekerjaan go-live yang tidak bisa diperiksa sistem; baris ada berarti sudah dikerjakan. */
#[Table('golive_checks')]
#[Fillable(['target', 'item', 'note', 'user_id', 'user_name'])]
class GoLiveCheck extends Model
{
    use LogsActivity;

    public const ITEMS = [
        'dns' => ['label' => 'DNS mengarah ke server', 'hint' => 'Domain sudah menunjuk ke alamat IP server ini.'],
        'certificate' => ['label' => 'Sertifikat HTTPS terpasang', 'hint' => 'Berlaku untuk domain yang dipakai dan diperpanjang otomatis.'],
        'key_backup' => ['label' => 'Kunci enkripsi dicadangkan terpisah', 'hint' => 'Salin storage/app/keys/file.key ke tempat aman di luar server dan di luar git.'],
        'offsite_backup' => ['label' => 'Salinan backup di luar server', 'hint' => 'Backup di server yang sama ikut hilang bila servernya rusak.'],
        'restore' => ['label' => 'Restore backup sudah dicoba', 'hint' => 'Ikuti langkah restore di README pada database percobaan.'],
        'autostart' => ['label' => 'Scheduler dan queue worker hidup setelah server restart', 'hint' => 'Cron dan Supervisor (atau layanan sejenis) aktif saat server menyala.'],
        'proxy' => ['label' => 'Reverse proxy sudah diatur atau tidak dipakai', 'hint' => 'Di belakang proxy atau load balancer, atur trustProxies agar alamat IP pengunjung benar.'],
    ];

    public function activityModule(): string
    {
        return 'golive';
    }

    public function activityType(): string
    {
        return 'Item go-live';
    }

    public function activityLabel(): string
    {
        return "$this->item ($this->target)";
    }
}
