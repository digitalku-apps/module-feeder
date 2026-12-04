<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

use Digitalku\Modules\Feeder\Models\Log;
use Digitalku\Modules\Feeder\Models\MapRecord;

/**
 * Given to FeederEntity::push(): sends to Feeder (or, in a dry run, only
 * validates and describes what would be sent), looks up Feeder IDs of other
 * records and collects the IDs of the current one.
 */
class FeederContext
{
    public const DRY = '(uji kering)';

    /** @var array<string, string> IDs of the record being pushed */
    private array $ids = [];

    /** @var list<string> */
    private array $planned = [];

    /** @var array<string, mixed> per-run memo (e.g. id_perguruan_tinggi) */
    private array $memo = [];

    public function __construct(private FeederClient $client, public readonly bool $dryRun, private ?int $runId = null) {}

    /**
     * Start a new record; $existing = IDs already stored for it.
     *
     * @param  array<string, string>  $existing
     */
    public function begin(array $existing): void
    {
        $this->ids = $existing;
        $this->planned = [];
    }

    /**
     * Feeder ID of another record (e.g. id_prodi of prodi 3). In a dry run a
     * placeholder stands in for records not synced yet, unless that record
     * already failed earlier in this run.
     */
    public function ref(string $entity, int|string|null $localId, string $field): string
    {
        $map = $localId === null ? null : MapRecord::query()->where('entity', $entity)->where('local_id', (string) $localId)->first();
        $value = $map?->ids[$field] ?? null;
        if (is_string($value) && $value !== '') {
            return $value;
        }
        // Known to fail: marked as error in the ID map, or failed earlier in this run.
        $failed = $map?->status === 'error' || ($localId !== null && $this->runId !== null
            && Log::query()->where('run_id', $this->runId)->where('entity', $entity)->where('local_id', (string) $localId)->where('status', 'error')->exists());
        if ($this->dryRun && ! $failed) {
            return self::DRY;
        }
        $sync = app(Sync::class);
        $label = ($sync->entities()[$entity] ?? null)?->label() ?? $entity;
        throw new MappingException(__('feeder::feeder.err.dependency', ['entity' => $label, 'id' => $localId === null ? '—' : $sync->labelOf($entity, (string) $localId)]));
    }

    /** ID of the current record stored earlier, if any. */
    public function id(string $field): ?string
    {
        return $this->ids[$field] ?? null;
    }

    public function keep(string $field, string $value): void
    {
        $this->ids[$field] = $value;
    }

    /** @return array<string, string> */
    public function ids(): array
    {
        return $this->ids;
    }

    /**
     * Insert; returns the "data" answer (e.g. ['id_mahasiswa' => …]). Dry run: nothing is sent.
     *
     * @param  array<string, mixed>  $record
     * @return array<mixed>
     */
    public function insert(string $act, array $record): array
    {
        return $this->write($act, ['record' => $record]);
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $record
     * @return array<mixed>
     */
    public function update(string $act, array $key, array $record): array
    {
        return $this->write($act, ['key' => $key, 'record' => $record]);
    }

    /**
     * Delete a row in Feeder (e.g. DeletePesertaKelasKuliah). Dry run: nothing is sent.
     *
     * @param  array<string, mixed>  $key
     * @return array<mixed>
     */
    public function delete(string $act, array $key): array
    {
        return $this->write($act, ['key' => $key]);
    }

    /**
     * Read rows (reference lookups). Not sent in a dry run (returns []).
     *
     * @return list<array<string, mixed>>
     */
    public function get(string $act, string $filter = ''): array
    {
        if ($this->dryRun) {
            $this->planned[] = $act;

            return [];
        }

        return $this->client->get($act, $filter);
    }

    /** Remember a value for the rest of the run. */
    public function memo(string $key, callable $resolve): mixed
    {
        return $this->memo[$key] ??= $resolve();
    }

    /** @return list<string> actions that would have been called (dry run) */
    public function planned(): array
    {
        return $this->planned;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<mixed>
     */
    private function write(string $act, array $params): array
    {
        if ($this->dryRun) {
            $this->planned[] = $act;

            return [];
        }

        return $this->client->call($act, $params);
    }
}
