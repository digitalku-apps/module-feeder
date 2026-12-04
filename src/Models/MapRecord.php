<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $entity
 * @property string $local_id
 * @property string|null $scope
 * @property array<string, string>|null $ids
 * @property string|null $hash
 * @property string $status
 * @property string|null $message
 * @property Carbon|null $synced_at
 */
class MapRecord extends Model
{
    protected $table = 'dk_feeder_map';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ids' => 'array', 'synced_at' => 'datetime'];
    }
}
