@use('App\Support\ViewerTime')

{{--
    The time zone times read in, beside the privacy toggle: its offset from UTC ("−08", "00"), and a
    menu to read them in another zone for a while. While privacy mode is on it picks privacy mode's own
    zone (UTC until one is), kept for the next time it's on; otherwise a pick lasts until it's cleared,
    then times read in the profile's zone. The picks and whether privacy mode is on go to the server as
    cookies (see App\Support\ViewerTime), and the page reloads so every time on it is drawn again.
--}}
@auth
    @php
        $zone = ViewerTime::zone();
        $privacyOn = ViewerTime::privacyOn();
        $everydayZone = ViewerTime::everydayZone();
        $privateZone = ViewerTime::privateZone();
        $profileZone = ViewerTime::profileZone();
    @endphp

    <div
        class="relative"
        x-data="{
            open: false,
            other: '',
            zones: [],
            rendered: @js($zone),
            everydayZone: @js($everydayZone),
            privateZone: @js($privateZone),
            privacyAvailable: @js(ViewerTime::privacyAvailable()),
            privacy: @js($privacyOn),
            browser: (() => { try { return Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) { return null; } })(),
            cookie(name, value) {
                document.cookie = value === null
                    ? `${name}=; max-age=0; path=/; samesite=lax`
                    : `${name}=${encodeURIComponent(value)}; max-age=31536000; path=/; samesite=lax`;
            },
            pickCookie() {
                return this.privacy ? @js(ViewerTime::PRIVATE_ZONE_COOKIE) : @js(ViewerTime::ZONE_COOKIE);
            },
            pick(zone) {
                if (! zone) {
                    return;
                }
                this.cookie(this.pickCookie(), zone);
                window.location.reload();
            },
            clear() {
                this.cookie(this.pickCookie(), null);
                window.location.reload();
            },
            showMenu() {
                this.open = ! this.open;
                if (this.open && this.zones.length === 0) {
                    try { this.zones = Intl.supportedValuesOf('timeZone'); } catch (e) { this.zones = []; }
                }
            },
            {{-- Tell the server whether privacy mode is on, and draw the page again if that changes the zone. --}}
            syncPrivacy(enabled, guarded = false) {
                this.cookie(@js(ViewerTime::PRIVACY_COOKIE), enabled ? '1' : '0');
                if ((enabled ? this.privateZone : this.everydayZone) === this.rendered) {
                    return;
                }
                if (guarded) {
                    let last = 0;
                    try { last = Number(sessionStorage.getItem('nicetrybot:timezone-sync') ?? 0); } catch (e) {}
                    if (Date.now() - last < 5000) {
                        return;
                    }
                    try { sessionStorage.setItem('nicetrybot:timezone-sync', String(Date.now())); } catch (e) {}
                }
                window.location.reload();
            },
            init() {
                if (! this.privacyAvailable) {
                    return;
                }
                const enabled = window.privacyMode?.enabled ?? document.documentElement.classList.contains('privacy-mode');
                if (enabled !== this.privacy) {
                    this.syncPrivacy(enabled, true);
                }
            },
        }"
        x-on:privacy-mode-changed.window="privacyAvailable && syncPrivacy($event.detail.enabled)"
        x-on:keydown.escape.window="open = false"
        x-on:click.outside="open = false"
        data-test="timezone-picker"
    >
        <button
            type="button"
            x-on:click="showMenu()"
            x-bind:aria-expanded="open.toString()"
            title="{{ __('Times in :zone (:abbreviation)', ['zone' => $zone, 'abbreviation' => ViewerTime::abbreviation()]) }}"
            aria-label="{{ __('Time zone: :zone', ['zone' => $zone]) }}"
            @class([
                'inline-flex h-8 items-center gap-1.5 rounded-lg border px-2 text-xs font-medium transition sm:px-2.5',
                'border-line bg-white text-zinc-500 hover:text-ink dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400 dark:hover:text-white',
            ])
            data-test="timezone-chip"
        >
            <flux:icon.clock variant="micro" class="size-4" />
            <span class="font-mono text-[0.7rem] tabular-nums">{{ ViewerTime::shortOffset($zone) }}</span>
        </button>

        <div
            x-show="open"
            x-cloak
            x-transition.opacity.duration.100ms
            class="absolute end-0 z-20 mt-2 w-72 rounded-xl border border-line bg-white p-3 text-sm shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
        >
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ $privacyOn ? __('Privacy mode is on. Times read in') : __('Times read in') }}
            </p>
            <p class="mt-0.5 font-medium text-ink dark:text-white">
                {{ $zone }} <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ ViewerTime::abbreviation() }}</span>
            </p>

            <div class="mt-3 flex flex-col gap-1">
                @foreach (array_unique(array_filter([ViewerTime::DEFAULT, $profileZone])) as $choice)
                    <button
                        type="button"
                        x-on:click="pick(@js($choice))"
                        @class([
                            'flex items-center justify-between rounded-lg px-2 py-1.5 text-start text-sm transition hover:bg-zinc-100 dark:hover:bg-zinc-800',
                            'font-medium text-ink dark:text-white' => $choice === $zone,
                            'text-zinc-600 dark:text-zinc-300' => $choice !== $zone,
                        ])
                        data-test="timezone-choice"
                    >
                        <span>
                            {{ $choice }}
                            @if ($choice === $profileZone && $profileZone !== ViewerTime::DEFAULT)
                                <span class="text-xs text-zinc-400">· {{ __('profile') }}</span>
                            @endif
                        </span>
                        <span class="font-mono text-xs text-zinc-400 tabular-nums">{{ ViewerTime::shortOffset($choice) }}</span>
                    </button>
                @endforeach

                <template x-if="browser && browser !== @js(ViewerTime::DEFAULT) && browser !== @js($profileZone)">
                    <button
                        type="button"
                        x-on:click="pick(browser)"
                        class="flex items-center justify-between rounded-lg px-2 py-1.5 text-start text-sm text-zinc-600 transition hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        x-bind:class="browser === rendered && 'font-medium text-ink dark:text-white'"
                    >
                        <span><span x-text="browser"></span> <span class="text-xs text-zinc-400">· {{ __('browser') }}</span></span>
                    </button>
                </template>
            </div>

            <select
                x-model="other"
                x-on:change="pick(other)"
                class="mt-2 w-full rounded-lg border border-line bg-white px-2 py-1.5 text-sm text-zinc-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300"
                aria-label="{{ __('Another time zone') }}"
            >
                <option value="">{{ __('Another zone…') }}</option>
                <template x-for="option in zones" :key="option">
                    <option x-bind:value="option" x-text="option.replaceAll('_', ' ')"></option>
                </template>
            </select>

            @if (ViewerTime::isPicked())
                <button
                    type="button"
                    x-on:click="clear()"
                    class="mt-3 w-full rounded-lg border border-line px-2 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                    data-test="timezone-clear"
                >
                    {{ $privacyOn ? __('Clear (back to UTC)') : __('Clear (back to :zone, your profile\'s)', ['zone' => $profileZone]) }}
                </button>
            @endif

            @if (ViewerTime::privacyAvailable())
                <p class="mt-3 text-xs text-zinc-400">
                    {{ $privacyOn
                        ? __('Kept for privacy mode. With it off, times read in :zone.', ['zone' => $everydayZone])
                        : __('With privacy mode on, times read in :zone.', ['zone' => $privateZone]) }}
                </p>
            @endif
        </div>
    </div>
@endauth
