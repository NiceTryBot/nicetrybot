<?php

namespace App\Support;

use App\Models\Team;
use Carbon\CarbonInterface;

/**
 * A client add-on that adds to a client's timeline on Activity: what it did to the IP and when (sent it
 * to the blackhole, took it off again). Tagged under ClientAddons::TAG like any client add-on.
 */
interface ClientEventSource
{
    /**
     * What happened to the IP, for anything in force at some point since then: an event that started
     * earlier is still told, so the timeline says how the client got where it was.
     *
     * @return list<ClientEvent>
     */
    public function events(Team $team, string $ip, CarbonInterface $since): array;
}
