<?php

namespace App\Support;

use App\Data\Ja4Fingerprint;
use App\Enums\RuleAction;
use App\Models\Team;
use App\Models\Verdict;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * What happened to one IP, in the order it happened: each tag or ban the team's rules gave it (on the IP
 * alone, or on the IP with a TLS fingerprint) and when it ended, and whatever add-ons did to it
 * (App\Support\ClientEventSource). Told for everything in force at some point since a moment, so a tag
 * from before then still explains what followed.
 */
class ClientHistory
{
    /**
     * The most events told, keeping the latest: a client a rule tags every few minutes for weeks
     * would otherwise fill the page.
     */
    public const int MOST_EVENTS = 200;

    /**
     * @return list<ClientEvent> Oldest first.
     */
    public function of(Team $team, string $ip, CarbonInterface $since): array
    {
        $events = [...$this->verdictEvents($team, $ip, $since), ...app(ClientAddons::class)->events($team, $ip, $since)];

        usort($events, fn (ClientEvent $a, ClientEvent $b) => $a->at <=> $b->at);

        return array_slice($events, -self::MOST_EVENTS);
    }

    /**
     * @return list<ClientEvent>
     */
    private function verdictEvents(Team $team, string $ip, CarbonInterface $since): array
    {
        $verdicts = $team->verdicts()
            ->with(['rule:id,name', 'ja4Fingerprint:id,type,value'])
            ->where('client_ip', $ip)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->whereNull('lifted_at')->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', $since)))
                ->orWhere('lifted_at', '>=', $since))
            ->latest('created_at')
            ->limit(self::MOST_EVENTS)
            ->get();

        return array_values($verdicts->flatMap(fn (Verdict $verdict) => array_filter([
            $this->started($verdict),
            $this->ended($verdict),
        ]))->all());
    }

    private function started(Verdict $verdict): ClientEvent
    {
        $fingerprint = $verdict->ja4Fingerprint?->ja4();

        return new ClientEvent(
            at: $verdict->created_at ?? $verdict->first_matched_at,
            label: match ($verdict->action) {
                RuleAction::Block => __('Banned'),
                RuleAction::Tag => __('Tagged'),
                RuleAction::Fingerprint => __('Fingerprinted'),
            },
            badge: $verdict->tag ?? $verdict->action->label(),
            color: $verdict->action->color(),
            detail: implode(' · ', array_filter([
                $verdict->rule->name ?? __('Deleted rule'),
                $fingerprint instanceof Ja4Fingerprint ? __('with fingerprint :prefix', ['prefix' => $fingerprint->prefix()]) : null,
                trans_choice(':count matching request since :time|:count matching requests since :time', $verdict->matched_requests, [
                    'count' => number_format($verdict->matched_requests),
                    'time' => ViewerTime::format($verdict->first_matched_at, 'H:i:s'),
                ]),
            ])),
            href: $verdict->tag ? route('tags.index', ['tag' => $verdict->tag]) : route('tags.index', ['bans' => 1]),
        );
    }

    private function ended(Verdict $verdict): ?ClientEvent
    {
        $endedAt = $verdict->lifted_at ?? ($verdict->expires_at?->isPast() ? $verdict->expires_at : null);

        if ($endedAt === null) {
            return null;
        }

        return new ClientEvent(
            at: $endedAt,
            label: $verdict->lifted_at ? __('Lifted') : __('Ended'),
            badge: $verdict->tag ?? $verdict->action->label(),
            detail: $verdict->rule->name ?? __('Deleted rule'),
            ending: true,
        );
    }
}
