<x-filament-panels::page>
    @include('filament.dbs.pages.partials.schedule-planner-styles')

    <div class="sp-page">
        @include('filament.dbs.pages.partials.schedule-planner-toolbar')

        <div class="sp-layout">
            <div class="sp-main">
                @include('filament.dbs.pages.partials.schedule-planner-grid')
                @include('filament.dbs.pages.partials.schedule-planner-conflicts')
                @include('filament.dbs.pages.partials.schedule-planner-unavailability')
            </div>

            <aside class="sp-side">
                @include('filament.dbs.pages.partials.schedule-planner-form')
                @include('filament.dbs.pages.partials.schedule-planner-waiting')
            </aside>
        </div>
    </div>

    @include('filament.dbs.pages.partials.schedule-planner-export')
</x-filament-panels::page>
