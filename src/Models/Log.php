<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Per-row result of a run. Holds no credentials and no personal data payloads,
 * only the record label and the outcome / Feeder error message.
 *
 * @property int $id
 * @property int $run_id
 * @property string $entity
 * @property string|null $local_id
 * @property string|null $label
 * @property string $status
 * @property string|null $message
 * @property Carbon|null $created_at
 */
class Log extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'dk_feeder_logs';

    protected $guarded = ['id'];
}
