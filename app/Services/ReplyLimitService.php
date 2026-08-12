<?php

namespace App\Services;

class ReplyLimitService
{
    public function limit(string $text, int $maxWords, int $maxSentences): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
        if ($clean === '') {
            return '';
        }

        $sentences = preg_split('/(?<=[.!؟])\s+/u', $clean) ?: [$clean];
        $sentenceLimited = implode(' ', array_slice($sentences, 0, max(1, $maxSentences)));
        $words = preg_split('/\s+/u', trim($sentenceLimited)) ?: [];

        return trim(implode(' ', array_slice($words, 0, max(1, $maxWords))));
    }

    public function limitWithSuffix(string $text, string $suffix, int $maxWords, int $maxSentences): string
    {
        $suffix = trim($suffix);
        if ($suffix === '') {
            return $this->limit($text, $maxWords, $maxSentences);
        }

        $suffixWords = preg_split('/\s+/u', $suffix) ?: [];
        $suffixSentences = preg_split('/(?<=[.!؟])\s+/u', $suffix) ?: [$suffix];
        $body = $this->limit(
            $text,
            max(1, $maxWords - count($suffixWords)),
            max(1, $maxSentences - count($suffixSentences))
        );

        return trim($body."\n\n".$suffix);
    }
}
