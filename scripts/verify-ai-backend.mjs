import fs from "node:fs";
import path from "node:path";

const root = process.cwd();
const read = (file) => fs.readFileSync(path.join(root, file), "utf8");
const checks = [
  ["knowledge store migration", "database/migrations/2026_08_11_000019_make_ai_knowledge_backend_operational.php", ["ai_knowledge_stores", "knowledge_store_id", "processing_attempts"]],
  ["upload queue job", "app/Jobs/IndexAiKnowledgeFile.php", ["ShouldQueue", "AiKnowledgeService", "knowledgeFileId"]],
  ["index status job", "app/Jobs/SyncAiKnowledgeFileStatus.php", ["ShouldQueue", "ShouldBeUniqueUntilProcessing", "knowledge->sync"]],
  ["OpenAI ingestion", "app/Services/AiKnowledgeService.php", ["/files", "/vector_stores/", "file_search", "status' => 'ready'", "function probe"]],
  ["controller wiring", "app/Http/Controllers/Admin/AiOperationsController.php", ["knowledge->store", "knowledge->dispatch", "retryKnowledge", "probeKnowledge"]],
  ["HTTP routes", "routes/web.php", ["assistant-knowledge/test", "assistant-knowledge/probe", "knowledgeFile}/retry"]],
  ["inbound functional routing", "app/Services/WhatsAppService.php", ["ProcessAiOperationsMessage::dispatch"]],
  ["operations intent router", "app/Services/AiOperationsRouter.php", ["hasActiveThread", "معدة", "equipment", "AiConversationThread"]],
  ["multi-action execution", "app/Services/AiOperationsService.php", ["executeAllowedActions", "_executed_actions", "'actions' =>"]],
  ["functional assistant repair", "app/Support/FunctionalAssistantSchema.php", ["ai_function_assistants", "executive_management", "ai_assistant_id", "AI صيانة المعدات"]],
  ["functional router isolation", "app/Services/AiFunctionRouter.php", ["category', '!=', 'internal", "القروب مربوط بالمساعد مباشرة", "where('company_id', $companyId)"]],
  ["assistant-specific retrieval", "app/Services/AssistantService.php", ["ai_assistant_id", "vector_store_ids", "sharia_knowledge_not_ready", "functional_assistant"]],
  ["functional settings UI", "resources/js/Pages/Admin/committee-panels.tsx", ["FunctionalAssistantManager", "المساعد الوظيفي لقاعدة المعرفة", "assistantId"]],
  ["functional group UI", "resources/js/Pages/Admin/ai-operations-panel.tsx", ["المساعد الوظيفي", "assistantId", "V1.6.7"]],
  ["WhatsApp assistant knowledge", "app/Jobs/ReplyToWhatsAppWithAssistant.php", ["assistantId", "AiFunctionRouter", "SendWhatsAppMessage::dispatch"]],
  ["Wasender JID and rate limit", "app/Jobs/SendWhatsAppMessage.php", ["wasenderJid", "RateLimited('wasender-send')", "@s.whatsapp.net"]],
  ["cross-company acceptance tests", "tests/Feature/FunctionalAssistantIsolationTest.php", ["test_group_cannot_be_bound", "test_knowledge_upload_rejects", "assertJsonValidationErrors"]],
  ["executive assistant access", "app/Http/Controllers/Admin/AiExecutiveAssistantController.php", ["is_super_admin", "executive_management", "pendingApprovals", "لا تنفذ أي إجراء"]],
  ["final reply limits", "app/Services/ReplyLimitService.php", ["limitWithSuffix", "maxWords", "maxSentences"]],
  ["operations reply policy", "app/Services/AiOperationsService.php", ["confidenceThreshold", "replyAllowed", "replyLimit->limit"]],
  ["web chat company isolation", "app/Http/Controllers/Api/ChatController.php", ["companyCode", "company_id", "AiFunctionRouter"]],
];

const failures = [];
for (const [name, file, needles] of checks) {
  if (!fs.existsSync(path.join(root, file))) {
    failures.push(`${name}: missing ${file}`);
    continue;
  }
  const source = read(file);
  for (const needle of needles) if (!source.includes(needle)) failures.push(`${name}: missing ${needle}`);
}

if (failures.length) {
  console.error(failures.join("\n"));
  process.exit(1);
}
console.log(`AI backend contract passed (${checks.length}/${checks.length}).`);
