<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One sync run (possibly dry) over a list of entities, processed stage by stage on the queue.
 *
 * @property int $id
 * @property string $mode sync | check
 * @property list<string> $entities
 * @property array<string, mixed>|null $options
 * @property bool $dry_run
 * @property string $status
 * @property string|null $current
 * @property int $ok
 * @property int $error
 * @property int $skipped
 * @property string|null $message
 * @property int|null $user_id
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 */
class Run extends Model
{
    public const ANTRE = 'antre';

    public const BERJALAN = 'berjalan';

    public const SELESAI = 'selesai';

    public const GAGAL = 'gagal';

    public const SYNC = 'sync';

    /** Read-only comparison with Feeder. */
    public const CHECK = 'check';

    protected $table = 'dk_feeder_runs';

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::ANTRE, 'mode' => self::SYNC];

    protected function casts(): array
    {
        return ['entities' => 'array', 'options' => 'array', 'dry_run' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return HasMany<Log, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(Log::class);
    }

    public function finished(): bool
    {
        return in_array($this->status, [self::SELESAI, self::GAGAL], true);
    }
}
