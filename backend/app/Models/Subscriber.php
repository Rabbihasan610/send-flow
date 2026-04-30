<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscriber extends Model
{
    use BelongsToAccount;
    use HasFactory;

    protected $fillable = [
        'account_id',
        'email',
        'normalized_email',
        'status',
        'opt_in_at',
        'opt_in_ip',
        'unsubscribed_at',
        'tags_json',
    ];

    protected function casts(): array
    {
        return [
            'opt_in_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'tags_json' => 'array',
        ];
    }
}

