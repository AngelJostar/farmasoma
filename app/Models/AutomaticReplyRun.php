<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomaticReplyRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'assigned_to' => 'integer'];
    }
}
