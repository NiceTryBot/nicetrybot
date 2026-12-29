<?php

namespace App\Enums;

/**
 * A crawler whose operator publishes the IP ranges it crawls from, so its traffic can be verified by IP
 * rather than trusted by user agent, which anyone can copy.
 */
enum VerifiedCrawler: string
{
    case OpenAiGptBot = 'openai-gptbot';
    case Bingbot = 'bingbot';

    /**
     * Get the crawler's name as people say it.
     */
    public function label(): string
    {
        return match ($this) {
            self::OpenAiGptBot => __('OpenAI GPTBot'),
            self::Bingbot => __('Bingbot'),
        };
    }

    /**
     * Get the address of the operator's published list of ranges.
     */
    public function rangesUrl(): string
    {
        return match ($this) {
            self::OpenAiGptBot => 'https://openai.com/gptbot.json',
            self::Bingbot => 'https://www.bing.com/toolbox/bingbot.json',
        };
    }
}
