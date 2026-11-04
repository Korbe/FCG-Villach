<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SermonPlay extends Model
{
    public const VIEWED = 'viewed';
    public const COMPLETED = 'completed';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'day' => 'date:Y-m-d',
        'created_at' => 'datetime',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
