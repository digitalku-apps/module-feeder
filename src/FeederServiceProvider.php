<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Menu\MenuRegistry;
use Digitalku\Core\Modules\ModuleServiceProvider;
use Digitalku\Core\Settings\Card;
use Digitalku\Core\Settings\SettingsRegistry;
use Digitalku\Modules\Feeder\Console\SyncCommand;
use Digitalku\Modules\Feeder\Livewire\FeederPage;
use Digitalku\Modules\Feeder\Livewire\RunLog;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;
use Throwable;

/**
 * Neo Feeder PDDikti: connection settings (password encrypted), staged queued
 * sync of the entities apps register (FeederEntity::TAG), per-row log, dry run.
 * Only admins (and roles the app grants feeder.* to, e.g. BAAK).
 */
class FeederServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'feeder';
    }

    public function register(): void
    {
        parent::register();
        $this->app->singleton(FeederClient::class);
        $this->app->singleton(Sync::class);
        $this->app->singleton(References::class);
    }

    public function boot(): void
    {
        parent::boot();
        Livewire::component('dk-feeder-page', FeederPage::class);
        Livewire::component('dk-feeder-run-log', RunLog::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            try {
                $frequency = (string) setting('feeder.schedule.frequency', 'off');
                $time = (string) setting('feeder.schedule.time', '02:00');
                $time = preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '02:00';
                $weekday = (int) setting('feeder.schedule.weekday', 0);
                $dry = (bool) setting('feeder.schedule.dry_run', false);
            } catch (Throwable) {
                return; // not installed yet
            }
            if (! in_array($frequency, ['daily', 'weekly'], true)) {
                return; // off
            }
            $event = $schedule->command('dk:feeder:sync'.($dry ? ' --dry-run' : ''))->withoutOverlapping();
            $frequency === 'daily' ? $event->dailyAt($time) : $event->weeklyOn($weekday, $time);
        });
    }

    public function permissions(PermissionRegistry $permissions): void
    {
        $permissions->group('feeder', 'feeder::feeder.permissions.group')
            ->resource('sync', ['view', 'run', 'settings'], 'feeder::feeder.permissions.sync');
        $permissions->grant(PermissionRegistry::ADMIN, 'feeder.*');
    }

    public function menus(MenuRegistry $menu): void
    {
        $menu->item('feeder')->label('feeder::feeder.menu')->route('dk.feeder.admin.index')
            ->icon('cloud-upload')->can('feeder.sync.view')->group('system')->order(40);
    }

    public function settings(SettingsRegistry $settings): void
    {
        $l = fn (string $key) => "feeder::feeder.settings.{$key}";

        $settings->category('feeder', $l('label'))->icon('cloud-upload')->order(60)->permission('feeder.sync.settings')
            ->card('connection', $l('connection.label'), function (Card $c) use ($l) {
                $c->description($l('connection.description'));
                $c->url('url')->label($l('connection.url'))->help($l('connection.url_help'))->rules('nullable|url|max:255');
                $c->text('username')->label($l('connection.username'))->rules('nullable|string|max:100');
                $c->secret('password')->label($l('connection.password'))->rules('nullable|string|max:255');
                $c->keywords(['feeder', 'pddikti', 'neo feeder', 'sinkron']);
            })
            ->card('mapping', $l('mapping.label'), function (Card $c) use ($l) {
                $c->text('id_wilayah')->label($l('mapping.id_wilayah'))->help($l('mapping.id_wilayah_help'))->default('000000')->rules('required|string|max:10');
            })
            ->card('schedule', $l('schedule.label'), function (Card $c) use ($l) {
                $c->description($l('schedule.description'));
                $c->radio('frequency')->label($l('schedule.frequency'))->default('off')
                    ->options(fn () => collect(['off', 'daily', 'weekly'])->mapWithKeys(fn ($f) => [$f => __('feeder::feeder.settings.schedule.frequencies.'.$f)])->all())
                    ->rules('required|in:off,daily,weekly');
                $c->text('time')->label($l('schedule.time'))->default('02:00')->visibleWhen('frequency', ['daily', 'weekly'])->rules('nullable|date_format:H:i');
                $c->select('weekday')->label($l('schedule.weekday'))->default(0)->visibleWhen('frequency', 'weekly')
                    ->options(fn () => collect(range(0, 6))->mapWithKeys(fn ($d) => [$d => now()->startOfWeek()->addDays(($d + 6) % 7)->isoFormat('dddd')])->all())
                    ->rules('nullable|integer|between:0,6');
                $c->toggle('dry_run')->label($l('schedule.dry_run'))->default(false)->visibleWhen('frequency', ['daily', 'weekly']);
            });
    }
}
