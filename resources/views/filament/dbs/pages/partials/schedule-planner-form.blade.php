<x-filament::section compact>
    <x-slot name="heading">Tempatkan rencana</x-slot>

    @if (! $form['active'])
        <p class="sp-muted">Pilih pendaftaran dari daftar di bawah, atau "Ubah" pada rencana di grid.</p>
    @else
        <div class="sp-form">
            <div>
                <div class="sp-entry-name">{{ $form['application']['student'] }}</div>
                <div class="sp-muted">{{ $form['application']['type'] }}</div>
                <p class="sp-entry-name" role="status">{{ $form['application']['target'] }}</p>
                @if ($form['application']['currentPlan'])
                    <p class="sp-entry-note"><span class="sp-tag sp-tag-plan">{{ $form['application']['currentPlan'] }}</span></p>
                @endif
            </div>

            <div class="sp-form-row">
                <div class="sp-field">
                    <label for="sp-slot" class="sp-field-label">Slot</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="sp-slot" wire:model.live="placement.slot">
                            <option value="">Pilih slot</option>
                            @foreach ($form['slots'] as $number => $label)
                                <option value="{{ $number }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="sp-field">
                    <label for="sp-room" class="sp-field-label">Ruang</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="sp-room" wire:model.live="placement.room">
                            <option value="">Pilih ruang</option>
                            @foreach ($form['rooms'] as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>

            @if ($form['isOnline'])
                <div class="sp-field">
                    <label for="sp-online-link" class="sp-field-label">Tautan ujian daring</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="sp-online-link" type="url" wire:model.live.debounce.500ms="placement.online.link" placeholder="https://..." />
                    </x-filament::input.wrapper>
                </div>
                <div class="sp-form-row">
                    <div class="sp-field">
                        <label for="sp-online-user" class="sp-field-label">Meeting ID</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="sp-online-user" type="text" wire:model.blur="placement.online.user" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="sp-field">
                        <label for="sp-online-password" class="sp-field-label">Passcode</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="sp-online-password" type="text" wire:model.blur="placement.online.password" />
                        </x-filament::input.wrapper>
                    </div>
                </div>
            @endif

            @foreach ($form['roles'] as $key => $roleLabel)
                <div class="sp-field">
                    <label for="sp-dosen-{{ $key }}" class="sp-field-label">{{ $roleLabel }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="sp-dosen-{{ $key }}" wire:model.live="placement.dosen.{{ $key }}">
                            <option value="">Belum dipilih</option>
                            @foreach ($form['dosenOptions'] as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            @endforeach

            @include('filament.dbs.pages.partials.schedule-planner-preview')

            <div class="sp-actions">
                @if ($awaitingConfirmation)
                    <x-filament::button color="danger" icon="heroicon-m-exclamation-triangle" wire:click="submitPlacement(true)">
                        Simpan meski bentrok
                    </x-filament::button>
                @else
                    <x-filament::button wire:click="submitPlacement" wire:loading.attr="disabled" wire:target="submitPlacement">
                        Simpan rencana
                    </x-filament::button>
                @endif
                <x-filament::button color="gray" wire:click="resetPlacement">Batal</x-filament::button>
            </div>
        </div>
    @endif
</x-filament::section>
