<?php

use Digitalku\Modules\Feeder\Contracts\FeederEntity;
use Digitalku\Modules\Feeder\Contracts\FeederPeriods;
use Digitalku\Modules\Feeder\FeederClient;
use Digitalku\Modules\Feeder\FeederException;
use Digitalku\Modules\Feeder\FeederRecord;
use Digitalku\Modules\Feeder\Livewire\FeederPage;
use Digitalku\Modules\Feeder\Models\Log;
use Digitalku\Modules\Feeder\Models\MapRecord;
use Digitalku\Modules\Feeder\Models\Reference;
use Digitalku\Modules\Feeder\Models\Run;
use Digitalku\Modules\Feeder\References;
use Digitalku\Modules\Feeder\Sync;
use Digitalku\Modules\Feeder\Tests\Fixtures\FakeEntity;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    app()->tag([FakeEntity::class], FeederEntity::TAG);
    FakeEntity::$rows = [];
});

/** Simulated Neo Feeder: GetToken, InsertFake (fails for "Tolak"), UpdateFake, GetProfilPT. */
function fakeFeeder(): void
{
    Http::fake(['feeder.test:3003/ws/live2.php' => function (Request $request) {
        $act = $request['act'];
        if ($act === 'GetToken') {
            return Http::response(['error_code' => 0, 'error_desc' => '', 'data' => ['token' => 'tok-1']]);
        }
        if ($request['token'] !== 'tok-1') {
            return Http::response(['error_code' => 100, 'error_desc' => 'Invalid token', 'data' => []]);
        }

        return match ($act) {
            'GetProfilPT' => Http::response(['error_code' => 0, 'data' => [['nama_perguruan_tinggi' => 'Universitas Contoh']]]),
            'InsertFake' => ($request['record']['nama'] ?? '') === 'Tolak'
                ? Http::response(['error_code' => 1200, 'error_desc' => 'Data sudah ada', 'data' => []])
                : Http::response(['error_code' => 0, 'data' => ['id_fake' => 'f-'.$request['record']['nama']]]),
            'UpdateFake' => Http::response(['error_code' => 0, 'data' => ['id_fake' => $request['key']['id_fake']]]),
            'DeleteFake' => Http::response(['error_code' => 0, 'data' => []]),
            'GetFake' => Http::response(['error_code' => 0, 'data' => [['nama' => substr(explode("'", (string) $request['filter'])[1] ?? '', 2)]]]),
            'GetAgama' => Http::response(['error_code' => 0, 'data' => [['id_agama' => 1, 'nama_agama' => 'Islam'], ['id_agama' => 2, 'nama_agama' => 'Kristen']]]),
            'GetWilayah' => Http::response(['error_code' => 0, 'data' => [
                ['id_wilayah' => '020000  ', 'nama_wilayah' => 'Prov. Jawa Barat', 'id_level_wilayah' => 1],
                ['id_wilayah' => '026001', 'nama_wilayah' => 'Kec. Coblong', 'id_level_wilayah' => 3, 'id_induk_wilayah' => '026000'],
            ]]),
            'GetJenisPendaftaran', 'GetJalurMasuk', 'GetJenisKeluar', 'GetStatusMahasiswa' => Http::response(['error_code' => 0, 'data' => []]),
            default => Http::response(['error_code' => 999, 'error_desc' => 'Unknown act', 'data' => []]),
        };
    }]);
}

it('authenticates with a token, renews it once when rejected, and never sends or stores the password in plain form', function () {
    feederConfigure();
    fakeFeeder();
    expect(app(FeederClient::class)->test())->toBe('Universitas Contoh');
    expect(DB::table('dk_settings')->where('key', 'feeder.connection.password')->value('value'))->not->toContain('Rahasia-123');

    // A stale cached token is renewed transparently.
    cache()->put(FeederClient::TOKEN_CACHE, Crypt::encryptString('old'), 60);
    expect(app(FeederClient::class)->call('GetProfilPT'))->toHaveCount(1);
    Http::assertSent(fn (Request $r) => $r['act'] === 'GetToken' && $r['password'] === 'Rahasia-123'); // only to Feeder itself
    expect(cache()->get(FeederClient::TOKEN_CACHE))->not->toBe('tok-1'); // cached encrypted
});

it('reports connection problems without leaking credentials', function () {
    feederConfigure();
    Http::fake(['*' => Http::response(['error_code' => 103, 'error_desc' => 'Username atau password salah', 'data' => []])]);
    try {
        app(FeederClient::class)->test();
        $this->fail('expected an exception');
    } catch (FeederException $e) {
        expect($e->connection)->toBeTrue()->and($e->getMessage())->toContain('Username atau password salah')
            ->not->toContain('Rahasia-123')->not->toContain('pt-user');
    }
    settings()->set('feeder.connection.url', null);
    expect(fn () => app(FeederClient::class)->call('GetProfilPT'))->toThrow(FeederException::class, __('feeder::feeder.err.not_configured'));
});

it('syncs stage by stage on the queue with per-row status, skips unchanged rows and updates changed ones', function () {
    feederConfigure();
    fakeFeeder();
    FakeEntity::$rows = ['1' => 'Ani', '2' => '', '3' => 'Tolak'];

    $run = app(Sync::class)->start(['fake'], false, feederUser()); // sync queue in tests runs the job at once
    $run->refresh();
    expect($run->status)->toBe(Run::SELESAI)->and([$run->ok, $run->error, $run->skipped])->toBe([1, 2, 0]);
    expect(Log::query()->where('run_id', $run->id)->pluck('status', 'local_id')->all())->toEqual(['1' => 'ok', '2' => 'error', '3' => 'error'])
        ->and(Log::query()->where('local_id', '2')->value('message'))->toBe('name is required')
        ->and(Log::query()->where('local_id', '3')->value('message'))->toContain('Data sudah ada');
    expect(MapRecord::query()->where('local_id', '1')->first()->ids)->toBe(['id_fake' => 'f-Ani']);

    // Second run: 1 unchanged → skipped; 2 fixed → inserted; 1 changed later → update with its key.
    FakeEntity::$rows = ['1' => 'Ani', '2' => 'Budi'];
    $run2 = app(Sync::class)->start(['fake'], false, null)->refresh();
    expect([$run2->ok, $run2->error, $run2->skipped])->toBe([1, 0, 1]);
    FakeEntity::$rows = ['1' => 'Ani Lestari'];
    app(Sync::class)->start(['fake'], false, null);
    Http::assertSent(fn (Request $r) => $r['act'] === 'UpdateFake' && $r['key'] === ['id_fake' => 'f-Ani']);
});

it('runs a dry run without contacting Feeder or changing the ID map', function () {
    Http::fake();
    FakeEntity::$rows = ['1' => 'Ani', '2' => ''];
    $run = app(Sync::class)->start(['fake'], true, null)->refresh(); // works even before the connection is set up
    expect($run->status)->toBe(Run::SELESAI)->and([$run->ok, $run->error])->toBe([1, 1])
        ->and(Log::query()->where('local_id', '1')->value('status'))->toBe('dry')
        ->and(Log::query()->where('local_id', '1')->value('message'))->toBe('InsertFake')
        ->and(MapRecord::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('stops the run when Feeder cannot be reached', function () {
    feederConfigure();
    Http::fake(['*' => Http::response('Bad gateway', 502)]);
    FakeEntity::$rows = ['1' => 'Ani', '2' => 'Budi'];
    $run = app(Sync::class)->start(['fake'], false, null)->refresh();
    expect($run->status)->toBe(Run::GAGAL)->and($run->message)->toContain('502')->and(Log::query()->count())->toBe(1);
});

it('allows only users with the feeder permissions (admin by default)', function () {
    $admin = feederUser();
    $plain = feederUser([]);
    $this->actingAs($plain)->get(route('dk.feeder.admin.index'))->assertForbidden();
    Livewire::actingAs($plain)->test(FeederPage::class)->assertForbidden();
    $this->actingAs($admin)->get(route('dk.feeder.admin.index'))->assertOk()->assertSee(__('feeder::feeder.real_server_note'))
        ->assertSee('data-help="'.__('feeder::feeder.help.start').'"', false);
    FakeEntity::$rows = ['1' => 'Ani'];
    Livewire::actingAs($admin)->test(FeederPage::class)->set('dryRun', true)->call('start')->assertRedirect();
    $run = Run::query()->sole();
    $this->actingAs($admin)->get(route('dk.feeder.admin.run', $run->id))->assertOk()->assertSee('Row 1')->assertSee('Fake')->assertDontSee('>fake<', false);
    $this->actingAs($plain)->get(route('dk.feeder.admin.run', $run->id))->assertForbidden();
});

it('deletes rows that disappeared from their scope, leaving other scopes alone (dry run only plans it)', function () {
    feederConfigure();
    fakeFeeder();
    FakeEntity::$rows = ['1' => 'Ani', '2' => 'Budi'];
    app(Sync::class)->start(['fake'], false, null, ['period' => 'p1']);
    FakeEntity::$rows = ['3' => 'Cici'];
    app(Sync::class)->start(['fake'], false, null, ['period' => 'p2']);
    expect(MapRecord::query()->pluck('scope', 'local_id')->all())->toEqual(['1' => 'p1', '2' => 'p1', '3' => 'p2']);

    FakeEntity::$rows = ['1' => 'Ani'];
    $dry = app(Sync::class)->start(['fake'], true, null, ['period' => 'p1'])->refresh();
    expect(Log::query()->where('run_id', $dry->id)->where('local_id', '2')->first()->only('status', 'message', 'label'))
        ->toBe(['status' => 'dry', 'message' => 'DeleteFake', 'label' => 'Row 2'])
        ->and(MapRecord::query()->count())->toBe(3);

    $run = app(Sync::class)->start(['fake'], false, null, ['period' => 'p1'])->refresh();
    expect(Log::query()->where('run_id', $run->id)->pluck('status', 'local_id')->all())->toEqual(['1' => 'skip', '2' => 'deleted'])
        ->and(MapRecord::query()->pluck('local_id')->all())->toEqual(['1', '3']);
    Http::assertSent(fn (Request $r) => $r['act'] === 'DeleteFake' && $r['key'] === ['id_fake' => 'f-Budi']);
    expect(Http::recorded(fn (Request $r) => $r['act'] === 'DeleteFake'))->toHaveCount(1);
});

it('retries only the failed rows of a run', function () {
    feederConfigure();
    fakeFeeder();
    FakeEntity::$rows = ['1' => 'Ani', '2' => ''];
    $run = app(Sync::class)->start(['fake'], false, null, ['period' => 'p1'])->refresh();
    FakeEntity::$rows = ['1' => 'Ani Lestari', '2' => 'Budi'];
    $retry = app(Sync::class)->retryErrors($run, null)->refresh();
    expect($retry->options)->toBe(['period' => 'p1', 'only' => ['fake' => ['2']]])
        ->and(Log::query()->where('run_id', $retry->id)->pluck('status', 'local_id')->all())->toEqual(['2' => 'ok'])
        ->and(MapRecord::query()->where('local_id', '1')->value('hash'))->toBe(FeederRecord::hash(['Ani'])); // row 1 untouched, not deleted
    expect(app(Sync::class)->retryErrors($retry, null))->toBeNull();
});

it('compares synced rows with Feeder in a read-only check run', function () {
    feederConfigure();
    fakeFeeder();
    FakeEntity::$rows = ['1' => 'Ani'];
    app(Sync::class)->start(['fake'], false, null);
    FakeEntity::$rows = ['1' => 'Ani Lestari', '2' => 'Budi'];
    $run = app(Sync::class)->start(['fake'], true, null, [], Run::CHECK)->refresh();
    expect($run->mode)->toBe(Run::CHECK)->and($run->dry_run)->toBeFalse()->and([$run->ok, $run->error])->toBe([0, 2]);
    $logs = Log::query()->where('run_id', $run->id)->get()->keyBy('local_id');
    expect($logs['1']->status)->toBe('diff')->and($logs['1']->message)->toBe(__('feeder::feeder.check.field', ['field' => 'nama', 'local' => 'Ani Lestari', 'feeder' => 'Ani']))
        ->and($logs['2']->message)->toBe(__('feeder::feeder.check.not_synced'));
    expect(Http::recorded(fn (Request $r) => in_array($r['act'], ['InsertFake', 'UpdateFake'], true)))->toHaveCount(1); // only the first sync
    FakeEntity::$rows = ['1' => 'Ani'];
    $same = app(Sync::class)->start(['fake'], false, null, [], Run::CHECK)->refresh();
    expect(Log::query()->where('run_id', $same->id)->value('status'))->toBe('ok');
});

it('pulls Feeder reference tables for forms', function () {
    feederConfigure();
    fakeFeeder();
    expect(app(References::class)->pull())->toMatchArray(['agama' => 2, 'wilayah' => 2, 'jenis_keluar' => 0]);
    expect(app(References::class)->options('wilayah', 3))->toBe(['026001' => 'Kec. Coblong (026001)'])
        ->and(app(References::class)->name('agama', '2'))->toBe('Kristen')
        ->and(Reference::query()->where('ref_id', '020000')->exists())->toBeTrue(); // trimmed
    app(References::class)->pull();
    expect(Reference::query()->where('kind', 'agama')->count())->toBe(2); // replaced, not duplicated
    expect(app(References::class)->match('agama', ['kristen', 'protestan']))->toBe('2')
        ->and(app(References::class)->match('wilayah', ['coblong']))->toBe('026001') // "contains" when no exact name
        ->and(app(References::class)->match('agama', ['budha']))->toBeNull();
    Livewire::actingAs(feederUser())->test(FeederPage::class)->call('pullReferences')->assertSet('pulled.agama', 2)->assertSeeHtml('data-feeder-pulled')->assertSee(__('feeder::feeder.references.wilayah').' 2');
});

it('passes the chosen period to the entities and queues scheduled runs', function () {
    app()->instance(FeederPeriods::class, new class implements FeederPeriods
    {
        public function label(): string
        {
            return 'Semester';
        }

        public function options(): array
        {
            return ['12' => '2026/2027 Ganjil', '11' => '2025/2026 Genap'];
        }

        public function default(): ?string
        {
            return '12';
        }
    });
    FakeEntity::$rows = ['1' => 'Ani'];
    Livewire::actingAs(feederUser())->test(FeederPage::class)->assertSet('period', '12')->assertSee('2025/2026 Genap')
        ->set('period', '11')->set('dryRun', true)->call('start')->assertRedirect();
    expect(FakeEntity::$options)->toBe(['period' => '11', 'period_label' => '2025/2026 Genap']);

    $this->artisan('dk:feeder:sync', ['--dry-run' => true])->assertSuccessful();
    expect(Run::query()->latest('id')->first()->options['period'])->toBe('12');

    $find = fn () => collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'dk:feeder:sync'));
    expect($find())->toBeNull(); // off by default
    settings()->set('feeder.schedule.frequency', 'weekly');
    settings()->set('feeder.schedule.time', '03:30');
    settings()->set('feeder.schedule.weekday', 1);
    $this->app->forgetInstance(Schedule::class);
    $event = $find();
    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 3 * * 1');
});
