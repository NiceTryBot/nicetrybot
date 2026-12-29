<?php

namespace App\Support;

use App\Addons\Addons;
use App\Addons\AddonSwitchboard;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;

/**
 * The time zone the person using the app reads times in. Everything is recorded and queried in UTC;
 * only what's shown (a timestamp, a chart's bars and their labels) is turned to the viewer's zone.
 *
 * Which zone: while privacy mode is on, the one picked for it in the top bar (UTC until one is), kept
 * for the next time it's on; otherwise the one picked in the top bar, until it's cleared, then the
 * one on the user's profile. The top bar's picks and whether privacy mode is on (which lives in the
 * browser) come as cookies. Without a signed-in user (a queued job, the console, a public page)
 * it's UTC. Nothing is kept between calls, so it's safe under Octane.
 */
final class ViewerTime
{
    public const string DEFAULT = 'UTC';

    /**
     * The zone picked in the top bar while privacy mode is off. Set by the browser, so not encrypted.
     */
    public const string ZONE_COOKIE = 'nicetrybot_timezone';

    /**
     * The zone picked in the top bar while privacy mode is on. Set by the browser, so not encrypted.
     */
    public const string PRIVATE_ZONE_COOKIE = 'nicetrybot_private_timezone';

    /**
     * Whether privacy mode is on in the browser: "1" or "0". It's on until turned off, as the
     * add-on's script has it.
     */
    public const string PRIVACY_COOKIE = 'nicetrybot_privacy';

    public const string PRIVACY_ADDON = 'privacy-mode';

    /**
     * The viewer's time zone identifier, e.g. "America/Los_Angeles".
     */
    public static function zone(): string
    {
        // Outside a booted app (a plain unit test) there's no one signed in to ask.
        if (! app()->bound('auth') || auth()->user() === null) {
            return self::DEFAULT;
        }

        return self::privacyOn() ? self::privateZone() : self::everydayZone();
    }

    /**
     * The zone times read in while privacy mode is off: the top bar's pick, or else the profile's.
     */
    public static function everydayZone(): string
    {
        return self::cookieZone(self::ZONE_COOKIE) ?? self::profileZone();
    }

    /**
     * The zone times read in while privacy mode is on: the top bar's pick for it, or else UTC.
     */
    public static function privateZone(): string
    {
        return self::cookieZone(self::PRIVATE_ZONE_COOKIE) ?? self::DEFAULT;
    }

    /**
     * The zone on the signed-in user's profile, or UTC.
     */
    public static function profileZone(): string
    {
        $user = auth()->user();
        $zone = $user instanceof User ? $user->timezone : null;

        return is_string($zone) && self::isValid($zone) ? $zone : self::DEFAULT;
    }

    /**
     * Whether the zone in use is a top-bar pick that clearing would undo.
     */
    public static function isPicked(): bool
    {
        return self::cookieZone(self::privacyOn() ? self::PRIVATE_ZONE_COOKIE : self::ZONE_COOKIE) !== null;
    }

    /**
     * Whether privacy mode can be turned on here: its add-on is installed and on.
     */
    public static function privacyAvailable(): bool
    {
        return app(Addons::class)->has(self::PRIVACY_ADDON) && app(AddonSwitchboard::class)->isOn(self::PRIVACY_ADDON);
    }

    /**
     * Whether privacy mode is on in the viewer's browser, as its cookie last said. Like the add-on's
     * script, it's on until turned off.
     */
    public static function privacyOn(): bool
    {
        return self::privacyAvailable() && request()->cookie(self::PRIVACY_COOKIE) !== '0';
    }

    /**
     * The viewer's offset from UTC now, short, as the top bar shows it: "00", "−08", "+05:30".
     */
    public static function shortOffset(?string $zone = null): string
    {
        $offset = CarbonImmutable::now($zone ?? self::zone())->getOffset();

        if ($offset === 0) {
            return '00';
        }

        $minutes = intdiv(abs($offset), 60);
        $label = sprintf('%02d', intdiv($minutes, 60)).($minutes % 60 === 0 ? '' : sprintf(':%02d', $minutes % 60));

        return ($offset < 0 ? '−' : '+').$label;
    }

    private static function cookieZone(string $cookie): ?string
    {
        $zone = request()->cookie($cookie);

        return is_string($zone) && self::isValid($zone) ? $zone : null;
    }

    /**
     * A moment (or a Unix timestamp) in the viewer's zone, for showing. Don't hand the result to a
     * query: bindings are written as wall-clock time, so they'd no longer read as UTC.
     */
    public static function of(CarbonInterface|int|string $moment): CarbonImmutable
    {
        $moment = match (true) {
            is_int($moment) => CarbonImmutable::createFromTimestampUTC($moment),
            is_string($moment) => CarbonImmutable::parse($moment, 'UTC'),
            default => $moment->toImmutable(),
        };

        return $moment->setTimezone(self::zone());
    }

    /**
     * Format a moment in the viewer's zone.
     */
    public static function format(CarbonInterface|int|string $moment, string $format): string
    {
        return self::of($moment)->format($format);
    }

    /**
     * Label a chart bar that starts at a moment and lasts so many seconds. A bar of a day or longer is
     * named by the local day nearest its start, so the hour a daylight-saving change shifts it by
     * doesn't name the day before.
     */
    public static function barLabel(CarbonInterface|int $start, int $seconds, string $format): string
    {
        $local = self::of($start);

        return ($seconds >= 86_400 ? $local->addHours(12)->startOfDay() : $local)->format($format);
    }

    /**
     * The viewer's zone's short name now, e.g. "PST", or its offset where it has none, e.g. "+0530".
     */
    public static function abbreviation(): string
    {
        $abbreviation = CarbonImmutable::now(self::zone())->format('T');

        return preg_match('/^[+-]\d+$/', $abbreviation) === 1
            ? CarbonImmutable::now(self::zone())->format('O')
            : $abbreviation;
    }

    /**
     * Seconds after the Unix epoch that bars of so many seconds line up with so each starts on a local
     * boundary (midnight, the hour): the epoch-relative alignment the bars would have in UTC, shifted by
     * the viewer's offset from UTC now.
     */
    public static function alignment(int $seconds, int $utcAlignment = 0): int
    {
        $offset = CarbonImmutable::now(self::zone())->getOffset();

        return (($utcAlignment - $offset) % $seconds + $seconds) % $seconds;
    }

    /**
     * The start of the viewer's day a moment falls in, as a UTC moment fit for a query.
     */
    public static function startOfDay(CarbonInterface $moment): CarbonImmutable
    {
        return self::of($moment)->startOfDay()->utc();
    }

    /**
     * Whether a zone identifier is one PHP knows, older aliases (like Asia/Calcutta, which some browsers
     * still give) included.
     */
    public static function isValid(string $zone): bool
    {
        // The same for every request, so it's safe to keep under Octane.
        static $identifiers = null;
        $identifiers ??= array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));

        return isset($identifiers[$zone]);
    }

    /**
     * Every zone a viewer can choose, keyed by identifier, labelled with its offset now, e.g.
     * "America/Los_Angeles" => "(UTC−08:00) America/Los Angeles".
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (DateTimeZone::listIdentifiers() as $zone) {
            $offset = CarbonImmutable::now($zone)->format('P');
            $options[$zone] = '(UTC'.str_replace('-', '−', $offset).') '.str_replace('_', ' ', $zone);
        }

        return $options;
    }
}
