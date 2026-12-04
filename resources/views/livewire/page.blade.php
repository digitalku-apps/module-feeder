@php
    $t = fn (string $k, array $r = []) => __('feeder::feeder.'.$k, $r);
    $badge = ['antre' => 'gray', 'berjalan' => 'info', 'selesai' => 'success', 'gagal' => 'danger'];
@endphp
<div class="space-y-6" data-feeder-page>
    @if ($error)<x-dk::alert variant="danger" data-feeder-error>{{ $error }}</x-dk::alert>@endif
    @if ($connection)<x-dk::alert variant="success" data-feeder-connected>{{ $connection }}</x-dk::alert>@endif
    <x-dk::alert variant="warning">{{ $t('real_server_note') }}</x-dk::alert>

    <x-dk::card :title="$t('connection')">
        <p class="text-sm">{{ $configured ? $t('configured') : $t('not_configured') }}</p>
        @if ($canRun)
            <div class="mt-3 flex flex-wrap gap-2">
                <x-dk::button variant="outline" icon="plug" wire:click="testConnection" :disabled="! $configured" data-feeder-test data-help="{{ $t('help.test') }}">{{ $t('test_connection') }}</x-dk::button>
                <x-dk::button variant="outline" icon="download" wire:click="pullReferences" wire:loading.attr="disabled" :disabled="! $configured" data-feeder-pull data-help="{{ $t('help.pull') }}">{{ $t('pull_references') }}</x-dk::button>
            </div>
        @endif
        @if ($references !== [])
            <p class="mt-3 text-xs text-gray-500" data-feeder-references>{{ $t('references_label') }}:
                @foreach ($references as $kind => $n){{ $t('references.'.$kind) }} {{ $n }}@if (! $loop->last) · @endif @endforeach
            </p>
            <p class="mt-1 text-xs text-gray-500">{{ $t('references_help') }}</p>
        @endif
        @if ($pulled !== null)<x-dk::alert variant="success" class="mt-3" data-feeder-pulled>{{ $t('references_pulled', ['n' => array_sum($pulled)]) }}</x-dk::alert>@endif
    </x-dk::card>

    <x-dk::card :title="$t('entities')">
        @if ($periods !== null && $canRun)
            <div class="mb-4 max-w-xs">
                <label for="dk-feeder-period" class="dk-label">{{ $periods->label() }}</label>
                <select id="dk-feeder-period" wire:model="period" class="dk-input" data-feeder-period data-help="{{ $t('help.period') }}">
                    @foreach ($periods->options() as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
            </div>
        @endif
        @if ($entities === [])
            <p class="text-sm text-gray-500">{{ $t('no_entities') }}</p>
        @else
            <ul class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($entities as $key => $entity)
                    @php $c = $counts[$key] ?? []; @endphp
                    <li class="flex flex-wrap items-center gap-3 py-2" data-feeder-entity="{{ $key }}" @if ($loop->first) data-help="{{ $t('help.entities') }}" @endif>
                        <label class="flex min-w-0 flex-1 items-center gap-2 text-sm">
                            <input type="checkbox" value="{{ $key }}" wire:model="selected" @disabled(! $canRun) class="rounded border-gray-300">
                            {{ $entity->label() }}
                        </label>
                        @if (in_array($key, $removable, true))<x-dk::badge variant="gray" :title="$t('removable_help')">{{ $t('removable') }}</x-dk::badge>@endif
                        <x-dk::badge variant="success">{{ $t('synced', ['n' => $c['ok'] ?? 0]) }}</x-dk::badge>
                        @if (($c['error'] ?? 0) > 0)<x-dk::badge variant="danger">{{ $t('errors', ['n' => $c['error']]) }}</x-dk::badge>@endif
                    </li>
                @endforeach
            </ul>
            @if ($canRun)
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="dryRun" class="rounded border-gray-300" data-feeder-dry data-help="{{ $t('help.dry') }}"> {{ $t('dry_run') }}</label>
                    <div class="flex flex-wrap gap-2">
                        @if ($checkable !== [])<x-dk::button variant="outline" icon="git-compare" wire:click="check" :disabled="! $configured" data-feeder-check data-help="{{ $t('help.check') }}">{{ $t('check_run') }}</x-dk::button>@endif
                        <x-dk::button icon="cloud-upload" wire:click="start" data-feeder-start data-help="{{ $t('help.start') }}">{{ $t('start') }}</x-dk::button>
                    </div>
                </div>
                <p class="mt-2 text-xs text-gray-500">{{ $t('dry_run_help') }}</p>
                @if ($checkable !== [])<p class="mt-1 text-xs text-gray-500">{{ $t('check_help') }}</p>@endif
            @endif
        @endif
    </x-dk::card>

    <x-dk::card :title="$t('runs')">
        @if ($runs->isEmpty())
            <p class="text-sm text-gray-500">{{ $t('no_runs') }}</p>
        @else
            <ul class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($runs as $run)
                    <li class="flex flex-wrap items-center gap-3 py-2 text-sm">
                        <a href="{{ route('dk.feeder.admin.run', $run->id) }}" class="font-medium text-primary-600 hover:underline">#{{ $run->id }}</a>
                        <span class="text-gray-500">{{ $run->created_at->translatedFormat('j M Y H:i') }}</span>
                        @if ($run->mode === 'check')<x-dk::badge variant="info">{{ $t('check_short') }}</x-dk::badge>@elseif ($run->dry_run)<x-dk::badge variant="gray">{{ $t('dry_run_short') }}</x-dk::badge>@endif
                        @if (isset($run->options['only']))<x-dk::badge variant="gray">{{ $t('retry_short') }}</x-dk::badge>@endif
                        <x-dk::badge :variant="$badge[$run->status] ?? 'gray'">{{ $t('status.'.$run->status) }}</x-dk::badge>
                        <span class="ms-auto tabular-nums text-gray-500">{{ $t('totals', ['ok' => $run->ok, 'error' => $run->error, 'skip' => $run->skipped]) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-dk::card>
</div>
