<?php

declare(strict_types=1);

namespace App\Content\Models;

use Illuminate\Database\Eloquent\Model;

class FieldValue extends Model
{
    protected $table = 'qalam_field_values';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['values' => 'array'];
    }
}
