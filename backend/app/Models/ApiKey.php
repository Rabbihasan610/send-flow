<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ApiKey extends Model
{
    use BelongsToAccount;
    use HasFactory;

    protected $fillable = [
        'account_id',
        'name',
        'prefix',
        'hashed_key',
        'scopes_json',
        'last_used_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes_json' => 'array',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}

