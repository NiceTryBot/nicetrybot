{{--
    Draws the controls for a list of obstacle settings, from the settings' own descriptions, so a new
    obstacle needs no UI code of its own. Used for an obstacle's own config and for the config a routine
    hands the obstacle it escalates to.

    @param  list<\App\Gym\ObstacleSetting>  $settings
    @param  array<string, mixed>  $config       The configured values, keyed by setting.
    @param  string  $modelPrefix                 The wire:model path the controls bind under, e.g. "obstacles.0.config".
    @param  string  $keyPrefix                   A prefix that makes each control's wire:key unique on the page.
    @param  bool  $canManage
--}}
<div class="grid grid-cols-[minmax(0,1fr)] gap-x-6 gap-y-5 sm:grid-cols-2">
    @foreach ($settings as $setting)
        @php
            $value = $config[$setting->key] ?? $setting->default;
            $model = "{$modelPrefix}.{$setting->key}";
        @endphp

        <div wire:key="{{ $keyPrefix }}-{{ $setting->key }}" @class(['sm:col-span-2' => in_array($setting->type, ['text', 'choices'], true)])>
            @switch($setting->type)
                @case('range')
                    <div x-data="{ value: {{ (int) $value }} }">
                        <div class="flex items-baseline justify-between gap-2">
                            <label class="text-sm font-medium" for="{{ $model }}">{{ $setting->label }}</label>
                            <span class="font-mono text-xs text-zinc-600 tabular-nums dark:text-zinc-300"><span x-text="value">{{ (int) $value }}</span> {{ $setting->unit }}</span>
                        </div>
                        <input
                            id="{{ $model }}"
                            type="range"
                            min="{{ $setting->min }}"
                            max="{{ $setting->max }}"
                            step="{{ $setting->step }}"
                            wire:model.live.change="{{ $model }}"
                            x-on:input="value = $event.target.value"
                            @disabled(! $canManage)
                            class="mt-2 w-full accent-coral-500"
                        />
                        <div class="flex justify-between font-mono text-[0.65rem] text-zinc-400"><span>{{ $setting->min }}</span><span>{{ $setting->max }}</span></div>
                    </div>
                    @break
                @case('choice')
                    @if (count($setting->options) <= 3 && max(array_map('mb_strlen', $setting->options)) <= 14)
                        <p class="mb-2 text-sm font-medium">{{ $setting->label }}</p>
                        <flux:radio.group wire:model.live="{{ $model }}" variant="segmented" size="sm" :disabled="! $canManage">
                            @foreach ($setting->options as $optionValue => $optionLabel)
                                <flux:radio :value="$optionValue" :label="$optionLabel" />
                            @endforeach
                        </flux:radio.group>
                    @else
                        <flux:select wire:model.live="{{ $model }}" :label="$setting->label" size="sm" :disabled="! $canManage">
                            @foreach ($setting->options as $optionValue => $optionLabel)
                                <flux:select.option :value="$optionValue">{{ $optionLabel }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                    @break
                @case('choices')
                    <p class="mb-2 text-sm font-medium">{{ $setting->label }}</p>
                    <div class="flex flex-wrap gap-2" data-test="setting-choices">
                        @foreach ($setting->options as $optionValue => $optionLabel)
                            <label wire:key="{{ $keyPrefix }}-choice-{{ $optionValue }}" @class([
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-3 py-1 text-sm select-none has-focus-visible:ring-2 has-focus-visible:ring-coral-400',
                                'border-coral-400 bg-coral-50 text-coral-800 dark:border-coral-500/60 dark:bg-coral-500/10 dark:text-coral-200' => in_array((string) $optionValue, (array) $value, true),
                                'border-line text-zinc-600 hover:border-zinc-400 dark:border-zinc-700 dark:text-zinc-300' => ! in_array((string) $optionValue, (array) $value, true),
                                'pointer-events-none opacity-60' => ! $canManage,
                            ])>
                                <input type="checkbox" value="{{ $optionValue }}" wire:model.live="{{ $model }}" class="sr-only" @disabled(! $canManage) />
                                @if (in_array((string) $optionValue, (array) $value, true))
                                    <flux:icon.check variant="micro" class="size-3.5" />
                                @endif
                                {{ $optionLabel }}
                            </label>
                        @endforeach
                    </div>
                    @break
                @case('toggle')
                    <flux:switch wire:model.live="{{ $model }}" :label="$setting->label" :disabled="! $canManage" class="mt-6" />
                    @break
                @case('text')
                    <flux:input wire:model.live.debounce.500ms="{{ $model }}" :label="$setting->label" size="sm" :maxlength="$setting->max" :disabled="! $canManage" />
                    @break
            @endswitch

            @if ($setting->help)
                <p class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $setting->help }}</p>
            @endif
        </div>
    @endforeach
</div>
