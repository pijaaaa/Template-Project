<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['filename', 'size', 'status', 'source', 'user_id', 'user_name', 'error'])]
class Backup extends Model
{
    use LogsActivity;

    public const STATUSES = ['running' => 'Berjalan', 'success' => 'Berhasil', 'failed' => 'Gagal'];

    public function path(): string
    {
        // basename: nama dari database tidak boleh keluar dari folder backup.
        return rtrim(config('backup.path'), '/\\').DIRECTORY_SEPARATOR.basename($this->filename);
    }

    public function activityModule(): string
    {
        return 'backups';
    }

    public function activityLabel(): string
    {
        return $this->filename;
    }

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
