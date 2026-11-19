<?php

namespace App\Services\Chatbot;

use App\Data\AiSupportAnswer;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** Keeps the assistant inside the technical-support domain and catalogue. */
class SupportGuard
{
    /** Removes control characters, collapses whitespace and caps the length. */
    public function normalize(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return trim(mb_substr(trim($clean), 0, $this->maxQuestionChars()));
    }

    public function isSupported(string $question): bool
    {
        $normalized = Str::ascii(mb_strtolower($question));

        foreach ($this->keywords('blocked_keywords') as $keyword) {
            if (Str::contains($normalized, $keyword)) {
                return false;
            }
        }

        foreach ($this->keywords('allowed_keywords') as $keyword) {
            if (Str::contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /** Rejects answers with invented prices or delivery promises. */
    public function validate(?AiSupportAnswer $answer): ?AiSupportAnswer
    {
        if ($answer === null) {
            return null;
        }

        $body = trim($answer->body);
        $forbidden = '/(?:\b\d+(?:[.,]\d+)?\s*(?:bs\.?|bob|usd|\$|€))|\b(?:cuesta|precio|cotización|descuento|gratis|mañana)\b/iu';

        if ($body === '' || preg_match($forbidden, $body) === 1) {
            return null;
        }

        return new AiSupportAnswer(
            mb_substr($body, 0, (int) config('support.ai_support.max_answer_chars', 1200)),
            $answer->serviceSlugs,
        );
    }

    /**
     * @param  list<string>  $slugs
     * @return Collection<int, Service>
     */
    public function activeServices(array $slugs): Collection
    {
        $slugs = array_values(array_unique(array_filter($slugs, 'is_string')));

        if ($slugs === []) {
            return new Collection;
        }

        return Service::query()
            ->whereIn('slug', $slugs)
            ->where('is_active', true)
            ->get();
    }

    private function maxQuestionChars(): int
    {
        return max(1, (int) config('support.ai_support.max_question_chars', 500));
    }

    /**
     * @return list<string>
     */
    private function keywords(string $key): array
    {
        $keywords = config('support.ai_support.'.$key);

        if (! is_array($keywords)) {
            return [];
        }

        $normalized = [];

        foreach ($keywords as $keyword) {
            $normalized[] = Str::ascii(mb_strtolower((string) $keyword));
        }

        return $normalized;
    }
}
