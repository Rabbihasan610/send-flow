<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuppressionEntry extends Model
{
    use BelongsToAccount;
    use HasFactory;

    protected $table = 'suppression_list';

    protected $fillable = [
        'account_id',
        'email',
        'reason',
        'source',
        'email_message_id',
        'added_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'added_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id');
    }
}

