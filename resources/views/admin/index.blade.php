<x-dk::layouts.admin :title="__('feeder::feeder.title')" :description="__('feeder::feeder.description')"
                     :breadcrumbs="[__('feeder::feeder.title') => null]">
    @can('feeder.sync.settings')
        <x-slot:actions>
            <x-dk::button variant="outline" icon="settings" :href="route('dk.admin.settings', ['category' => 'feeder'])">{{ __('feeder::feeder.settings.label') }}</x-dk::button>
        </x-slot:actions>
    @endcan
    @livewire('dk-feeder-page')
</x-dk::layouts.admin>
