<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, MustVerifyEmail;

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification());
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'failed_login_attempts',
        'session_version',
        'estado_logueo',
        'estado_suscripcion',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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
            'failed_login_attempts' => 'integer',
            'session_version' => 'integer',
            'estado_suscripcion' => 'boolean',
        ];
    }

    /** The user's role is descriptive; assigned permissions are snapshotted separately. */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(UserActivityLog::class, 'actor_user_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->roles()->where('is_super_admin', true)->exists();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        // The dashboard selector is available to anyone who can open one of its dashboards.
        if ($permission === 'leadsya.dashboards.ver') {
            return $this->permissions()->whereIn('name', [
                'leadsya.dashboard_general.ver', 'leadsya.dashboard_gerencial.ver',
            ])->exists();
        }

        return $this->permissions()->where('name', $permission)->exists();
    }

    public function accessibleCustomerIds(): array
    {
        if ($this->isSuperAdmin()) {
            return Customer::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return DB::table('customer_user')->where('user_id', $this->id)->pluck('customer_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Restrict single-customer dashboard filters to this account's assigned customers. */
    public function customerFilter(?int $requestedId): ?int
    {
        if ($this->isSuperAdmin()) {
            return $requestedId;
        }
        $ids = $this->accessibleCustomerIds();
        if ($ids === [] && $requestedId === -1) {
            return -1;
        }
        if ($requestedId !== null) {
            abort_unless(in_array($requestedId, $ids, true), 403, 'El cliente solicitado no está asociado a tu usuario.');
            return $requestedId;
        }

        return $ids[0] ?? -1;
    }
}
