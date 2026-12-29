<?php

use App\Actions\Analytics\SummarizeTraffic;
use App\Addons\AddonSwitchboard;
use App\Enums\ChartInterval;
use App\Enums\TrafficPeriod;
use App\Models\AddonSwitch;
use App\Models\Domain;
use App\Models\EdgeRequest;
use App\Models\User;
use App\Support\ViewerTime;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/**
 * Set the cookies the top bar's script sends: whether privacy mode is on, and the zones picked.
 *
 * @param  array<string, string>  $cookies
 */
function browserCookies(array $cookies): void
{
    foreach ($cookies as $name => $value) {
        request()->cookies->set($name, $value);
    }
}

test('a request\'s time reads in the viewer\'s time zone, though it\'s kept in UTC', function () {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->create(['timezone' => 'America/Los_Angeles']);
    $domain = Domain::factory()->for($user->currentTeam)->create();
    $request = EdgeRequest::factory()->for($domain)->create(['occurred_at' => '2026-11-13 09:00:00']);

    $this->actingAs($user);

    Livewire::withCookies([ViewerTime::PRIVACY_COOKIE => '0'])->test('pages::activity.index')
        ->assertSee('Nov 13, 01:00:00')
        ->assertDontSee('Nov 13, 09:00:00');

    expect($request->fresh()->getRawOriginal('occurred_at'))->toStartWith('2026-11-13 09:00:00');
});

test('without a time zone chosen, times read in UTC', function () {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->create();
    $domain = Domain::factory()->for($user->currentTeam)->create();
    EdgeRequest::factory()->for($domain)->create(['occurred_at' => '2026-11-13 09:00:00']);

    $this->actingAs($user);

    Livewire::withCookies([ViewerTime::PRIVACY_COOKIE => '0'])->test('pages::activity.index')->assertSee('Nov 13, 09:00:00');
});

test('day bars start at the viewer\'s midnight and count their requests by the viewer\'s day', function () {
    $now = CarbonImmutable::parse('2026-10-14 20:00:00', 'UTC');
    $user = User::factory()->create(['timezone' => 'America/Los_Angeles']);
    $domain = Domain::factory()->for($user->currentTeam)->create();
    // Oct 14 03:00 UTC is still Oct 13 (20:00 PDT) in Los Angeles.
    EdgeRequest::factory()->for($domain)->create(['occurred_at' => '2026-10-14 03:00:00']);

    $this->actingAs($user);
    $this->travelTo($now);
    browserCookies([ViewerTime::PRIVACY_COOKIE => '0']);

    $buckets = collect(app(SummarizeTraffic::class)->handle($user->currentTeam, TrafficPeriod::Week, now: $now)->buckets);

    expect($buckets->last())->toMatchArray(['label' => 'Oct 14', 'start' => strtotime('2026-10-14 07:00:00 UTC'), 'humans' => 0])
        ->and($buckets->firstWhere('label', 'Oct 13'))->toMatchArray(['start' => strtotime('2026-10-13 07:00:00 UTC'), 'humans' => 1])
        ->and(ChartInterval::Day->floor($now)->getTimestamp())->toBe(strtotime('2026-10-14 07:00:00 UTC'))
        ->and(ChartInterval::Week->floor($now)->getTimestamp())->toBe(strtotime('2026-10-12 07:00:00 UTC'));
});

test('a day bar a daylight-saving change shifted by an hour is still named for its day', function () {
    // PST now, so the month's bars start at 08:00 UTC; those from before Nov 1 begin at 01:00 PDT.
    $now = CarbonImmutable::parse('2026-11-20 20:00:00', 'UTC');
    $user = User::factory()->create(['timezone' => 'America/Los_Angeles']);

    $this->actingAs($user);
    $this->travelTo($now);
    browserCookies([ViewerTime::PRIVACY_COOKIE => '0']);

    $labels = collect(app(SummarizeTraffic::class)->handle($user->currentTeam, TrafficPeriod::Month, now: $now)->buckets)->pluck('label');

    expect($labels->first())->toBe('Oct 22')
        ->and($labels->last())->toBe('Nov 20')
        ->and($labels->unique())->toHaveCount(30);
});

test('while privacy mode is on, times read in UTC until a zone is picked for it, and that pick is kept', function () {
    $user = User::factory()->create(['timezone' => 'America/Los_Angeles']);
    $this->actingAs($user);

    // Privacy mode is on until it's turned off, so a browser that hasn't said reads UTC too.
    expect(ViewerTime::zone())->toBe('UTC');

    browserCookies([ViewerTime::PRIVACY_COOKIE => '1', ViewerTime::ZONE_COOKIE => 'Europe/Paris']);
    expect(ViewerTime::zone())->toBe('UTC');

    browserCookies([ViewerTime::PRIVATE_ZONE_COOKIE => 'Asia/Tokyo']);
    expect(ViewerTime::zone())->toBe('Asia/Tokyo')
        ->and(ViewerTime::isPicked())->toBeTrue();

    browserCookies([ViewerTime::PRIVACY_COOKIE => '0']);
    expect(ViewerTime::zone())->toBe('Europe/Paris');
});

test('with privacy mode off, a zone picked in the top bar reads until it\'s cleared, then the profile\'s does', function () {
    $user = User::factory()->create(['timezone' => 'America/Los_Angeles']);
    $this->actingAs($user);
    browserCookies([ViewerTime::PRIVACY_COOKIE => '0', ViewerTime::PRIVATE_ZONE_COOKIE => 'Asia/Tokyo']);

    expect(ViewerTime::zone())->toBe('America/Los_Angeles')
        ->and(ViewerTime::isPicked())->toBeFalse();

    browserCookies([ViewerTime::ZONE_COOKIE => 'Europe/Paris']);
    expect(ViewerTime::zone())->toBe('Europe/Paris')
        ->and(ViewerTime::isPicked())->toBeTrue();

    request()->cookies->remove(ViewerTime::ZONE_COOKIE);
    expect(ViewerTime::zone())->toBe('America/Los_Angeles');
});

test('a zone cookie that names no zone is ignored', function () {
    $this->actingAs(User::factory()->create(['timezone' => 'America/Los_Angeles']));
    browserCookies([ViewerTime::PRIVACY_COOKIE => '0', ViewerTime::ZONE_COOKIE => 'Mars/Olympus_Mons']);

    expect(ViewerTime::zone())->toBe('America/Los_Angeles');
});

test('with the privacy mode add-on off, the privacy cookie is ignored', function () {
    AddonSwitch::factory()->create(['slug' => ViewerTime::PRIVACY_ADDON]);
    app(AddonSwitchboard::class)->forget();
    $this->actingAs(User::factory()->create(['timezone' => 'America/Los_Angeles']));
    browserCookies([ViewerTime::PRIVACY_COOKIE => '1']);

    expect(ViewerTime::privacyOn())->toBeFalse()
        ->and(ViewerTime::zone())->toBe('America/Los_Angeles');
});

test('the top bar shows the zone\'s offset from UTC, and offers to clear a pick', function () {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->create(['timezone' => 'America/Los_Angeles']);

    $this->actingAs($user)
        ->withUnencryptedCookies([ViewerTime::PRIVACY_COOKIE => '0'])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="timezone-chip"', '−08'], escape: false)
        ->assertDontSee('data-test="timezone-clear"', escape: false);

    $this->withUnencryptedCookies([ViewerTime::PRIVACY_COOKIE => '0', ViewerTime::ZONE_COOKIE => 'Asia/Kolkata'])
        ->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="timezone-chip"', '+05:30'], escape: false)
        ->assertSee('data-test="timezone-clear"', escape: false);

    $this->withUnencryptedCookies([ViewerTime::PRIVACY_COOKIE => '1'])
        ->get(route('dashboard'))
        ->assertSeeInOrder(['data-test="timezone-chip"', '00'], escape: false);
});
