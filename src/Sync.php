<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

use Digitalku\Core\Audit\Audit;
use Digitalku\Modules\Feeder\Contracts\CheckableEntity;
use Digitalku\Modules\Feeder\Contracts\FeederEntity;
use Digitalku\Modules\Feeder\Contracts\RemovableEntity;
use Digitalku\Modules\Feeder\Jobs\SyncEntity;
use Digitalku\Modules\Feeder\Models\Log;
use Digitalku\Modules\Feeder\Models\MapRecord;
use Digitalku\Modules\Feeder\Models\Run;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Staged sync: a run lists entities in dependency order; each stage is one
 * queued job (SyncEntity) that pushes every changed record of one entity and
 * then queues the next stage. Every row gets a log line (ok / error / skip / dry /
 * deleted / diff). Rows gone from a removable entity's scope are deleted in Feeder;
 * "check" runs only compare with Feeder.
 */
class Sync
{
    public function __construct(private FeederClient $client) {}

    /** @return array<string, FeederEntity> registered entities by key, in processing order */
    public function entities(): array
    {
        $list = [];
        /** @var iterable<FeederEntity> $tagged */
        $tagged = app()->tagged(FeederEntity::TAG);
        foreach ($tagged as $entity) {
            $list[$entity->key()] = $entity;
        }
        uasort($list, fn (FeederEntity $a, FeederEntity $b) => $a->order() <=> $b->order());

        return $list;
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $options  period (FeederPeriods key), only (entity → local ids, retry of failed rows)
     */
    public function start(array $keys, bool $dryRun, ?Model $user, array $options = [], string $mode = Run::SYNC): Run
    {
        $known = $this->entities();
        if ($mode === Run::CHECK) {
            $known = array_filter($known, fn (FeederEntity $e) => $e instanceof CheckableEntity);
            $dryRun = false;
        }
        $keys = array_values(array_filter(array_keys($known), fn ($k) => in_array($k, $keys, true)));
        if ($keys === []) {
            throw new MappingException(__('feeder::feeder.err.no_entities'));
        }
        if (! $dryRun && ! $this->client->configured()) {
            throw new FeederException(__('feeder::feeder.err.not_configured'), connection: true);
        }

        $run = Run::query()->create(['mode' => $mode, 'entities' => $keys, 'options' => $options ?: null, 'dry_run' => $dryRun, 'user_id' => $user?->getKey()]);
        Audit::record('feeder.run_started', log: 'feeder', subject: $run, properties: ['mode' => $mode, 'entities' => $keys, 'dry_run' => $dryRun, 'period' => $options['period'] ?? null, 'retry' => isset($options['only'])]);
        SyncEntity::dispatch($run->id, 0);

        return $run;
    }

    /** Start a run for just the failed rows of $run (same mode, dry flag and period). */
    public function retryErrors(Run $run, ?Model $user): ?Run
    {
        $only = [];
        foreach (Log::query()->where('run_id', $run->id)->where('status', 'error')->whereNotNull('local_id')->get(['entity', 'local_id']) as $log) {
            $only[$log->entity][] = (string) $log->local_id;
        }
        if ($only === []) {
            return null;
        }
        $options = array_diff_key($run->options ?? [], ['only' => true]) + ['only' => array_map(fn ($ids) => array_values(array_unique($ids)), $only)];

        return $this->start(array_keys($only), $run->dry_run, $user, $options, $run->mode);
    }

    /** Process stage $index of a run (called by the queued job). */
    public function stage(Run $run, int $index): void
    {
        $key = $run->entities[$index] ?? null;
        if ($key === null || $run->finished()) {
            return;
        }
        $entity = $this->entities()[$key] ?? null;
        $run->forceFill(['status' => Run::BERJALAN, 'current' => $key, 'started_at' => $run->started_at ?? now()])->save();

        if ($entity !== null) {
            try {
                $this->process($run, $entity);
            } catch (FeederException $e) {
                // Connection / credential problem: no point in going on.
                $run->forceFill(['status' => Run::GAGAL, 'message' => $e->getMessage(), 'finished_at' => now()])->save();

                return;
            }
        }

        if (isset($run->entities[$index + 1])) {
            SyncEntity::dispatch($run->id, $index + 1);
        } else {
            $run->forceFill(['status' => Run::SELESAI, 'current' => null, 'finished_at' => now()])->save();
            Audit::record('feeder.run_finished', log: 'feeder', subject: $run, properties: ['ok' => $run->ok, 'error' => $run->error, 'skipped' => $run->skipped]);
        }
    }

    private function process(Run $run, FeederEntity $entity): void
    {
        $options = $run->options ?? [];
        /** @var list<string>|null $only */
        $only = isset($options['only']) ? array_map('strval', (array) ($options['only'][$entity->key()] ?? [])) : null;
        $scope = $entity instanceof RemovableEntity ? $entity->scope($options) : null;
        $context = new FeederContext($this->client, $run->dry_run, $run->id);
        $seen = [];

        foreach ($entity->records($options) as $record) {
            $seen[$record->id] = true;
            if ($only !== null && ! in_array($record->id, $only, true)) {
                continue;
            }
            $map = MapRecord::query()->firstOrNew(['entity' => $entity->key(), 'local_id' => $record->id]);
            if ($run->mode === Run::CHECK) {
                $this->check($run, $entity, $record, $map, $context);

                continue;
            }
            if ($map->exists && $map->status === 'ok' && $map->hash === $record->hash) {
                $this->log($run, $entity->key(), $record->id, $record->label, 'skip', null);
                $run->increment('skipped');

                continue;
            }

            $context->begin($map->ids ?? []);
            if (! $this->attempt($run, $entity->key(), $record->id, $record->label, $run->dry_run ? null : $map, fn () => $entity->push($record, $context))) {
                continue;
            }

            if ($run->dry_run) {
                $this->log($run, $entity->key(), $record->id, $record->label, 'dry', implode(', ', $context->planned()) ?: null);
            } else {
                $map->fill(['ids' => $context->ids(), 'scope' => $scope, 'hash' => $record->hash, 'status' => 'ok', 'message' => null, 'synced_at' => now()])->save();
                $this->log($run, $entity->key(), $record->id, $record->label, 'ok', null);
            }
            $run->increment('ok');
        }

        if ($entity instanceof RemovableEntity && $scope !== null && $only === null && $run->mode === Run::SYNC) {
            $this->removeStale($run, $entity, $scope, array_keys($seen), $context);
        }
    }

    /**
     * Synced rows of this scope that the app no longer lists (e.g. a dropped KRS row) are deleted in Feeder.
     *
     * @param  list<int|string>  $seen
     */
    private function removeStale(Run $run, FeederEntity&RemovableEntity $entity, string $scope, array $seen, FeederContext $context): void
    {
        $seen = array_flip(array_map('strval', $seen));
        $stale = MapRecord::query()->where('entity', $entity->key())->where('scope', $scope)->orderBy('id')->get()
            ->reject(fn (MapRecord $m) => isset($seen[$m->local_id]) || $m->ids === null || $m->ids === []);
        foreach ($stale as $map) {
            $label = $this->labelOf($entity->key(), $map->local_id);
            $context->begin($map->ids ?? []);
            if (! $this->attempt($run, $entity->key(), $map->local_id, $label, $run->dry_run ? null : $map, fn () => $entity->remove($map, $context))) {
                continue;
            }
            if ($run->dry_run) {
                $this->log($run, $entity->key(), $map->local_id, $label, 'dry', implode(', ', $context->planned()) ?: null);
            } else {
                $map->delete();
                $this->log($run, $entity->key(), $map->local_id, $label, 'deleted', null);
            }
            $run->increment('ok');
        }
    }

    private function check(Run $run, FeederEntity $entity, FeederRecord $record, MapRecord $map, FeederContext $context): void
    {
        if (! $entity instanceof CheckableEntity) {
            return;
        }
        if (! $map->exists || $map->status !== 'ok' || $map->ids === null || $map->ids === []) {
            $this->log($run, $entity->key(), $record->id, $record->label, 'diff', __('feeder::feeder.check.not_synced'));
            $run->increment('error');

            return;
        }
        $context->begin($map->ids);
        $diff = [];
        if (! $this->attempt($run, $entity->key(), $record->id, $record->label, null, function () use ($entity, $record, $context, &$diff) {
            $diff = $entity->check($record, $context);
        })) {
            return;
        }
        if ($diff === []) {
            $this->log($run, $entity->key(), $record->id, $record->label, 'ok', __('feeder::feeder.check.same'));
            $run->increment('ok');

            return;
        }
        $parts = [];
        foreach ($diff as $field => [$local, $feeder]) {
            $parts[] = __('feeder::feeder.check.field', ['field' => $field, 'local' => self::show($local), 'feeder' => self::show($feeder)]);
        }
        $this->log($run, $entity->key(), $record->id, $record->label, 'diff', implode('; ', $parts));
        $run->increment('error');
    }

    /** Run one row action; logs and counts an error (and marks $map) when it throws. */
    private function attempt(Run $run, string $entity, string $localId, string $label, ?MapRecord $map, callable $action): bool
    {
        try {
            $action();

            return true;
        } catch (MappingException $e) {
            $message = $e->getMessage();
        } catch (FeederException $e) {
            if ($e->connection) {
                $this->log($run, $entity, $localId, $label, 'error', $e->getMessage());
                $run->increment('error');
                throw $e;
            }
            $message = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $message = __('feeder::feeder.err.unexpected');
        }
        if ($map !== null) {
            $map->fill(['status' => 'error', 'message' => $message])->save();
        }
        $this->log($run, $entity, $localId, $label, 'error', $message);
        $run->increment('error');

        return false;
    }

    /** Last label logged for a local row (for rows that no longer exist locally). */
    public function labelOf(string $entity, string $localId): string
    {
        return (string) (Log::query()->where('entity', $entity)->where('local_id', $localId)->latest('id')->value('label') ?? '#'.$localId);
    }

    private static function show(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : (is_scalar($value) ? (string) $value : (string) json_encode($value));
    }

    private function log(Run $run, string $entity, string $localId, string $label, string $status, ?string $message): void
    {
        Log::query()->create(['run_id' => $run->id, 'entity' => $entity, 'local_id' => $localId,
            'label' => mb_substr($label, 0, 191), 'status' => $status, 'message' => $message]);
    }
}
