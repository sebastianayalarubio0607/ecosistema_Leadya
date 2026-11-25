<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdvertisingOperation extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['command', 'before', 'after'];

    protected $casts = [
        'command' => 'encrypted:array',
        'before' => 'encrypted:array',
        'after' => 'encrypted:array',
        'alert_at' => 'datetime',
        'read_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
