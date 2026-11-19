<?php

namespace App\Services\Chatbot;

use Illuminate\Support\Str;

/** Selects and formats the local, curated knowledge used by the assistant. */
class SupportKnowledge
{
    /** @return array<string, mixed> */
    public function forQuestion(string $question): array
    {
        $normalized = Str::ascii(mb_strtolower($question));
        $best = null;
        $bestScore = 0;

        foreach ($this->articles() as $article) {
            $score = 0;

            foreach ($article['keywords'] ?? [] as $keyword) {
                if (Str::contains($normalized, Str::ascii(mb_strtolower((string) $keyword)))) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $best = $article;
                $bestScore = $score;
            }
        }

        return $best ?? $this->articles()['general'];
    }

    /**
     * @param  array<string, mixed>  $article
     */
    public function context(array $article): string
    {
        $lines = [
            'Título: '.($article['title'] ?? ''),
            'Pasos:',
            (string) ($article['body'] ?? ''),
        ];

        /** @var array<string, string> $services */
        $services = is_array($article['services'] ?? null) ? $article['services'] : [];

        if ($services === []) {
            $lines[] = 'No hay servicios para sugerir en este tema; devuelve services: [].';
        } else {
            $names = collect($services)
                ->map(fn (string $name, string $slug): string => "- {$slug} ({$name})")
                ->values()
                ->implode("\n");
            $lines[] = "Servicios que puedes sugerir (usa solo estos slugs):\n{$names}";
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $article
     */
    public function curatedAnswer(array $article): string
    {
        return 'Según nuestra guía:'."\n".(string) ($article['body'] ?? '');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function articles(): array
    {
        $articles = config('support.ai_support.articles');

        return is_array($articles) ? $articles : [];
    }
}
