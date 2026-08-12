<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeArticle;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KnowledgeController extends Controller
{
    public function index()
    {
        return ['ok' => true, 'articles' => KnowledgeArticle::query()->latest()->get()->map(fn ($a) => $this->row($a))];
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:240'], 'slug' => ['required', 'alpha_dash', 'max:160', 'unique:knowledge_articles,slug'], 'category' => ['required', Rule::in(['faq', 'fatwa', 'general'])], 'content' => ['required', 'string', 'max:50000'], 'source' => ['required', 'string', 'max:1000']]);
        $a = KnowledgeArticle::query()->create($data + ['status' => 'draft', 'version' => 1, 'created_by' => $request->user()->id]);
        $audit->record($request, 'knowledge.created', 'knowledge_article', $a);

        return response()->json(['ok' => true, 'article' => $this->row($a)], 201);
    }

    public function update(Request $request, KnowledgeArticle $knowledge, AuditService $audit)
    {
        $data = $request->validate(['title' => ['sometimes', 'string', 'max:240'], 'slug' => ['sometimes', 'alpha_dash', 'max:160', Rule::unique('knowledge_articles', 'slug')->ignore($knowledge->id)], 'category' => ['sometimes', Rule::in(['faq', 'fatwa', 'general'])], 'content' => ['sometimes', 'string', 'max:50000'], 'source' => ['sometimes', 'string', 'max:1000'], 'status' => ['sometimes', Rule::in(['draft', 'review', 'approved', 'archived'])]]);
        if (($data['status'] ?? null) === 'approved') {
            abort_unless($request->user()->hasPermission('knowledge:approve'), 403, 'اعتماد المحتوى للمدير فقط');
            $category = $data['category'] ?? $knowledge->category;
            $source = $data['source'] ?? $knowledge->source;
            if ($category === 'fatwa' && mb_strlen(trim((string) $source)) < 10) {
                abort(422, 'الفتوى تتطلب مصدرًا رسميًا واضحًا');
            }$data['approved_by'] = $request->user()->id;
            $data['approved_at'] = now();
        } elseif (isset($data['status']) && $data['status'] !== 'approved') {
            $data['approved_by'] = null;
            $data['approved_at'] = null;
        }
        $materialChanged = collect(['title', 'category', 'content', 'source'])->contains(fn ($field) => array_key_exists($field, $data) && $data[$field] !== $knowledge->{$field});
        if ($materialChanged && $knowledge->status === 'approved' && ($data['status'] ?? null) !== 'approved') {
            $data['status'] = 'review';
            $data['approved_by'] = null;
            $data['approved_at'] = null;
        }
        if (isset($data['content']) && $data['content'] !== $knowledge->content) {
            $data['version'] = $knowledge->version + 1;
        }$knowledge->update($data);
        $audit->record($request, 'knowledge.updated', 'knowledge_article', $knowledge, ['status' => $knowledge->status, 'version' => $knowledge->version]);

        return ['ok' => true, 'article' => $this->row($knowledge->fresh())];
    }

    private function row(KnowledgeArticle $a): array
    {
        return ['id' => $a->id, 'title' => $a->title, 'slug' => $a->slug, 'category' => $a->category, 'content' => $a->content, 'status' => $a->status, 'source' => $a->source, 'version' => $a->version, 'approvedBy' => $a->approved_by, 'approvedAt' => $a->approved_at?->toIso8601String(), 'createdAt' => $a->created_at?->toIso8601String()];
    }
}
