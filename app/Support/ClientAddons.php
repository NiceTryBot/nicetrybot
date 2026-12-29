<?php

namespace App\Support;

use App\Addons\AddonSwitchboard;
use App\Models\Team;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\HtmlString;

/**
 * The client-cell add-ons packages have tagged in. Without any, client cells are exactly the core's.
 */
class ClientAddons
{
    /**
     * The container tag add-ons register under.
     */
    public const string TAG = 'activity.client-addons';

    public function __construct(private Container $container)
    {
        //
    }

    /**
     * Draw every add-on's part of each client cell for a page of clients, keyed like the clients given.
     *
     * @param  array<int, array{ip: string|null, ja4: int|null, at?: CarbonInterface|null}>  $clients
     * @return array<int, HtmlString>
     */
    public function render(Team $team, array $clients): array
    {
        $cells = array_map(fn () => '', $clients);

        foreach ($this->active() as $addon) {
            if (! $addon instanceof ClientAddon || $clients === []) {
                continue;
            }

            foreach ($addon->render($team, $clients) as $key => $html) {
                if (array_key_exists($key, $cells)) {
                    $cells[$key] .= $html?->toHtml() ?? '';
                }
            }
        }

        return array_map(fn (string $html) => new HtmlString($html), $cells);
    }

    /**
     * The clients any add-on says to strike through, out of a page's, by key.
     *
     * @param  array<int, array{ip: string|null, ja4: int|null, at?: CarbonInterface|null}>  $clients
     * @return list<int>
     */
    public function struck(Team $team, array $clients): array
    {
        $struck = [];

        foreach ($clients === [] ? [] : $this->active() as $addon) {
            if ($addon instanceof ClientStriker) {
                $struck = [...$struck, ...$addon->struck($team, $clients)];
            }
        }

        return array_values(array_unique($struck));
    }

    /**
     * What add-ons say happened to an IP (App\Support\ClientEventSource), for its timeline.
     *
     * @return list<ClientEvent>
     */
    public function events(Team $team, string $ip, CarbonInterface $since): array
    {
        $events = [];

        foreach ($this->active() as $addon) {
            if ($addon instanceof ClientEventSource) {
                $events = [...$events, ...$addon->events($team, $ip, $since)];
            }
        }

        return $events;
    }

    /**
     * The tagged add-ons that are switched on.
     *
     * @return list<mixed>
     */
    private function active(): array
    {
        return app(AddonSwitchboard::class)->active($this->container->tagged(self::TAG));
    }
}
