@php
    $t = fn (string $k, array $r = []) => __('feeder::feeder.'.$k, $r);
    $badge = ['antre' => 'gray', 'berjalan' => 'info', 'selesai' => 'success', 'gagal' => 'danger'];
    $rowBadge = ['ok' => 'success', 'error' => 'danger', 'skip' => 'gray', 'dry' => 'info', 'deleted' => 'warning', 'diff' => 'warning'];
@endphp
<div class="space-y-6" @unless ($run->finished()) wire:poll.3s @endunless data-feeder-run="{{ $run->status }}">
    <div class="grid gap-4 sm:grid-cols-4">
        <x-dk::card><p class="text-sm text-gray-500">{{ $t('status_label') }}</p>
            <p class="mt-1"><x-dk::badge :variant="$badge[$run->status] ?? 'gray'">{{ $t('status.'.$run->status) }}</x-dk::badge>@if ($run->mode === 'check') <x-dk::badge variant="info">{{ $t('check_short') }}</x-dk::badge>@elseif ($run->dry_run) <x-dk::badge variant="gray">{{ $t('dry_run_short') }}</x-dk::badge>@endif
                @if (! empty($run->options['period_label']))<span class="text-xs text-gray-500">{{ $run->options['period_label'] }}</span>@endif</p>
            @if ($run->current)<p class="mt-1 text-xs text-gray-500">{{ $t('current', ['entity' => $labels[$run->current] ?? $run->current]) }}</p>@endif</x-dk::card>
        <x-dk::card><p class="text-sm text-gray-500">{{ $t('row.ok') }}</p><p class="mt-1 text-xl font-semibold tabular-nums" data-feeder-ok>{{ $run->ok }}</p></x-dk::card>
        <x-dk::card><p class="text-sm text-gray-500">{{ $t('row.error') }}</p><p class="mt-1 text-xl font-semibold tabular-nums" data-feeder-errors>{{ $run->error }}</p></x-dk::card>
        <x-dk::card><p class="text-sm text-gray-500">{{ $t('row.skip') }}</p><p class="mt-1 text-xl font-semibold tabular-nums">{{ $run->skipped }}</p></x-dk::card>
    </div>
    @if ($run->message)<x-dk::alert variant="danger" data-feeder-run-message>{{ $run->message }}</x-dk::alert>@endif
    @if ($canRun && $run->finished() && $run->error > 0 && $run->mode === 'sync')
        <div class="flex justify-end"><x-dk::button variant="outline" icon="rotate-ccw" wire:click="retryErrors" data-feeder-retry>{{ $t('retry_errors', ['n' => $run->error]) }}</x-dk::button></div>
    @endif

    <x-dk::card :title="$t('log')">
        <x-slot:actions>
            <select wire:model.live="status" class="dk-input h-8 py-0 text-sm" aria-label="{{ $t('status_label') }}">
                <option value="">{{ $t('all') }}</option>
                @foreach (['error', 'ok', 'dry', 'skip', 'deleted', 'diff'] as $s)<option value="{{ $s }}">{{ $t('row.'.$s) }}</option>@endforeach
            </select>
        </x-slot:actions>
        @if ($logs->isEmpty())
            <p class="text-sm text-gray-500">{{ $t('log_empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100 dark:divide-gray-800" data-feeder-log>
                @foreach ($logs as $log)
                    <li class="flex flex-wrap items-start gap-3 py-2 text-sm">
                        <x-dk::badge :variant="$rowBadge[$log->status] ?? 'gray'">{{ $t('row.'.$log->status) }}</x-dk::badge>
                        <span class="text-gray-500">{{ $labels[$log->entity] ?? $log->entity }}</span>
                        <span class="font-medium">{{ $log->label }}</span>
                        @if ($log->message)<span class="w-full text-xs text-gray-600 dark:text-gray-400">{{ $log->message }}</span>@endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $logs->links() }}</div>
        @endif
    </x-dk::card>
</div>
