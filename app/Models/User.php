<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property bool $is_admin
 * @property Carbon|null $access_revoked_at
 * @property Carbon|null $access_expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Public registration is disabled. Only an account flagged as administrator may open the
     * admin panel (is_admin is NOT mass assignable: it is set by `php artisan admin:create`,
     * the seeder, or by hand in the database).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->hasPanelAccess();
    }

    /** An administrator whose access was not revoked and has not run out. Checked on every request to the panel. */
    public function hasPanelAccess(): bool
    {
        return $this->is_admin && $this->access_revoked_at === null && ($this->access_expires_at === null || $this->access_expires_at->isFuture());
    }

    /** 'active', 'limited' (active until a date), 'expired', 'revoked' or 'none' (not an administrator). */
    public function accessStatus(): string
    {
        return match (true) {
            ! $this->is_admin => 'none',
            $this->access_revoked_at !== null => 'revoked',
            $this->access_expires_at !== null && $this->access_expires_at->isPast() => 'expired',
            $this->access_expires_at !== null => 'limited',
            default => 'active',
        };
    }

    /**
     * Administrators who can enter the panel right now.
     *
     * @param  Builder<static>  $query
     */
    public function scopeActiveAdmins(Builder $query): void
    {
        $query->where('is_admin', true)->whereNull('access_revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()));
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
            'is_admin' => 'boolean',
            'access_revoked_at' => 'datetime',
            'access_expires_at' => 'datetime',
        ];
    }
}
