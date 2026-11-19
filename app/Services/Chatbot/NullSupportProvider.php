<?php

namespace App\Services\Chatbot;

use App\Contracts\AiSupportProvider;
use App\Data\AiSupportAnswer;

/** Deterministic, offline provider backed by the curated knowledge base. */
class NullSupportProvider implements AiSupportProvider
{
    public function __construct(private SupportKnowledge $knowledge) {}

    public function answer(string $question, string $knowledge): ?AiSupportAnswer
    {
        $article = $this->knowledge->forQuestion($question);

        return new AiSupportAnswer(
            $this->knowledge->curatedAnswer($article),
            array_keys(is_array($article['services'] ?? null) ? $article['services'] : []),
        );
    }
}
