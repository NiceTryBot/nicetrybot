<?php

use App\Enums\RuleAction;
use App\Models\Domain;
use App\Models\EdgeRequest;
use App\Models\EdgeRule;
use App\Models\User;
use App\Models\Verdict;
use Livewire\Livewire;

const TIMELINE_IP = '172.236.245.28';

test('a search for one IP tells what its requests earned it, and when', function () {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->create();
    $domain = Domain::factory()->for($user->currentTeam)->create();
    EdgeRequest::factory()->for($domain)->create(['client_ip' => TIMELINE_IP, 'occurred_at' => '2026-11-13 09:00:00']);
    $rule = EdgeRule::factory()->for($user->currentTeam)->create(['name' => 'Curl probes']);
    Verdict::factory()->for($rule, 'rule')->create([
        'team_id' => $user->currentTeam->id,
        'action' => RuleAction::Tag,
        'tag' => 'curl-prober',
        'client_ip' => TIMELINE_IP,
        'matched_requests' => 14,
        'first_matched_at' => '2026-11-13 09:01:15',
        'created_at' => '2026-11-13 09:02:23',
        'expires_at' => '2026-11-13 09:30:00',
    ]);

    $this->actingAs($user);
    Livewire::test('pages::activity.index')
        ->set('search', "ip = '".TIMELINE_IP."'")
        ->call('loadCounts')
        ->assertSeeHtmlInOrder(['First request', 'Nov 13, 09:02:23', 'Tagged', 'curl-prober', 'Curl probes', '14 matching requests since 09:01:15', 'Nov 13, 09:30:00', 'Ended']);
});

test('the timeline leaves out another team\'s verdicts and tags that ended before the period', function () {
    $user = User::factory()->create();
    $domain = Domain::factory()->for($user->currentTeam)->create();
    EdgeRequest::factory()->for($domain)->create(['client_ip' => TIMELINE_IP]);
    Verdict::factory()->create(['tag' => 'their-tag', 'client_ip' => TIMELINE_IP]);
    Verdict::factory()->create(['team_id' => $user->currentTeam->id, 'tag' => 'long-gone', 'client_ip' => TIMELINE_IP, 'created_at' => now()->subDays(40), 'expires_at' => now()->subDays(30)]);

    $this->actingAs($user);
    Livewire::test('pages::activity.index')
        ->set('search', "ip = '".TIMELINE_IP."'")
        ->call('loadCounts')
        ->assertSeeHtml('data-test="client-timeline-panel"')
        ->assertDontSeeText('their-tag')
        ->assertDontSeeText('long-gone');
});

test('a search that is not about one IP has no timeline', function (string $search) {
    $user = User::factory()->create();
    $domain = Domain::factory()->for($user->currentTeam)->create();
    EdgeRequest::factory()->for($domain)->create(['client_ip' => TIMELINE_IP, 'status_code' => 404]);

    $this->actingAs($user);
    Livewire::test('pages::activity.index')
        ->set('search', $search)
        ->assertDontSeeHtml('data-test="client-timeline-panel"');
})->with([
    'no IP' => 'status = 404',
    'two IPs' => "ip IN ('".TIMELINE_IP."', '198.51.100.7')",
    'any IP but one' => "ip != '".TIMELINE_IP."'",
    'one IP or another thing' => "ip = '".TIMELINE_IP."' OR status = 404",
]);

test('a request\'s details place it in its IP\'s timeline', function () {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->create();
    $domain = Domain::factory()->for($user->currentTeam)->create();
    $request = EdgeRequest::factory()->for($domain)->create(['client_ip' => TIMELINE_IP, 'occurred_at' => '2026-11-13 09:00:00']);
    Verdict::factory()->create(['team_id' => $user->currentTeam->id, 'action' => RuleAction::Tag, 'tag' => 'spoofed-outdated', 'client_ip' => TIMELINE_IP, 'created_at' => '2026-11-13 09:01:23']);

    $this->actingAs($user);
    Livewire::test('pages::activity.index')
        ->call('inspect', $request->id)
        ->assertSeeHtmlInOrder(['data-test="inspected-timeline"', 'This request', 'Tagged', 'spoofed-outdated']);
});
