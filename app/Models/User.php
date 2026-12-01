<?php

namespace App\Models;

use App\Models\Concerns\FlushesAccess;
use App\Models\Concerns\LogsActivity;
use App\Notifications\ResetPasswordQueued;
use App\Services\Access;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password', 'role_id', 'is_active', 'theme'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use FlushesAccess, HasFactory, LogsActivity, Notifiable, TwoFactorAuthenticatable;

    protected $attributes = ['is_active' => true, 'theme' => 'system'];

    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty('role_id') || ($user->isDirty('is_active') && ! $user->is_active)) {
                $user->protectLastSuperAdmin();
            }
        });

        static::deleting(fn (User $user) => $user->protectLastSuperAdmin());
    }

    // Dalam transaksi agar kunci pemeriksaan Super Admin terakhir berlaku sampai perubahan tersimpan.
    public function save(array $options = []): bool
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn () => parent::delete());
    }

    // User nonaktif tidak dikirimi link; balasan halamannya tetap sama.
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if ($this->is_active) {
            $this->notify(new ResetPasswordQueued($token));
        }
    }

    /** Cocok persis tanpa beda besar-kecil: collation MySQL menyamakan huruf beraksen. */
    public static function findByEmail(string $email): ?self
    {
        $user = self::where('email', $email)->first();

        return $user && Str::lower($user->email) === Str::lower($email) ? $user : null;
    }

    public function hasAccess(string $menu, string $action = 'view'): bool
    {
        return app(Access::class)->can($this, $menu, $action);
    }

    /**
     * Panggil setelah user mengganti passwordnya sendiri: tanpa ini AuthenticateSession
     * masih menyimpan hash lama dan mengeluarkan sesi yang sedang dipakai.
     */
    public function keepCurrentSession(): void
    {
        session()->forget('password_hash_'.Auth::getDefaultDriver());
    }

    private function protectLastSuperAdmin(): void
    {
        if (app(Access::class)->isLastActiveSuperAdmin($this)) {
            throw ValidationException::withMessages([
                'user' => 'Super Admin aktif terakhir tidak bisa dihapus, dinonaktifkan, atau diganti rolenya.',
            ]);
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserMenuPermission::class);
    }

    public function activityModule(): string
    {
        return 'users';
    }

    public function activityCascade(): array
    {
        return ['overrides' => $this->permissionOverrides()->with('menu')->get()
            ->mapWithKeys(fn (UserMenuPermission $row) => [$row->menu->key => $row->only('can_view', 'can_create', 'can_update', 'can_delete')])->all()];
    }
}
