<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * One thing that happened to a client, for its timeline on Activity: a rule tagged it, a tag ended, an
 * add-on sent it somewhere. Told in the order they happened, so the requests around them make sense.
 */
final readonly class ClientEvent
{
    /**
     * @param  string  $label  What happened, e.g. "Tagged".
     * @param  string|null  $badge  What it happened with, e.g. the tag, shown as a badge.
     * @param  string|null  $detail  Why or how, e.g. the rule's name.
     * @param  bool  $ending  Whether it's something ending (a tag expiring), drawn quieter.
     */
    public function __construct(
        public CarbonInterface $at,
        public string $label,
        public ?string $badge = null,
        public string $color = 'zinc',
        public ?string $detail = null,
        public ?string $href = null,
        public bool $ending = false,
    ) {
        //
    }
}
