<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DomainIdentity extends Model
{
    use BelongsToAccount;
    use HasFactory;

    protected $fillable = [
        'account_id',
        'domain',
        'status',
        'spf_verified',
        'dkim_verified',
        'dmarc_verified',
        'dkim_tokens_json',
        'verification_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'spf_verified' => 'boolean',
            'dkim_verified' => 'boolean',
            'dmarc_verified' => 'boolean',
            'dkim_tokens_json' => 'array',
            'verification_checked_at' => 'datetime',
        ];
    }
}

