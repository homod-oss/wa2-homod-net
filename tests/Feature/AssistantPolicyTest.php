<?php

namespace Tests\Feature;

use App\Models\AssistantSetting;
use App\Models\KnowledgeArticle;
use App\Models\User;
use App\Services\AssistantService;
use Tests\TestCase;

class AssistantPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => null]);
        AssistantSetting::query()->create(['display_name' => 'مساعد المعتمر', 'tone' => 'friendly_professional', 'max_words' => 12, 'max_sentences' => 2, 'allowed_topics' => ['الحجز'], 'blocked_topics' => ['الطب'], 'handoff_enabled' => true, 'confidence_threshold' => 75, 'fallback_message' => 'سأحوّلك الآن إلى موظف مختص.', 'status' => 'active']);
    }

    public function test_only_approved_knowledge_is_answered(): void
    {
        KnowledgeArticle::query()->create(['title' => 'موعد الحجز', 'slug' => 'booking-date', 'category' => 'faq', 'content' => 'يمكنك اختيار الموعد المتاح من التقويم الشهري ثم إكمال الدفع.', 'source' => 'دليل التشغيل', 'status' => 'approved', 'approved_at' => now(), 'version' => 1]);
        $answer = app(AssistantService::class)->answer('كيف أختار موعد الحجز؟');
        $this->assertFalse($answer['handoff']);
        $this->assertStringContainsString('التقويم', $answer['reply']);
    }

    public function test_religious_or_blocked_question_is_handed_to_human(): void
    {
        KnowledgeArticle::query()->create(['title' => 'حكم شرعي', 'slug' => 'draft-fatwa', 'category' => 'fatwa', 'content' => 'مسودة لا يجب نشرها', 'source' => 'غير معتمد', 'status' => 'draft', 'version' => 1]);
        $answer = app(AssistantService::class)->answer('هل يجوز تنفيذها؟');
        $this->assertTrue($answer['handoff']);
        $this->assertSame('سأحوّلك الآن إلى موظف مختص.', $answer['reply']);
    }

    public function test_chat_creates_tokenized_conversation_and_applies_fallback(): void
    {
        $this->postJson('/api/chat', ['message' => 'أحتاج مساعدة غير موجودة'])->assertOk()->assertJson(['handoff' => true])->assertJsonStructure(['conversationId', 'conversationToken', 'reply']);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_editing_approved_knowledge_requires_reapproval(): void
    {
        $article = KnowledgeArticle::query()->create(['title' => 'الموعد', 'slug' => 'approved-date', 'category' => 'faq', 'content' => 'النص المعتمد', 'source' => 'دليل رسمي', 'status' => 'approved', 'approved_at' => now(), 'version' => 1]);
        $editor = User::factory()->create(['role' => 'knowledge_editor', 'department' => 'knowledge']);

        $this->actingAs($editor)->patchJson('/api/admin/knowledge/'.$article->id, ['content' => 'نص جديد ينتظر المراجعة'])->assertOk()->assertJsonPath('article.status', 'review');
        $this->assertNull($article->fresh()->approved_at);
    }
}
