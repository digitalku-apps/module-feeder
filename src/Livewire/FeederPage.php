<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Livewire;

use Digitalku\Modules\Feeder\Contracts\CheckableEntity;
use Digitalku\Modules\Feeder\Contracts\FeederPeriods;
use Digitalku\Modules\Feeder\Contracts\RemovableEntity;
use Digitalku\Modules\Feeder\FeederClient;
use Digitalku\Modules\Feeder\FeederException;
use Digitalku\Modules\Feeder\MappingException;
use Digitalku\Modules\Feeder\Models\MapRecord;
use Digitalku\Modules\Feeder\Models\Run;
use Digitalku\Modules\Feeder\References;
use Digitalku\Modules\Feeder\Sync;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Connection test, reference pull, period + entity choice, dry run, sync or check run; recent runs. */
class FeederPage extends Component
{
    /** @var list<string> */
    public array $selected = [];

    public bool $dryRun = true;

    /** Chosen period (e.g. term id) when the app binds FeederPeriods. */
    public ?string $period = null;

    /** @var array<string, int>|null rows per reference kind after a pull */
    public ?array $pulled = null;

    public ?string $connection = null;

    public ?string $error = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('feeder.sync.view') ?? false, 403);
        $this->selected = array_keys(app(Sync::class)->entities());
        $this->period = $this->periods()?->default();
    }

    public function testConnection(): void
    {
        abort_unless(auth()->user()?->can('feeder.sync.run') ?? false, 403);
        $this->error = null;
        try {
            $name = app(FeederClient::class)->test();
            $this->connection = __('feeder::feeder.connected', ['name' => $name !== '' ? $name : '—']);
        } catch (FeederException $e) {
            $this->connection = null;
            $this->error = $e->getMessage();
        }
    }

    public function start(): void
    {
        $this->launch(Run::SYNC);
    }

    /** Read-only comparison of synced rows with Feeder. */
    public function check(): void
    {
        $this->launch(Run::CHECK);
    }

    public function pullReferences(): void
    {
        abort_unless(auth()->user()?->can('feeder.sync.run') ?? false, 403);
        $this->error = null;
        try {
            $this->pulled = app(References::class)->pull();
        } catch (FeederException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function periods(): ?FeederPeriods
    {
        return app()->bound(FeederPeriods::class) ? app(FeederPeriods::class) : null;
    }

    private function launch(string $mode): void
    {
        abort_unless(auth()->user()?->can('feeder.sync.run') ?? false, 403);
        $this->error = null;
        $periods = $this->periods();
        if ($periods !== null && ! array_key_exists((string) $this->period, $periods->options())) {
            $this->period = $periods->default();
        }
        try {
            $options = $periods !== null && $this->period !== null ? ['period' => (string) $this->period, 'period_label' => $periods->options()[(string) $this->period] ?? (string) $this->period] : [];
            $run = app(Sync::class)->start(array_map('strval', $this->selected), $this->dryRun, auth()->user(), $options, $mode);
        } catch (FeederException|MappingException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->dispatch('dk-toast', message: __('feeder::feeder.queued'), type: 'success');
        $this->redirectRoute('dk.feeder.admin.run', $run->id);
    }

    public function render(): View
    {
        $entities = app(Sync::class)->entities();
        $counts = MapRecord::query()->selectRaw('entity, status, count(*) as n')->groupBy('entity', 'status')->get()
            ->groupBy('entity')->map(fn ($rows) => $rows->pluck('n', 'status')->all());

        return view('feeder::livewire.page', [
            'entities' => $entities,
            'counts' => $counts,
            'configured' => app(FeederClient::class)->configured(),
            'canRun' => auth()->user()?->can('feeder.sync.run') ?? false,
            'runs' => Run::query()->latest('id')->limit(10)->get(),
            'periods' => $this->periods(),
            'checkable' => array_keys(array_filter($entities, fn ($e) => $e instanceof CheckableEntity)),
            'removable' => array_keys(array_filter($entities, fn ($e) => $e instanceof RemovableEntity)),
            'references' => app(References::class)->counts(),
        ]);
    }
}
