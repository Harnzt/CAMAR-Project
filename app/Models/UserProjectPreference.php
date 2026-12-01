<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProjectPreference extends Model
{
    protected $fillable = [
        'user_id',
        'importance',
    ];

    protected $casts = [
        'importance' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
