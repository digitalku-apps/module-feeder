<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

use Digitalku\Core\Audit\Audit;
use Digitalku\Modules\Feeder\Models\Reference;
use Illuminate\Support\Facades\DB;

/**
 * Feeder reference tables (config feeder.references) copied locally so forms can
 * offer valid Feeder IDs (e.g. the kecamatan of a student) without a live call.
 */
class References
{
    public function __construct(private FeederClient $client) {}

    /** @return array<string, int> kind → rows pulled */
    public function pull(): array
    {
        $counts = [];
        foreach ($this->kinds() as $kind => $def) {
            $rows = [];
            foreach ($this->client->get($def['act']) as $row) {
                $id = trim((string) ($row[$def['id']] ?? ''));
                if ($id === '') {
                    continue;
                }
                $rows[$id] = ['kind' => $kind, 'ref_id' => $id, 'name' => mb_substr(trim((string) ($row[$def['name']] ?? $id)), 0, 255),
                    'parent_id' => isset($def['parent']) && filled($row[$def['parent']] ?? null) ? trim((string) $row[$def['parent']]) : null,
                    'level' => isset($def['level']) && is_numeric($row[$def['level']] ?? null) ? (int) $row[$def['level']] : null];
            }
            DB::transaction(function () use ($kind, $rows) {
                Reference::query()->where('kind', $kind)->delete();
                foreach (array_chunk(array_values($rows), 500) as $chunk) {
                    Reference::query()->insert($chunk);
                }
            });
            $counts[$kind] = count($rows);
        }
        Audit::record('feeder.references_pulled', log: 'feeder', properties: $counts);

        return $counts;
    }

    /** @return array<string, array{act: string, id: string, name: string, parent?: string, level?: string}> */
    public function kinds(): array
    {
        return (array) config('dk-feeder.references', []);
    }

    /** @return array<string, int> kind → stored rows */
    public function counts(): array
    {
        $stored = Reference::query()->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');

        $counts = [];
        foreach (array_keys($this->kinds()) as $kind) {
            $counts[$kind] = (int) ($stored[$kind] ?? 0);
        }

        return $counts;
    }

    /** @return array<string, string> ref_id → "name (ref_id)" */
    public function options(string $kind, ?int $level = null): array
    {
        return Reference::query()->where('kind', $kind)->when($level !== null, fn ($q) => $q->where('level', $level))
            ->orderBy('name')->get(['ref_id', 'name'])->mapWithKeys(fn (Reference $r) => [$r->ref_id => $r->name.' ('.$r->ref_id.')'])->all();
    }

    /**
     * Feeder id of the reference whose name matches one of $names (exact first,
     * then "contains"; case- and space-insensitive). Null when not pulled / no match.
     *
     * @param  list<string>  $names
     */
    public function match(string $kind, array $names): ?string
    {
        $norm = fn (string $v) => preg_replace('/[^a-z0-9]/', '', mb_strtolower($v)) ?? '';
        $rows = Reference::query()->where('kind', $kind)->orderBy('ref_id')->get(['ref_id', 'name']);
        foreach ([true, false] as $exact) {
            foreach ($names as $name) {
                $want = $norm($name);
                foreach ($rows as $row) {
                    $have = $norm($row->name);
                    if ($want !== '' && ($exact ? $have === $want : str_contains($have, $want))) {
                        return $row->ref_id;
                    }
                }
            }
        }

        return null;
    }

    public function name(string $kind, ?string $id): ?string
    {
        return $id === null ? null : Reference::query()->where('kind', $kind)->where('ref_id', $id)->value('name');
    }

    public function count(string $kind): int
    {
        return Reference::query()->where('kind', $kind)->count();
    }
}
