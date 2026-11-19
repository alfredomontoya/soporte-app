<?php

namespace App\Data;

/** Backend-owned result of one technical-assistant answer. */
readonly class AiSupportAnswer
{
    /**
     * @param  list<string>  $serviceSlugs
     */
    public function __construct(
        public string $body,
        public array $serviceSlugs = [],
    ) {}
}
