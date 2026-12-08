<?php

namespace App\Modules\Rights\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MasterOwnership extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'profile' => 'master_general_v1'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'recording_version' => 'integer'];
    }
}
