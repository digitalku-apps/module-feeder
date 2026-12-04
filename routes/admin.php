<?php

use Digitalku\Modules\Feeder\Models\Run;
use Illuminate\Support\Facades\Route;

Route::view('/', 'feeder::admin.index')->middleware('can:feeder.sync.view')->name('index');
Route::get('runs/{run}', fn (int $run) => view('feeder::admin.run', ['run' => Run::query()->findOrFail($run)]))
    ->whereNumber('run')->middleware('can:feeder.sync.view')->name('run');
