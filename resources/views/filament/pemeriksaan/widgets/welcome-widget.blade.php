@php
    $user = filament()->auth()->user();
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex items-center gap-x-3">
            <x-filament-panels::avatar.user size="lg" :user="$user" />
            <div class="flex-1">
                <h2 class="text-base font-semibold leading-6 text-gray-950 dark:text-white">Selamat datang</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ filament()->getUserName($user) }}</p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    Portal pemeriksaan similaritas dan publikasi skripsi.
                </p>
            </div>
        </div>

        <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach ($this->getCounts() as $label => $count)
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                    <dd class="text-2xl font-semibold text-gray-950 dark:text-white">{{ $count }}</dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>
</x-filament-widgets::widget>
