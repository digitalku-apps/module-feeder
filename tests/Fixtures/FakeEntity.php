<?php

namespace Digitalku\Modules\Feeder\Tests\Fixtures;

use Digitalku\Modules\Feeder\Contracts\CheckableEntity;
use Digitalku\Modules\Feeder\Contracts\FeederEntity;
use Digitalku\Modules\Feeder\Contracts\RemovableEntity;
use Digitalku\Modules\Feeder\FeederContext;
use Digitalku\Modules\Feeder\FeederRecord;
use Digitalku\Modules\Feeder\MappingException;
use Digitalku\Modules\Feeder\Models\MapRecord;

/** Test entity: rows with a name; an empty name is a mapping error. Scoped by period, removable, checkable. */
class FakeEntity implements CheckableEntity, FeederEntity, RemovableEntity
{
    /** @var array<string, string> id → name */
    public static array $rows = [];

    /** @var array<string, mixed> options of the last records() call */
    public static array $options = [];

    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Fake';
    }

    public function order(): int
    {
        return 10;
    }

    public function records(array $options): iterable
    {
        self::$options = $options;
        foreach (self::$rows as $id => $name) {
            yield new FeederRecord((string) $id, 'Row '.$id, FeederRecord::hash([$name]), $name);
        }
    }

    public function push(FeederRecord $record, FeederContext $context): void
    {
        if ($record->model === '') {
            throw new MappingException('name is required');
        }
        $data = $context->id('id_fake') === null
            ? $context->insert('InsertFake', ['nama' => $record->model])
            : $context->update('UpdateFake', ['id_fake' => $context->id('id_fake')], ['nama' => $record->model]);
        $context->keep('id_fake', (string) ($data['id_fake'] ?? $context->id('id_fake') ?? 'dry'));
    }

    public function scope(array $options): string
    {
        return (string) ($options['period'] ?? '*');
    }

    public function remove(MapRecord $map, FeederContext $context): void
    {
        $context->delete('DeleteFake', ['id_fake' => $context->id('id_fake')]);
    }

    public function check(FeederRecord $record, FeederContext $context): array
    {
        $row = $context->get('GetFake', "id_fake='".$context->id('id_fake')."'")[0] ?? [];

        return ($row['nama'] ?? null) === $record->model ? [] : ['nama' => [$record->model, $row['nama'] ?? null]];
    }
}
