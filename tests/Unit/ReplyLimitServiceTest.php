<?php

namespace Tests\Unit;

use App\Services\ReplyLimitService;
use PHPUnit\Framework\TestCase;

class ReplyLimitServiceTest extends TestCase
{
    public function test_it_limits_words_and_sentences(): void
    {
        $service = new ReplyLimitService;
        $reply = $service->limit('الجملة الأولى واضحة. الجملة الثانية مفيدة. الجملة الثالثة زائدة.', 6, 2);

        $this->assertLessThanOrEqual(6, count(preg_split('/\s+/u', $reply) ?: []));
        $this->assertStringNotContainsString('الثالثة', $reply);
    }

    public function test_suffix_is_included_inside_the_final_word_limit(): void
    {
        $service = new ReplyLimitService;
        $reply = $service->limitWithSuffix(
            'هذا رد طويل يحتوي على كلمات كثيرة يجب قصها قبل إضافة التوقيع النهائي',
            '— شركة سواعد',
            8,
            3,
        );

        $this->assertLessThanOrEqual(8, count(preg_split('/\s+/u', $reply) ?: []));
        $this->assertStringContainsString('شركة سواعد', $reply);
    }
}
