<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\HasPublicId;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens;
    use HasFactory;
    use HasPublicId;
    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'public_id',
        'name',
        'email',
        'password',
        'status',
        'active_account_id',
        'last_login_at',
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
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function accountMemberships(): HasMany
    {
        return $this->hasMany(AccountMember::class);
    }

    public function activeMembership(): HasOne
    {
        return $this->hasOne(AccountMember::class, 'account_id', 'active_account_id')
            ->whereColumn('account_members.user_id', 'users.id');
    }

    public function accounts(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'account_members')
            ->withPivot(['role_id', 'status', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    public function activeAccount(): ?Account
    {
        if (! $this->active_account_id) {
            return null;
        }

        return $this->accounts()->where('accounts.id', $this->active_account_id)->first();
    }

    public function roleNameInActiveAccount(): ?string
    {
        $membership = $this->accountMemberships()
            ->with('role')
            ->where('account_id', $this->active_account_id)
            ->where('status', 'active')
            ->first();

        return $membership?->role?->name;
    }

    public function hasRoleInActiveAccount(array|string $roles): bool
    {
        $requested = (array) $roles;
        $roleName = $this->roleNameInActiveAccount();

        return $roleName !== null && in_array($roleName, $requested, true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: static fn (string $value): string => mb_strtolower(trim($value)),
        );
    }
}
