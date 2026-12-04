<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A Feeder reference row (e.g. kind "wilayah", ref_id "026001", name "Kec. Coblong").
 *
 * @property int $id
 * @property string $kind
 * @property string $ref_id
 * @property string $name
 * @property string|null $parent_id
 * @property int|null $level
 */
class Reference extends Model
{
    public $timestamps = false;

    protected $table = 'dk_feeder_refs';

    protected $guarded = ['id'];
}
