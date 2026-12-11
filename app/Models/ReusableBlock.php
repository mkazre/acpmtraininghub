<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReusableBlock extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_global' => 'boolean'];
}
