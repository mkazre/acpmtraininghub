<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationLog extends Model
{
    protected $table = 'notifications_log';

    protected $guarded = ['id'];

    protected $casts = ['meta' => 'array'];
}
