<?php

namespace App\Contracts;

use App\Data\AiSupportAnswer;

interface AiSupportProvider
{
    /**
     * Answers one technical question using the curated context. A null result
     * tells the caller to use the deterministic fallback instead.
     */
    public function answer(string $question, string $knowledge): ?AiSupportAnswer;
}
