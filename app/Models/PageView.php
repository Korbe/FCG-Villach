<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PageView extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'day' => 'date:Y-m-d',
        'created_at' => 'datetime',
    ];
}
