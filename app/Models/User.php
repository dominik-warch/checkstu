<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'color',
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
            'role' => Role::class,
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Only parents (admins) may log into the Filament data-admin panel. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin();
    }

    /** A limited helper who may only see/complete tasks assigned to them. */
    public function isGuest(): bool
    {
        return $this->role === Role::Guest;
    }

    /** How the family is listed everywhere: parents first, then kids, then guests; by name within each. */
    public function scopeFamilyOrder(Builder $query): void
    {
        $query->orderByRaw('CASE role WHEN ? THEN 0 WHEN ? THEN 1 ELSE 2 END', [Role::Admin->value, Role::Member->value])
            ->orderBy('name');
    }

    /**
     * The family as the task pickers and menus need it.
     *
     * @return array<int, array{id: int, name: string, role: string, color: ?string}>
     */
    public static function forPicker(): array
    {
        return self::familyOrder()->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role->value, 'color' => $u->color])
            ->all();
    }

    /** Occurrences attributed as completed by this user. */
    public function completedOccurrences(): HasMany
    {
        return $this->hasMany(TaskOccurrence::class, 'completed_by');
    }
}
