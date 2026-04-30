<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RecipientList extends Model
{
    use BelongsToAccount;
    use HasFactory;

    protected $fillable = [
        'account_id',
        'name',
        'description',
        'is_dynamic',
        'filter_json',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_dynamic' => 'boolean',
            'filter_json' => 'array',
        ];
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Recipient::class, 'list_recipients')
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

