<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SintesysSyncDate extends Model
{
    protected $primaryKey = 'date';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'date' => 'date',
        'synced_at' => 'datetime',
    ];
}
