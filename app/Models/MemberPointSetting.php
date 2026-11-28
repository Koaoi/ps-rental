<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MemberPointSetting extends Model
{
    protected $fillable = ['playstation_type_id', 'points_per_hour', 'updated_by'];

    protected function casts(): array
    {
        return ['points_per_hour' => 'integer'];
    }
}