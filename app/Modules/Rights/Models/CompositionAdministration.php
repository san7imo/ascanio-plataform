<?php

namespace App\Modules\Rights\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CompositionAdministration extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'profile' => 'composition_administration_general_v1'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'mandant_version' => 'integer', 'source_percentage' => 'decimal:6'];
    }
}
