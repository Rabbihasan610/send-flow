<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Recipient extends Model
{
    use BelongsToAccount;
    use HasFactory;

    protected $fillable = [
        'account_id',
        'email',
        'normalized_email',
        'first_name',
        'last_name',
        'attributes_json',
        'status',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'attributes_json' => 'array',
        ];
    }

    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(RecipientList::class, 'list_recipients')
            ->withTimestamps();
    }
}

