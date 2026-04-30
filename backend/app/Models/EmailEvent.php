<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailEvent extends Model
{
    use BelongsToAccount;
    use HasFactory;

    protected $fillable = [
        'account_id',
        'email_message_id',
        'provider_event_id',
        'event_type',
        'event_time',
        'raw_payload_json',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'event_time' => 'datetime',
            'processed_at' => 'datetime',
            'raw_payload_json' => 'array',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id');
    }
}

