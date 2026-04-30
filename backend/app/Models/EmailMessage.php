<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailMessage extends Model
{
    use BelongsToAccount;
    use HasFactory;
    use HasPublicId;

    protected $fillable = [
        'public_id',
        'account_id',
        'campaign_id',
        'recipient_id',
        'subscriber_id',
        'to_email',
        'to_name',
        'subject',
        'from_email',
        'from_name',
        'html_body',
        'text_body',
        'provider',
        'provider_message_id',
        'idempotency_key',
        'status',
        'scheduled_at',
        'queued_at',
        'sent_at',
        'failed_at',
        'attempt_count',
        'max_attempts',
        'last_error_code',
        'last_error_message',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(EmailAttempt::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }
}

