<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use HasFactory;
    use HasPublicId;

    protected $fillable = [
        'public_id',
        'name',
        'slug',
        'status',
        'timezone',
        'billing_email',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'account_members')
            ->withPivot(['role_id', 'status', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(AccountMember::class);
    }

    public function usageCounters(): HasMany
    {
        return $this->hasMany(UsageCounter::class);
    }

    public function sendingLimit(): HasMany
    {
        return $this->hasMany(SendingLimit::class);
    }
}

