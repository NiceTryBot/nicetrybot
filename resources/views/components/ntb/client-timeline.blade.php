@props([
    'events' => [],
    'first' => null,
    'last' => null,
    'marker' => null,
    'markerLabel' => null,
])

{{--
    What happened to a client, oldest first ($events, App\Support\ClientEvent), between its first and last
    requests when they're known, with $marker (a request's time) placed where it fell. Each line says how
    long after the one before it came.
--}}
@php
    $lines = collect($events)->map(fn (App\Support\ClientEvent $event) => ['at' => $event->at, 'event' => $event, 'request' => null]);

    foreach (array_filter(['first' => $first, 'last' => $last, 'marker' => $marker]) as $kind => $at) {
        $lines->push(['at' => $at, 'event' => null, 'request' => match ($kind) {
            'first' => __('First request'),
            'last' => __('Last request'),
            'marker' => $markerLabel ?? __('This request'),
        }]);
    }

    // A request seen at the same second as an event came before it: the edge saw it, then a rule acted.
    $lines = $lines->sortBy([fn (array $a, array $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp(), fn (array $a, array $b) => ($a['event'] !== null) <=> ($b['event'] !== null)])->values();
@endphp

<ol {{ $attributes->class('relative space-y-2 border-s border-line ps-4 dark:border-zinc-700') }} data-test="client-timeline">
    @foreach ($lines as $index => $line)
        @php($event = $line['event'])
        @php($previous = $lines[$index - 1]['at'] ?? null)
        <li class="relative text-xs" data-test="{{ $event ? 'timeline-event' : 'timeline-request' }}">
            <span @class([
                'absolute -start-[1.3rem] top-1 size-2 rounded-full ring-2 ring-white dark:ring-zinc-900',
                'bg-zinc-300 dark:bg-zinc-600' => $event === null || $event->ending,
                'bg-rose-500' => $event && ! $event->ending && $event->color === 'rose',
                'bg-sky-500' => $event && ! $event->ending && $event->color === 'sky',
                'bg-teal-500' => $event && ! $event->ending && $event->color === 'teal',
                'bg-amber-500' => $event && ! $event->ending && ! in_array($event->color, ['rose', 'sky', 'teal'], true),
            ])></span>
            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <span class="font-mono whitespace-nowrap text-zinc-500 tabular-nums dark:text-zinc-400" title="{{ \App\Support\ViewerTime::of($line['at'])->toDayDateTimeString() }} {{ \App\Support\ViewerTime::abbreviation() }}">{{ \App\Support\ViewerTime::format($line['at'], 'M j, H:i:s') }}</span>
                @if ($previous && $line['at']->getTimestamp() > $previous->getTimestamp())
                    <span class="font-mono text-[0.65rem] whitespace-nowrap text-zinc-400">+{{ $previous->diffForHumans($line['at'], syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE, short: true, parts: 2) }}</span>
                @endif
                @if ($event)
                    <span @class(['font-medium', 'text-zinc-500 dark:text-zinc-400' => $event->ending, 'text-ink dark:text-white' => ! $event->ending])>{{ $event->label }}</span>
                    @if ($event->badge)
                        @if ($event->href)
                            <a href="{{ $event->href }}" wire:navigate x-on:click.stop>
                                <flux:badge size="sm" :color="$event->ending ? 'zinc' : $event->color">{{ $event->badge }}</flux:badge>
                            </a>
                        @else
                            <flux:badge size="sm" :color="$event->ending ? 'zinc' : $event->color">{{ $event->badge }}</flux:badge>
                        @endif
                    @elseif ($event->href)
                        <a href="{{ $event->href }}" wire:navigate x-on:click.stop class="text-zinc-400 hover:text-ink dark:hover:text-white"><flux:icon.arrow-up-right variant="micro" class="size-3" /></a>
                    @endif
                    @if ($event->detail)
                        <span class="text-zinc-500 dark:text-zinc-400">{{ $event->detail }}</span>
                    @endif
                @else
                    <span @class(['font-medium', 'text-coral-700 dark:text-coral-300' => $line['request'] === ($markerLabel ?? __('This request')), 'text-zinc-500 dark:text-zinc-400' => $line['request'] !== ($markerLabel ?? __('This request'))])>{{ $line['request'] }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ol>
