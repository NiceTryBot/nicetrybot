<?php

namespace App\Support;

use App\Models\Team;
use Carbon\CarbonInterface;

/**
 * A client add-on that says which clients to strike through where clients are listed, because they
 * weren't getting through any more. Tagged under ClientAddons::TAG like any client add-on.
 */
interface ClientStriker
{
    /**
     * Which of a page's clients to strike through: a request's as things stood when it came in (its
     * `at`), a client's in a list of clients (no `at`) as things stand now.
     *
     * @param  array<int, array{ip: string|null, ja4: int|null, at?: CarbonInterface|null}>  $clients
     * @return list<int> Keys of the clients given.
     */
    public function struck(Team $team, array $clients): array;
}
