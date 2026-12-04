<x-dk::layouts.admin :title="__('feeder::feeder.run_title', ['id' => $run->id])" :description="$run->created_at->translatedFormat('j M Y H:i')"
                     :breadcrumbs="[__('feeder::feeder.title') => route('dk.feeder.admin.index'), '#'.$run->id => null]">
    @livewire('dk-feeder-run-log', ['runId' => $run->id])
</x-dk::layouts.admin>
