"use client";

import { FormEvent, useCallback, useEffect, useState } from "react";

type Row = Record<string, unknown>;
type NotifyProps = { notify: (message: string) => void };

function value(input: unknown, fallback = "—") {
  return typeof input === "string" && input
    ? input
    : typeof input === "number"
      ? String(input)
      : fallback;
}

function rows(data: Row | null, ...keys: string[]) {
  for (const key of keys)
    if (Array.isArray(data?.[key])) return data[key] as Row[];
  return [];
}

async function request(path: string, init?: RequestInit): Promise<Row> {
  const isForm = init?.body instanceof FormData;
  const response = await fetch(path, {
    ...init,
    cache: "no-store",
    headers: {
      ...(init?.body && !isForm ? { "Content-Type": "application/json" } : {}),
      ...(init?.headers || {}),
    },
  });
  const body = (await response
    .json()
    .catch(() => ({ ok: false, error: "استجابة غير صالحة من الخادم" }))) as Row;
  if (!response.ok || body.ok === false)
    throw new Error(
      value(
        body.error || body.message,
        `تعذر إكمال الطلب (${response.status})`,
      ),
    );
  return body;
}

function uploadWithProgress(path: string, formData: FormData, onProgress: (percent: number) => void): Promise<Row> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", path, true);
    xhr.withCredentials = true;
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) {
        onProgress(Math.round((event.loaded / event.total) * 100));
      }
    };
    xhr.onload = () => {
      let body: Row;
      try {
        body = JSON.parse(xhr.responseText) as Row;
      } catch {
        reject(new Error("استجابة غير صالحة من الخادم"));
        return;
      }
      if (xhr.status >= 200 && xhr.status < 300 && body.ok !== false) {
        resolve(body);
      } else {
        reject(new Error(value(body.error || body.message, `تعذر إكمال الطلب (${xhr.status})`)));
      }
    };
    xhr.onerror = () => reject(new Error("تعذر الاتصال بالخادم"));
    xhr.send(formData);
  });
}
function Busy() {
  return (
    <div className="committee-state" role="status">
      <span className="adm-spinner" />
      جارٍ تحميل الإعدادات…
    </div>
  );
}
function ErrorNote({ message }: { message: string }) {
  return (
    <p className="committee-error" role="alert">
      {message}
    </p>
  );
}
function statusLabel(status: unknown) {
  return (
    (
      {
        draft: "مسودة",
        review: "قيد المراجعة",
        approved: "معتمد",
        active: "متصل",
        inactive: "متوقف",
        disabled: "متوقف",
        error: "يتطلب إجراء",
        queued: "في طابور الفهرسة",
        pending: "بانتظار الفهرسة",
        uploading: "جارٍ رفع الملف",
        processing: "جارٍ الفهرسة",
        ready: "جاهز للمساعد",
        deleting: "جارٍ الحذف",
      } as Record<string, string>
    )[value(status, "")] || value(status, "غير محدد")
  );
}

function fileSize(input: unknown) {
  const bytes = Number(input || 0);
  if (!bytes) return "—";
  return bytes < 1024 * 1024
    ? `${Math.ceil(bytes / 1024).toLocaleString("ar-SA")} ك.ب`
    : `${(bytes / 1024 / 1024).toFixed(1)} م.ب`;
}

function AssistantKnowledgeCenter({ companyId, notify }: NotifyProps & { companyId: string }) {
  const [files, setFiles] = useState<Row[]>([]);
  const [assistants, setAssistants] = useState<Row[]>([]);
  const [assistantId, setAssistantId] = useState("");
  const [health, setHealth] = useState<Row>({});
  const [selected, setSelected] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [question, setQuestion] = useState("");
  const [answer, setAnswer] = useState("");
  const [sources, setSources] = useState<Row[]>([]);
  const [dragging, setDragging] = useState(false);
  const [uploadProgress, setUploadProgress] = useState(0);
  const load = useCallback(async () => {
    if (!companyId) return;
    try {
      const params = new URLSearchParams({ companyId });
      if (assistantId) params.set("assistantId", assistantId);
      const data = await request(`/api/admin/assistant-knowledge?${params.toString()}`);
      setFiles(rows(data, "files"));
      const nextAssistants = rows(data, "assistants");
      setAssistants(nextAssistants);
      if (!assistantId && nextAssistants.length) setAssistantId(value(nextAssistants[0].id, ""));
      setHealth((data.health || {}) as Row);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر تحميل ملفات المعرفة");
    }
  }, [companyId, assistantId]);
  useEffect(() => {
    void load();
    const timer = window.setInterval(() => void load(), 8000);
    return () => window.clearInterval(timer);
  }, [load]);

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!assistantId) { setError("اختر المساعد الوظيفي أولًا"); return; }
    if (!selected.length) { setError("اختر ملفًا واحدًا على الأقل"); return; }
    setBusy(true); setError(""); setAnswer(""); setSources([]); setUploadProgress(0);
    const formEl = event.currentTarget;
    const source = new FormData(formEl);
    const payload = new FormData();
    payload.set("companyId", companyId);
    payload.set("assistantId", assistantId);
    payload.set("documentType", value(source.get("documentType"), "other"));
    payload.set("title", value(source.get("title"), ""));
    selected.forEach((file) => payload.append("files[]", file));
    try {
      const data = await uploadWithProgress("/api/admin/assistant-knowledge", payload, setUploadProgress);
      const uploaded = rows(data, "files");
      const failed = uploaded.filter((item) => item.status === "error").length;
      notify(failed ? `تم حفظ الملفات، وتعذر فهرسة ${failed} ملف` : "تم حفظ الملفات وإرسالها إلى Backend للفهرسة");
      setSelected([]); formEl.reset(); await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر رفع الملفات");
    } finally { setBusy(false); setUploadProgress(0); }
  }

  async function testKnowledge(event: FormEvent) {
    event.preventDefault();
    setBusy(true); setError(""); setAnswer("");
    try {
      const data = await request("/api/admin/assistant-knowledge/test", { method: "POST", body: JSON.stringify({ companyId, assistantId, question }) });
      setAnswer(value(data.answer, "لم تصل إجابة"));
      setSources(rows(data, "sources"));
    } catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر اختبار المعرفة"); }
    finally { setBusy(false); }
  }

  async function remove(item: Row) {
    if (!window.confirm(`حذف المرجع «${value(item.title)}» من معرفة المساعد؟`)) return;
    setBusy(true); setError("");
    try {
      await request(`/api/admin/assistant-knowledge/${encodeURIComponent(value(item.id))}`, { method: "DELETE" });
      notify("تم حذف المرجع من معرفة المساعد"); await load();
    } catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر حذف المرجع"); }
    finally { setBusy(false); }
  }

  async function retry(item: Row) {
    setBusy(true); setError("");
    try {
      await request(`/api/admin/assistant-knowledge/${encodeURIComponent(value(item.id))}/retry`, { method: "POST", body: JSON.stringify({ companyId }) });
      notify("أعيد إرسال الملف إلى Backend للفهرسة"); await load();
    } catch (cause) { setError(cause instanceof Error ? cause.message : "تعذرت إعادة المحاولة"); }
    finally { setBusy(false); }
  }

  async function probe() {
    setBusy(true); setError("");
    try {
      const data = await request("/api/admin/assistant-knowledge/probe", { method: "POST", body: JSON.stringify({ companyId, assistantId }) });
      notify(value(data.message, "Backend يعمل بصورة صحيحة")); await load();
    } catch (cause) { setError(cause instanceof Error ? cause.message : "فشل فحص Backend"); }
    finally { setBusy(false); }
  }

  const ready = Number(health.readyFiles || 0);
  const processing = Number(health.processingFiles || 0);
  return (
    <article className="adm-card assistant-knowledge">
      <div className="committee-toolbar">
        <div><h2>تغذية معرفة المساعد الوظيفي</h2><p>كل ملف يُفهرس داخل قاعدة مستقلة للمساعد المحدد ولا يظهر لبقية المساعدين.</p></div>
        <div><button type="button" className="adm-secondary" disabled={busy} onClick={() => void probe()}>فحص Backend الفعلي</button> <span className={`safe-chip ${health.knowledgeReady ? "" : "is-pending"}`}>{health.knowledgeReady ? `جاهز — ${ready} ملف` : processing ? `جارٍ تجهيز ${processing} ملف` : "لا توجد معرفة مرفوعة"}</span></div>
      </div>
      {error && <ErrorNote message={error} />}
      <label className="knowledge-assistant-picker"><b>المساعد الوظيفي</b><select aria-label="المساعد الوظيفي لقاعدة المعرفة" value={assistantId} onChange={(event) => setAssistantId(event.target.value)}><option value="">اختر المساعد</option>{assistants.map((item) => <option key={value(item.id)} value={value(item.id)}>{value(item.name)}</option>)}</select></label>
      <div className="knowledge-health">
        <span className={health.backendOperational ? "is-ok" : "is-error"}><i /> Backend {health.backendOperational ? "فاعل" : "غير فاعل"}</span>
        <span className={health.openaiConnected ? "is-ok" : "is-error"}><i /> OpenAI {health.openaiConnected ? "متصل" : "غير متصل"}</span>
        <span><b>{Number(health.totalFiles || 0).toLocaleString("ar-SA")}</b> إجمالي الملفات</span>
        <span><b>{ready.toLocaleString("ar-SA")}</b> جاهز للاستخدام</span>
        <span><b>{Number(health.failedFiles || 0).toLocaleString("ar-SA")}</b> يحتاج مراجعة</span>
      </div>
      <form className="knowledge-uploader" onSubmit={upload}>
        <div className={`knowledge-drop ${dragging ? "is-dragging" : ""}`}
          onDragOver={(event) => { event.preventDefault(); setDragging(true); }}
          onDragLeave={() => setDragging(false)}
          onDrop={(event) => { event.preventDefault(); setDragging(false); setSelected(Array.from(event.dataTransfer.files)); }}>
          <strong>اسحب الملفات هنا أو اضغط للاختيار</strong>
          <small>PDF وWord والنصوص وملفات الكود المدعومة — 50 م.ب لكل ملف</small>
          <input aria-label="اختيار ملفات معرفة المساعد" type="file" multiple accept=".pdf,.doc,.docx,.txt,.md,.html,.htm,.json,.pptx,.c,.cpp,.cs,.css,.go,.java,.js,.php,.py,.rb,.sh,.tex,.ts" onChange={(event) => setSelected(Array.from(event.target.files || []))} />
          {selected.length > 0 && <ul>{selected.map((file) => <li key={`${file.name}-${file.size}`}>{file.name} <small>{fileSize(file.size)}</small></li>)}</ul>}
        </div>
        <div className="knowledge-upload-fields">
          <label>تصنيف الملفات<select name="documentType" defaultValue="project_document"><option value="project_document">ملفات المشاريع</option><option value="operator_manual">دليل التشغيل</option><option value="service_manual">دليل الصيانة</option><option value="parts_manual">دليل قطع الغيار</option><option value="error_codes">أكواد الأعطال</option><option value="sop">إجراءات العمل SOP</option><option value="company_procedure">سياسات وإجراءات الشركة</option><option value="other">أخرى</option></select></label>
          <label>عنوان اختياري<input name="title" placeholder="يُستخدم اسم الملف تلقائيًا عند تركه فارغًا" /></label>
          {busy && (
            <div style={{ width: "100%", background: "#e5e7eb", borderRadius: 6, overflow: "hidden", margin: "8px 0", height: 20, position: "relative" }}>
              <div style={{ width: `${uploadProgress}%`, background: "#2563eb", height: "100%", transition: "width 0.2s ease" }} />
              <span style={{ position: "absolute", inset: 0, display: "flex", alignItems: "center", justifyContent: "center", fontSize: 12, fontWeight: 600, color: uploadProgress > 50 ? "#fff" : "#111" }}>
                {uploadProgress}%
              </span>
            </div>
          )}
          <button className="adm-primary" disabled={busy || !assistantId || !selected.length}>{busy ? "جارٍ حفظ الملفات…" : `رفع وربط ${selected.length || ""} ملف`}</button>
        </div>
      </form>
      <div className="knowledge-files">
        <h3>الملفات المرفوعة</h3>
        {files.length ? files.map((item) => <div key={value(item.id)}>
          <span className="file-mark">DOC</span><span><b>{value(item.title)}</b><small>{value(item.original_filename)} · {fileSize(item.file_size)}</small>{item.error_message ? <em>{value(item.error_message)}</em> : null}</span>
          <i className={`knowledge-status is-${value(item.status, "pending")}`}>{statusLabel(item.status)}</i>
          {item.status === "error" && <button type="button" className="adm-secondary" disabled={busy} onClick={() => void retry(item)}>إعادة المحاولة</button>}
          <button type="button" className="adm-danger" disabled={busy} onClick={() => void remove(item)}>حذف</button>
        </div>) : <div className="committee-empty">لم تُرفع ملفات بعد. ابدأ بكتالوج معدة أو ملف مشروع.</div>}
      </div>
      <form className="knowledge-test" onSubmit={testKnowledge}>
        <label><b>اختبار معرفة المساعد</b><span>اكتب سؤالًا، وستكون الإجابة من الملفات المرفوعة فقط.</span><input value={question} onChange={(event) => setQuestion(event.target.value)} placeholder="مثال: ما خطوات معالجة ارتفاع حرارة الكمبروسر؟" required /></label>
        <button className="adm-secondary" disabled={busy || !health.vectorStoreId}>اختبار الآن</button>
        {answer && <div className="knowledge-answer"><b>إجابة الاختبار</b><p>{answer}</p>{sources.length > 0 && <small>المراجع: {sources.map((source) => value(source.filename, "مرجع مرفوع")).join("، ")}</small>}</div>}
      </form>
    </article>
  );
}

export function KnowledgeManager({ notify }: NotifyProps) {
  const [items, setItems] = useState<Row[]>([]);
  const [selected, setSelected] = useState<Row | null>(null);
  const [editing, setEditing] = useState<Row | null>(null);
  const [creating, setCreating] = useState(false);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await request("/api/admin/knowledge");
      const next = rows(data, "articles", "items", "fatwas");
      setItems(next);
      setSelected((current) =>
        current
          ? next.find((item) => item.id === current.id) || next[0] || null
          : next[0] || null,
      );
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر تحميل المعرفة");
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void Promise.resolve().then(load);
  }, [load]);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    const title = value(form.get("title"), "").trim();
    const body = {
      title,
      slug: value(form.get("slug"), "").trim() || `article-${Date.now()}`,
      category: form.get("category"),
      content: form.get("content"),
      source: form.get("source"),
    };
    try {
      if (editing?.id)
        await request(
          `/api/admin/knowledge/${encodeURIComponent(value(editing.id))}`,
          { method: "PATCH", body: JSON.stringify(body) },
        );
      else
        await request("/api/admin/knowledge", {
          method: "POST",
          body: JSON.stringify(body),
        });
      setCreating(false);
      setEditing(null);
      notify(editing ? "تم حفظ إصدار جديد للمادة" : "تم إنشاء المادة كمسودة");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر حفظ المادة");
    } finally {
      setBusy(false);
    }
  }

  async function changeStatus(item: Row, status: "review" | "approved") {
    setBusy(true);
    setError("");
    try {
      await request(
        `/api/admin/knowledge/${encodeURIComponent(value(item.id))}`,
        { method: "PATCH", body: JSON.stringify({ status }) },
      );
      notify(
        status === "approved"
          ? "تم اعتماد المادة ونشرها للمساعد"
          : "تم إرسال المادة للمراجعة",
      );
      await load();
    } catch (cause) {
      setError(
        cause instanceof Error ? cause.message : "تعذر تحديث حالة الاعتماد",
      );
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <Busy />;
  return (
    <div className="committee-stack">
      <div className="committee-toolbar">
        <div>
          <h2>دورة اعتماد المحتوى</h2>
          <p>
            المسودة لا يستخدمها المساعد حتى يعتمدها المدير. الفتوى تتطلب مصدرًا
            واضحًا.
          </p>
        </div>
        <button
          className="adm-primary"
          onClick={() => {
            setEditing(null);
            setCreating(true);
          }}
        >
          + إضافة سؤال أو فتوى
        </button>
      </div>
      {error && <ErrorNote message={error} />}
      {(creating || editing) && (
        <article className="adm-card committee-editor">
          <h2>{editing ? "تعديل المادة" : "مادة معرفة جديدة"}</h2>
          <form className="committee-form" onSubmit={save}>
            <label>
              النوع
              <select
                name="category"
                defaultValue={value(editing?.category, "faq")}
              >
                <option value="faq">سؤال شائع FAQ</option>
                <option value="fatwa">فتوى</option>
              </select>
            </label>
            <label>
              العنوان أو السؤال
              <input
                name="title"
                required
                maxLength={240}
                defaultValue={value(editing?.title, "")}
              />
            </label>
            <label>
              المعرّف المختصر (اختياري)
              <input
                name="slug"
                dir="ltr"
                maxLength={160}
                defaultValue={value(editing?.slug, "")}
                placeholder="umrah-booking"
              />
            </label>
            <label className="wide">
              الإجابة المعتمدة
              <textarea
                name="content"
                required
                maxLength={50000}
                rows={7}
                defaultValue={value(editing?.content, "")}
              />
            </label>
            <label className="wide">
              المصدر والرابط المرجعي
              <textarea
                name="source"
                required
                maxLength={1000}
                rows={2}
                defaultValue={value(editing?.source, "")}
                placeholder="اسم الجهة أو المرجع والرابط إن وجد"
              />
            </label>
            <div className="committee-form-actions">
              <button
                type="button"
                className="adm-secondary"
                onClick={() => {
                  setCreating(false);
                  setEditing(null);
                }}
              >
                إلغاء
              </button>
              <button className="adm-primary" disabled={busy}>
                {busy ? "جارٍ الحفظ…" : "حفظ كمسودة"}
              </button>
            </div>
          </form>
        </article>
      )}
      <div className="knowledge-layout">
        <article className="adm-card knowledge-list">
          <h2>المواد ({items.length})</h2>
          {items.length ? (
            items.map((item) => (
              <button
                key={value(item.id)}
                className={selected?.id === item.id ? "is-active" : ""}
                onClick={() => setSelected(item)}
              >
                <span>
                  <b>{value(item.title)}</b>
                  <small>
                    {value(item.category) === "fatwa" ? "فتوى" : "سؤال شائع"} ·
                    إصدار {value(item.version, "1")}
                  </small>
                </span>
                <i
                  className={`knowledge-status is-${value(item.status, "draft")}`}
                >
                  {statusLabel(item.status)}
                </i>
              </button>
            ))
          ) : (
            <div className="committee-empty">
              لا توجد مواد. أضف أول سؤال شائع كمسودة.
            </div>
          )}
        </article>
        <article className="adm-card knowledge-preview">
          {selected ? (
            <>
              <div className="committee-toolbar">
                <div>
                  <small>معاينة إجابة العميل</small>
                  <h2>{value(selected.title)}</h2>
                </div>
                <span
                  className={`knowledge-status is-${value(selected.status, "draft")}`}
                >
                  {statusLabel(selected.status)}
                </span>
              </div>
              <div className="preview-answer">
                {value(selected.content, "لا يوجد محتوى")}
              </div>
              <dl>
                <div>
                  <dt>النوع</dt>
                  <dd>
                    {value(selected.category) === "fatwa"
                      ? "فتوى"
                      : "سؤال شائع"}
                  </dd>
                </div>
                <div>
                  <dt>المصدر</dt>
                  <dd>{value(selected.source, "لم يضف مصدر")}</dd>
                </div>
                <div>
                  <dt>الاعتماد</dt>
                  <dd>
                    {selected.approvedAt
                      ? `اعتمد في ${new Date(selected.approvedAt as string).toLocaleDateString("ar-SA")}`
                      : "غير معتمد"}
                  </dd>
                </div>
              </dl>
              <div className="committee-form-actions">
                <button
                  className="adm-secondary"
                  onClick={() => {
                    setEditing(selected);
                    setCreating(false);
                  }}
                >
                  تعديل
                </button>
                {value(selected.status) === "draft" && (
                  <button
                    className="adm-secondary"
                    disabled={busy}
                    onClick={() => void changeStatus(selected, "review")}
                  >
                    إرسال للمراجعة
                  </button>
                )}
                {value(selected.status) === "review" && (
                  <button
                    className="adm-primary"
                    disabled={busy}
                    onClick={() => void changeStatus(selected, "approved")}
                  >
                    اعتماد المدير
                  </button>
                )}
              </div>
              <p className="committee-hint">
                اعتماد المواد متاح للمدير فقط ويُسجّل في سجل التدقيق.
              </p>
            </>
          ) : (
            <div className="committee-empty">اختر مادة لمعاينتها.</div>
          )}
        </article>
      </div>
    </div>
  );
}

type AssistantForm = {
  tone: string;
  maxWords: number;
  maxSentences: number;
  confidenceThreshold: number;
  allowedTopics: string;
  blockedTopics: string;
  fallbackMessage: string;
  handoffEnabled: boolean;
  whatsappEnabled: boolean;
  groupsEnabled: boolean;
};
const assistantDefaults: AssistantForm = {
  tone: "friendly_professional",
  maxWords: 90,
  maxSentences: 5,
  confidenceThreshold: 75,
  allowedTopics: "الحجز\nالدفع\nحالة الطلب\nالأسئلة الشائعة المعتمدة",
  blockedTopics: "الفتاوى غير المعتمدة\nالاستشارات الطبية\nالوعود المالية",
  fallbackMessage:
    "أحب أتأكد أن المعلومة دقيقة. سأحوّلك الآن إلى أحد الزملاء لخدمتك.",
  handoffEnabled: true,
  whatsappEnabled: false,
  groupsEnabled: false,
};

function FunctionalAssistantManager({ companyId, notify }: NotifyProps & { companyId: string }) {
  const [items, setItems] = useState<Row[]>([]);
  const [selectedId, setSelectedId] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [panelVisible, setPanelVisible] = useState(false);
  const selected = items.find((item) => value(item.id) === selectedId) || items[0];
  const load = useCallback(async () => {
    if (!companyId) return;
    try {
      const data = await request(`/api/admin/ai-assistants?companyId=${encodeURIComponent(companyId)}`);
      const next = rows(data, "assistants"); setItems(next);
      setSelectedId((current) => next.some((item) => value(item.id) === current) ? current : value(next[0]?.id, ""));
    } catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر تحميل المساعدين الوظيفيين"); }
  }, [companyId]);
  useEffect(() => { void load(); }, [load]);
  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!selected) return; setBusy(true); setError("");
    const form = new FormData(event.currentTarget);
    try {
      await request(`/api/admin/ai-assistants/${encodeURIComponent(value(selected.id))}`, { method: "PATCH", body: JSON.stringify({
        name: value(form.get("name")), description: value(form.get("description"), ""), instructions: value(form.get("instructions"), ""),
        tone: value(form.get("tone"), "friendly_professional"), confidenceThreshold: Number(form.get("confidenceThreshold") || 0.65),
        autoReplyEnabled: form.get("autoReplyEnabled") === "on", allowMediaAnalysis: form.get("allowMediaAnalysis") === "on",
        allowCreateTasks: form.get("allowCreateTasks") === "on", allowCreateTickets: form.get("allowCreateTickets") === "on",
        allowProgressUpdates: form.get("allowProgressUpdates") === "on", humanApprovalRequired: true,
        status: value(form.get("status"), "active"),
      }) });
      notify("تم حفظ إعدادات المساعد الوظيفي"); await load();
    } catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر حفظ المساعد"); }
    finally { setBusy(false); }
  }
  if (!panelVisible) {
    return <article className="adm-card">
      <div className="committee-toolbar">
        <div><h2>المساعدون داخل الشركة حسب الوظيفة</h2><p>هذا القسم مخفي حاليًا.</p></div>
        <button className="adm-secondary" onClick={() => setPanelVisible(true)}>إظهار القسم</button>
      </div>
    </article>;
  }
  return <article className="adm-card">
    <div className="committee-toolbar"><div><h2>المساعدون داخل الشركة حسب الوظيفة</h2><p>لكل مساعد تعليماته وصلاحياته وقاعدة معرفته وسجل توجيهه المستقل.</p></div><span className="safe-chip">{items.length.toLocaleString("ar-SA")} مساعدين</span><button className="adm-secondary" onClick={() => setPanelVisible(false)}>إخفاء القسم</button></div>
    {error && <ErrorNote message={error} />}
    {selected ? <><label className="knowledge-assistant-picker"><b>اختر المساعد</b><select aria-label="اختيار المساعد الوظيفي" value={value(selected.id)} onChange={(event) => setSelectedId(event.target.value)}>{items.map((item) => <option key={value(item.id)} value={value(item.id)}>{value(item.name)}</option>)}</select></label>
      <form className="committee-form" key={value(selected.id)} onSubmit={save}>
        <label>اسم المساعد<input name="name" defaultValue={value(selected.name)} required /></label>
        <label>الحالة<select name="status" defaultValue={value(selected.status, "active")}><option value="active">نشط</option><option value="disabled">متوقف</option><option value="draft">مسودة</option></select></label>
        <label className="wide">وصف الوظيفة<textarea name="description" rows={2} defaultValue={value(selected.description, "")} /></label>
        <label className="wide">التعليمات المستقلة<textarea name="instructions" rows={5} defaultValue={value(selected.instructions, "")} /></label>
        <label>النبرة<select name="tone" defaultValue={value(selected.tone, "friendly_professional")}><option value="friendly_professional">ودود ومهني</option><option value="warm_concise">دافئ ومختصر</option><option value="formal">رسمي</option></select></label>
        <label>حد الثقة<input name="confidenceThreshold" type="number" min="0" max="1" step="0.05" defaultValue={Number(selected.confidence_threshold ?? 0.65)} /></label>
        <label className="committee-check"><input name="autoReplyEnabled" type="checkbox" defaultChecked={selected.auto_reply_enabled === true} /><span><b>الرد الآلي</b></span></label>
        <label className="committee-check"><input name="allowMediaAnalysis" type="checkbox" defaultChecked={selected.allow_media_analysis === true} /><span><b>تحليل الوسائط</b></span></label>
        <label className="committee-check"><input name="allowCreateTasks" type="checkbox" defaultChecked={selected.allow_create_tasks === true} /><span><b>إنشاء المهام</b></span></label>
        <label className="committee-check"><input name="allowCreateTickets" type="checkbox" defaultChecked={selected.allow_create_tickets === true} /><span><b>فتح البلاغات</b></span></label>
        <label className="committee-check"><input name="allowProgressUpdates" type="checkbox" defaultChecked={selected.allow_progress_updates === true} /><span><b>تسجيل الإنجاز</b></span></label>
        <button className="adm-primary" disabled={busy}>{busy ? "جارٍ الحفظ…" : "حفظ المساعد"}</button>
      </form></> : <div className="committee-empty">لا توجد مساعدين لهذه الشركة. شغّل ترقية قاعدة البيانات أولًا.</div>}
  </article>;
}

function ExecutiveAssistantPanel() {
  const [data, setData] = useState<Row | null>(null);
  const [question, setQuestion] = useState("");
  const [answer, setAnswer] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  useEffect(() => { void request("/api/admin/executive-assistant").then(setData).catch((cause) => setError(cause instanceof Error ? cause.message : "تعذر تحميل مؤشرات الإدارة العليا")); }, []);
  async function ask(event: FormEvent) {
    event.preventDefault(); setBusy(true); setError("");
    try { const result = await request("/api/admin/executive-assistant/ask", { method: "POST", body: JSON.stringify({ question }) }); setAnswer(value(result.answer, "لم تصل إجابة")); }
    catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر سؤال مساعد الإدارة العليا"); }
    finally { setBusy(false); }
  }
  const companies = rows(data, "companies");
  return <article className="adm-card">
    <div className="committee-toolbar"><div><h2>مساعد الإدارة العليا</h2><p>خاص بالمدير العام ويجمع مؤشرات الشركات دون تنفيذ اعتماد أو دفع أو مراسلة.</p></div><span className="safe-chip">خاص</span></div>
    {error && <ErrorNote message={error} />}
    <div className="knowledge-health">{companies.map((company) => <span key={value(company.companyId)}><b>{value(company.company)}</b> مشاريع {Number(company.activeProjects||0).toLocaleString("ar-SA")} · أعطال {Number(company.openMaintenance||0).toLocaleString("ar-SA")} · موافقات {Number(company.pendingApprovals||0).toLocaleString("ar-SA")}</span>)}</div>
    <form className="knowledge-test" onSubmit={ask}><label><b>اسأل عن المؤشرات</b><input value={question} onChange={(event) => setQuestion(event.target.value)} placeholder="مثال: ما أهم الحالات التي تحتاج تدخلي اليوم؟" required /></label><button className="adm-secondary" disabled={busy}>{busy ? "جارٍ التحليل…" : "تحليل المؤشرات"}</button>{answer && <div className="knowledge-answer"><p>{answer}</p></div>}</form>
  </article>;
}

export function AssistantSettings({ notify }: NotifyProps) {
  const [form, setForm] = useState<AssistantForm>(assistantDefaults);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [companies, setCompanies] = useState<Row[]>([]);
  const [companyId, setCompanyId] = useState("");
  const [numbers, setNumbers] = useState<Row[]>([]);
  const [groups, setGroups] = useState<Row[]>([]);
  const [isSuperAdmin, setIsSuperAdmin] = useState(false);
  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const suffix = companyId ? `?companyId=${encodeURIComponent(companyId)}` : "";
      const [data, numberData, groupData] = await Promise.all([
        request(`/api/admin/assistant-settings${suffix}`),
        request(`/api/admin/whatsapp-numbers${suffix}`),
        request(`/api/admin/whatsapp-groups${suffix}`),
      ]);
      const settings = (data.settings || data) as Row;
      const companyRows = rows(data, "companies");
      setIsSuperAdmin(data.isSuperAdmin === true);
      setCompanies(companyRows);
      if (!companyId) setCompanyId(value(data.companyId, value(companyRows[0]?.id, "")));
      setNumbers(rows(numberData, "numbers"));
      setGroups(rows(groupData, "groups"));
      setForm({
        tone: value(settings.tone, assistantDefaults.tone),
        maxWords: Number(settings.maxWords ?? assistantDefaults.maxWords),
        maxSentences: Number(
          settings.maxSentences ?? assistantDefaults.maxSentences,
        ),
        confidenceThreshold: Number(
          settings.confidenceThreshold ?? assistantDefaults.confidenceThreshold,
        ),
        allowedTopics: Array.isArray(settings.allowedTopics)
          ? settings.allowedTopics.join("\n")
          : value(settings.allowedTopics, assistantDefaults.allowedTopics),
        blockedTopics: Array.isArray(settings.blockedTopics)
          ? settings.blockedTopics.join("\n")
          : value(settings.blockedTopics, assistantDefaults.blockedTopics),
        fallbackMessage: value(
          settings.fallbackMessage,
          assistantDefaults.fallbackMessage,
        ),
        handoffEnabled: settings.handoffEnabled !== false,
        whatsappEnabled: settings.whatsappEnabled === true,
        groupsEnabled: settings.groupsEnabled === true,
      });
    } catch (cause) {
      setError(
        cause instanceof Error ? cause.message : "تعذر تحميل إعدادات المساعد",
      );
    } finally {
      setLoading(false);
    }
  }, [companyId]);
  useEffect(() => {
    void Promise.resolve().then(load);
  }, [load]);
  function update<K extends keyof AssistantForm>(
    key: K,
    next: AssistantForm[K],
  ) {
    setForm((current) => ({ ...current, [key]: next }));
  }
  async function save(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      await request("/api/admin/assistant-settings", {
        method: "PUT",
        body: JSON.stringify({
          ...form,
          companyId,
          allowedTopics: form.allowedTopics
            .split("\n")
            .map((x) => x.trim())
            .filter(Boolean),
          blockedTopics: form.blockedTopics
            .split("\n")
            .map((x) => x.trim())
            .filter(Boolean),
        }),
      });
      notify("تم حفظ سياسة رد المساعد");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر حفظ الإعدادات");
    } finally {
      setBusy(false);
    }
  }
  async function toggleNumber(item: Row) {
    setBusy(true); setError("");
    try {
      await request(`/api/admin/whatsapp-numbers/${encodeURIComponent(value(item.id))}`, { method: "PATCH", body: JSON.stringify({ assistantEnabled: item.assistantEnabled !== true }) });
      notify("تم تحديث تفعيل المساعد لرقم واتساب"); await load();
    } catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر تحديث الرقم"); } finally { setBusy(false); }
  }
  async function recoverWasender() {
    setBusy(true); setError("");
    try {
      const submit = async (phoneNumber?: string) => request("/api/admin/whatsapp-numbers/recover-wasender", {
        method: "POST",
        body: JSON.stringify({ companyId, ...(phoneNumber ? { phoneNumber } : {}) }),
      });
      try {
        await submit();
      } catch (cause) {
        const message = cause instanceof Error ? cause.message : "تعذر استعادة قناة WaSenderAPI";
        if (!message.includes("أدخل رقم واتساب")) throw cause;
        const phone = window.prompt("أدخل رقم واتساب المرتبط بـ WaSenderAPI بصيغة دولية، مثال: +9665XXXXXXXX");
        if (!phone) return;
        await submit(phone.trim());
      }
      notify("تم ربط قناة WaSenderAPI بشركة سواعد عربية");
      await load();
    } catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر استعادة قناة WaSenderAPI"); } finally { setBusy(false); }
  }
  async function syncGroups(item: Row) {
    setBusy(true); setError("");
    try { await request(`/api/admin/whatsapp-numbers/${encodeURIComponent(value(item.id))}/groups/sync`, { method: "POST" }); notify("تمت مزامنة قروبات واتساب"); await load(); }
    catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر مزامنة القروبات"); } finally { setBusy(false); }
  }
  async function toggleGroup(item: Row) {
    setBusy(true); setError("");
    try { await request(`/api/admin/whatsapp-groups/${encodeURIComponent(value(item.id))}`, { method: "PATCH", body: JSON.stringify({ assistantEnabled: item.assistantEnabled !== true }) }); notify("تم تحديث تفعيل المساعد للقروب"); await load(); }
    catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر تحديث القروب"); } finally { setBusy(false); }
  }
  if (loading) return <Busy />;
  return (
    <div className="committee-stack">
      {error && <ErrorNote message={error} />}
      <div className="assistant-layout">
        <article className="adm-card">
          <div className="committee-toolbar">
            <div>
              <h2>سياسة الرد</h2>
              <p>تطبق على القنوات الآلية فقط ولا تتجاوز المحتوى المعتمد.</p>
            </div>
            <span className={`safe-chip ${form.whatsappEnabled ? "" : "is-pending"}`}>{form.whatsappEnabled ? "المساعد مفعّل" : "المساعد متوقف"}</span>
          </div>
          <form className="committee-form" onSubmit={save}>
            <label className="wide">
              الشركة
              <select value={companyId} onChange={(e) => setCompanyId(e.target.value)}>
                {companies.map((company) => <option key={value(company.id)} value={value(company.id)}>{value(company.name)}</option>)}
              </select>
            </label>
            <label className="committee-check wide">
              <input type="checkbox" checked={form.whatsappEnabled} onChange={(e) => update("whatsappEnabled", e.target.checked)} />
              <span><b>تفعيل المساعد لهذه الشركة</b><small>يظل كل رقم واتساب خاضعًا لمفتاح التفعيل الخاص به.</small></span>
            </label>
            <label>
              أسلوب الحديث
              <select
                value={form.tone}
                onChange={(e) => update("tone", e.target.value)}
              >
                <option value="friendly_professional">ودود ومهني</option>
                <option value="warm_concise">دافئ ومختصر</option>
                <option value="formal">رسمي</option>
              </select>
            </label>
            <label>
              الحد الأقصى للكلمات
              <input
                type="number"
                min={20}
                max={300}
                value={form.maxWords}
                onChange={(e) => update("maxWords", Number(e.target.value))}
              />
            </label>
            <label>
              الحد الأقصى للجمل
              <input
                type="number"
                min={1}
                max={12}
                value={form.maxSentences}
                onChange={(e) => update("maxSentences", Number(e.target.value))}
              />
            </label>
            <label>
              حد الثقة للتحويل (%)
              <input
                type="number"
                min={0}
                max={100}
                step={5}
                value={form.confidenceThreshold}
                onChange={(e) =>
                  update("confidenceThreshold", Number(e.target.value))
                }
              />
            </label>
            <label className="wide">
              الموضوعات المسموحة — موضوع في كل سطر
              <textarea
                rows={5}
                value={form.allowedTopics}
                onChange={(e) => update("allowedTopics", e.target.value)}
              />
            </label>
            <label className="wide">
              الموضوعات الممنوعة أو المقيدة
              <textarea
                rows={4}
                value={form.blockedTopics}
                onChange={(e) => update("blockedTopics", e.target.value)}
              />
            </label>
            <label className="wide">
              رسالة التحويل للموظف
              <textarea
                rows={3}
                maxLength={500}
                value={form.fallbackMessage}
                onChange={(e) => update("fallbackMessage", e.target.value)}
              />
            </label>
            <label className="committee-check wide">
              <input
                type="checkbox"
                checked={form.handoffEnabled}
                onChange={(e) => update("handoffEnabled", e.target.checked)}
              />
              <span>
                <b>التحويل التلقائي لموظف</b>
                <small>
                  عند انخفاض الثقة أو السؤال خارج النطاق أو طلب العميل.
                </small>
              </span>
            </label>
            <label className="committee-check wide">
              <input type="checkbox" checked={form.groupsEnabled} disabled={!form.whatsappEnabled} onChange={(e) => update("groupsEnabled", e.target.checked)} />
              <span><b>السماح بالمساعد داخل القروبات المختارة</b><small>القروبات متوقفة افتراضيًا، ولن يعمل إلا في القروب الذي تفعّله أدناه.</small></span>
            </label>
            <button className="adm-primary" disabled={busy}>
              {busy ? "جارٍ الحفظ…" : "حفظ الإعدادات"}
            </button>
          </form>
        </article>
        <article className="adm-card assistant-preview">
          <h2>معاينة النبرة</h2>
          <div className="assistant-bubble">
            أهلًا وسهلًا بك 🌿 يسعدني مساعدتك في حجز عمرة البدل. هل ترغب بمعرفة
            المواعيد المتاحة أم متابعة طلب قائم؟
          </div>
          <ul>
            <li>لا يصدر فتوى من إنشائه.</li>
            <li>يعتمد المواد بحالة «معتمد» فقط.</li>
            <li>
              يحترم حد {form.maxWords} كلمة و{form.maxSentences} جمل.
            </li>
            <li>يحوّل للموظف بدل التخمين.</li>
          </ul>
        </article>
      </div>
      <FunctionalAssistantManager companyId={companyId} notify={notify} />
      {isSuperAdmin && <ExecutiveAssistantPanel />}
      <AssistantKnowledgeCenter companyId={companyId} notify={notify} />
      <article className="adm-card">
        <div className="committee-toolbar"><div><h2>أرقام واتساب التابعة للشركة</h2><p>تفعيل مستقل لكل رقم عبر WaSenderAPI.</p></div></div>
        <div className="nav-management">
          {numbers.length ? numbers.map((item) => <div key={value(item.id)}><span>WA</span><b>{value(item.name)}</b><small>{value(item.phoneNumberMasked || item.phoneNumber)}</small><button type="button" className="adm-secondary" disabled={busy || !form.whatsappEnabled} onClick={() => void toggleNumber(item)}>{item.assistantEnabled === true ? "إيقاف المساعد" : "تفعيل المساعد"}</button><button type="button" className="adm-secondary" disabled={busy || value(item.provider) !== "wasender"} onClick={() => void syncGroups(item)}>مزامنة القروبات</button></div>) : <div className="committee-empty"><p>لا توجد قناة واتساب مرتبطة بهذه الشركة.</p><button type="button" className="adm-primary" disabled={busy || !companyId} onClick={() => void recoverWasender()}>{busy ? "جارٍ الربط…" : "ربط قناة WaSenderAPI الحالية"}</button></div>}
        </div>
      </article>
      <article className="adm-card">
        <div className="committee-toolbar"><div><h2>قروبات واتساب</h2><p>يعمل المساعد فقط في القروبات المفعّلة يدويًا.</p></div></div>
        <div className="nav-management">
          {groups.length ? groups.map((item) => <div key={value(item.id)}><span>G</span><b>{value(item.name)}</b><small dir="ltr">{value(item.groupJid)}</small><button type="button" className="adm-secondary" disabled={busy || !form.whatsappEnabled || !form.groupsEnabled} onClick={() => void toggleGroup(item)}>{item.assistantEnabled === true ? "إيقاف المساعد" : "تفعيل المساعد"}</button></div>) : <div className="committee-empty">{numbers.length ? "اضغط «مزامنة القروبات» في رقم WaSenderAPI لجلبها." : "اربط قناة WaSenderAPI بالشركة أولًا، ثم ستظهر مزامنة القروبات."}</div>}
        </div>
      </article>
    </div>
  );
}

export function WhatsAppNumbers({ notify }: NotifyProps) {
  const [numbers, setNumbers] = useState<Row[]>([]);
  const [companies, setCompanies] = useState<Row[]>([]);
  const [loading, setLoading] = useState(true);
  const [busyId, setBusyId] = useState("");
  const [error, setError] = useState("");
  const [adding, setAdding] = useState(false);
  const [newProvider] = useState("wasender");
  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const [data, companyData] = await Promise.all([
        request("/api/admin/whatsapp-numbers"),
        request("/api/admin/companies"),
      ]);
      setNumbers(rows(data, "numbers", "channels"));
      setCompanies(rows(companyData, "companies"));
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر تحميل الأرقام");
    } finally {
      setLoading(false);
    }
  }, []);
  useEffect(() => {
    void Promise.resolve().then(load);
  }, [load]);
  async function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusyId("new");
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await request("/api/admin/whatsapp-numbers", {
        method: "POST",
        body: JSON.stringify(Object.fromEntries(form)),
      });
      setAdding(false);
      notify("تمت إضافة قناة واتساب");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر إضافة الرقم");
    } finally {
      setBusyId("");
    }
  }
  async function mutate(item: Row, action: "default" | "status" | "test") {
    const id = value(item.id);
    setBusyId(id);
    setError("");
    try {
      if (action === "test")
        await request(
          `/api/admin/whatsapp-numbers/${encodeURIComponent(id)}/test`,
          { method: "POST" },
        );
      else
        await request(`/api/admin/whatsapp-numbers/${encodeURIComponent(id)}`, {
          method: "PATCH",
          body: JSON.stringify(
            action === "default"
              ? { isDefault: true }
              : {
                  status:
                    value(item.status) === "active" ? "disabled" : "active",
                },
          ),
        });
      notify(
        action === "test" ? "نجح اختبار اتصال واتساب" : "تم تحديث قناة واتساب",
      );
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر تنفيذ الإجراء");
    } finally {
      setBusyId("");
    }
  }
  if (loading) return <Busy />;
  return (
    <div className="committee-stack">
      <div className="committee-toolbar">
        <div>
          <h2>قنوات واتساب للأقسام</h2>
          <p>
            يمكن تخصيص رقم WaSenderAPI لكل قسم، والمفاتيح محفوظة بصورة مشفّرة.
          </p>
        </div>
        <button
          className="adm-primary"
          onClick={() => setAdding((open) => !open)}
        >
          + إضافة رقم
        </button>
      </div>
      {error && <ErrorNote message={error} />}
      {adding && (
        <article className="adm-card">
          <form className="committee-form" onSubmit={create}>
            <label>
              الشركة
              <select name="companyId" required defaultValue="">
                <option value="">اختر الشركة</option>
                {companies.map((company) => (
                  <option key={value(company.id)} value={value(company.id)}>
                    {value(company.name)}
                  </option>
                ))}
              </select>
            </label>
            <label>
              المزوّد
              <input type="hidden" name="provider" value={newProvider} />
              <select value={newProvider} disabled>
                <option value="wasender">WaSenderAPI</option>
              </select>
            </label>
            <label>
              اسم القناة
              <input
                name="name"
                required
                maxLength={120}
                placeholder="خدمة العملاء"
              />
            </label>
            <label>
              رقم واتساب بصيغة دولية
              <input
                name="phoneNumber"
                required
                dir="ltr"
                placeholder="+9665XXXXXXXX"
              />
            </label>
            <label>
              القسم
              <select name="department">
                <option value="customer_service">خدمة العملاء</option>
                <option value="sales">المبيعات</option>
                <option value="marketing">التسويق</option>
                <option value="operations">العمليات</option>
                <option value="management">الإدارة</option>
              </select>
            </label>
            <>
                <label>
                  WasenderAPI Key
                  <input
                    name="wasenderApiKey"
                    type="password"
                    required
                    minLength={32}
                    maxLength={255}
                    dir="ltr"
                    autoComplete="new-password"
                  />
                </label>
                <label>
                  Webhook Secret
                  <input
                    name="wasenderWebhookSecret"
                    type="password"
                    required
                    minLength={16}
                    maxLength={255}
                    dir="ltr"
                    autoComplete="new-password"
                  />
                  <small>
                    أنشئ قيمة عشوائية وضع القيمة نفسها في لوحة Wasender.
                  </small>
                </label>
            </>
            <label>
              اسم قالب شهادة الإتمام
              <input
                name="certificateTemplate"
                dir="ltr"
                pattern="[a-z0-9_]{1,160}"
                placeholder="umrah_certificate_ar"
              />
            </label>
            <p className="committee-hint wide">
              المفاتيح الحساسة تُشفّر ولا تظهر بعد الحفظ. لا تضعها في ملفات
              الكود أو الصور.
            </p>
            <div className="committee-form-actions">
              <button
                type="button"
                className="adm-secondary"
                onClick={() => setAdding(false)}
              >
                إلغاء
              </button>
              <button className="adm-primary" disabled={busyId === "new"}>
                {busyId === "new" ? "جارٍ الإضافة…" : "إضافة القناة"}
              </button>
            </div>
          </form>
        </article>
      )}
      {numbers.length ? (
        <div className="number-grid">
          {numbers.map((item) => {
            const id = value(item.id);
            const provider = value(item.provider, "meta");
            const rawId = value(item.phoneNumberId, "");
            const maskedId = rawId ? `••••${rawId.slice(-4)}` : "••••••";
            const webhookReady =
              provider === "wasender"
                ? item.webhookSecretConfigured === true
                : item.verifyTokenConfigured === true &&
                  item.appSecretConfigured === true;
            return (
              <article className="adm-card" key={id}>
                <div className="number-head">
                  <span className="number-icon">WA</span>
                  <div>
                    <h2>{value(item.name)}</h2>
                    <p dir="ltr">
                      {value(item.phoneNumberMasked || item.phoneNumber)}
                    </p>
                  </div>
                  <span
                    className={`knowledge-status is-${value(item.status, "inactive")}`}
                  >
                    {statusLabel(item.status)}
                  </span>
                </div>
                <dl>
                  <div>
                    <dt>الشركة</dt>
                    <dd>{value(item.companyName)}</dd>
                  </div>
                  <div>
                    <dt>المزوّد</dt>
                    <dd>{value(item.providerLabel)}</dd>
                  </div>
                  <div>
                    <dt>القسم</dt>
                    <dd>{value(item.department)}</dd>
                  </div>
                  {provider === "meta" && (
                    <div>
                      <dt>Phone Number ID</dt>
                      <dd dir="ltr">{maskedId}</dd>
                    </div>
                  )}
                  <div>
                    <dt>Webhook</dt>
                    <dd>
                      <span
                        className={`webhook-dot ${webhookReady ? "is-ok" : ""}`}
                      />
                      {webhookReady ? "مهيأ" : "غير مهيأ"}
                    </dd>
                  </div>
                  <div>
                    <dt>سر الاتصال</dt>
                    <dd>
                      {item.accessTokenConfigured === true
                        ? "مهيأ ومشفّر"
                        : "غير مهيأ"}
                    </dd>
                  </div>
                  <div>
                    <dt>قالب الشهادة</dt>
                    <dd dir="ltr">
                      {value(item.certificateTemplate, "غير مهيأ")}
                    </dd>
                  </div>
                  <div>
                    <dt>آخر اختبار</dt>
                    <dd>{value(item.lastTestStatus, "لم يختبر")}</dd>
                  </div>
                  <div>
                    <dt>الافتراضي</dt>
                    <dd>{item.isDefault === true ? "نعم" : "لا"}</dd>
                  </div>
                </dl>
                <div className="number-actions">
                  <button
                    className="adm-secondary"
                    disabled={busyId === id}
                    onClick={() => void mutate(item, "test")}
                  >
                    اختبار الاتصال
                  </button>
                  {item.isDefault !== true && (
                    <button
                      className="adm-secondary"
                      disabled={busyId === id}
                      onClick={() => void mutate(item, "default")}
                    >
                      جعله افتراضيًا
                    </button>
                  )}
                  <button
                    className="adm-secondary"
                    disabled={busyId === id}
                    onClick={() => void mutate(item, "status")}
                  >
                    {value(item.status) === "active" ? "إيقاف" : "تفعيل"}
                  </button>
                </div>
              </article>
            );
          })}
        </div>
      ) : (
        <div className="committee-empty adm-card">
          لا توجد أرقام واتساب مضافة. أضف الرقم الأول واختر مزوّد الاتصال.
        </div>
      )}
    </div>
  );
}

export function WasenderCredentials({ notify }: NotifyProps) {
  const [numbers, setNumbers] = useState<Row[]>([]);
  const [selectedId, setSelectedId] = useState("");
  const [apiKey, setApiKey] = useState("");
  const [webhookSecret, setWebhookSecret] = useState("");
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [testing, setTesting] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await request("/api/admin/whatsapp-numbers");
      const next = rows(data, "numbers", "channels");
      setNumbers(next);
      setSelectedId(
        (current) =>
          current ||
          value(
            next.find((item) => item.provider === "wasender")?.id ||
              next.find((item) => item.isDefault === true)?.id ||
              next[0]?.id,
            "",
          ),
      );
    } catch (cause) {
      setError(
        cause instanceof Error
          ? cause.message
          : "تعذر تحميل إعدادات WasenderAPI",
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void Promise.resolve().then(load);
  }, [load]);
  const selected =
    numbers.find((item) => value(item.id, "") === selectedId) || null;
  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedId) return;
    setBusy(true);
    setError("");
    try {
      const payload: Record<string, string> = { provider: "wasender" };
      if (apiKey.trim()) payload.wasenderApiKey = apiKey.trim();
      if (webhookSecret.trim())
        payload.wasenderWebhookSecret = webhookSecret.trim();
      await request(
        `/api/admin/whatsapp-numbers/${encodeURIComponent(selectedId)}`,
        { method: "PATCH", body: JSON.stringify(payload) },
      );
      setApiKey("");
      setWebhookSecret("");
      notify("تم حفظ ربط WasenderAPI بصورة مشفّرة");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر حفظ WasenderAPI");
    } finally {
      setBusy(false);
    }
  }

  async function testConnection() {
    if (!selectedId) return;
    setTesting(true);
    setError("");
    try {
      await request(
        `/api/admin/whatsapp-numbers/${encodeURIComponent(selectedId)}/test`,
        { method: "POST" },
      );
      notify("نجح الاتصال بجلسة WasenderAPI");
      await load();
    } catch (cause) {
      setError(
        cause instanceof Error ? cause.message : "فشل اختبار WasenderAPI",
      );
    } finally {
      setTesting(false);
    }
  }

  if (loading) return <Busy />;
  return (
    <article className="adm-card meta-credentials-card">
      <div className="committee-toolbar">
        <div>
          <h2>ربط WasenderAPI</h2>
          <p>
            أدخل مفتاح جلسة واتساب، ثم اختبر الاتصال وانسخ رابط Webhook إلى لوحة
            WasenderAPI.
          </p>
        </div>
        <span
          className={`safe-chip ${selected?.provider === "wasender" && selected?.apiKeyConfigured === true ? "" : "is-pending"}`}
        >
          {selected?.provider === "wasender" &&
          selected?.apiKeyConfigured === true
            ? "المفتاح مهيأ"
            : "الإعداد غير مكتمل"}
        </span>
      </div>
      {error && <ErrorNote message={error} />}
      {!numbers.length ? (
        <div className="committee-empty">
          أضف رقم واتساب أولًا من قسم «أرقام واتساب»، ثم ارجع لإكمال الربط.
        </div>
      ) : (
        <form className="committee-form" onSubmit={save}>
          <label className="wide">
            قناة واتساب
            <select
              value={selectedId}
              onChange={(event) => { setSelectedId(event.target.value); setApiKey(""); setWebhookSecret(""); }}
            >
              {numbers.map((item) => (
                <option key={value(item.id)} value={value(item.id)}>
                  {value(item.name)} —{" "}
                  {value(item.phoneNumberMasked || item.phoneNumber)} —{" "}
                  {value(item.providerLabel)}
                </option>
              ))}
            </select>
          </label>
          <label>
            WasenderAPI Key
            <input
              type="password"
              value={apiKey}
              onChange={(event) => setApiKey(event.target.value)}
              required={selected?.apiKeyConfigured !== true}
              minLength={32}
              maxLength={255}
              dir="ltr"
              autoComplete="new-password"
              placeholder={
                selected?.apiKeyConfigured === true
                  ? "محفوظ — اتركه فارغًا للإبقاء عليه"
                  : "الصق API Key"
              }
            />
            <small>
              يُشفّر باستخدام APP_KEY ولا يعود إلى المتصفح بعد الحفظ.
            </small>
          </label>
          <label>
            Webhook Secret
            <input
              type="password"
              value={webhookSecret}
              onChange={(event) => setWebhookSecret(event.target.value)}
              required={selected?.webhookSecretConfigured !== true}
              minLength={16}
              maxLength={255}
              dir="ltr"
              autoComplete="new-password"
              placeholder={
                selected?.webhookSecretConfigured === true
                  ? "محفوظ — اتركه فارغًا للإبقاء عليه"
                  : "أنشئ سرًا عشوائيًا"
              }
            />
            <small>
              ضع القيمة نفسها في حقل Webhook Secret داخل WasenderAPI.
            </small>
          </label>
          {Boolean(selected?.wasenderWebhookUrl) && (
            <label className="wide">
              Webhook URL
              <input
                readOnly
                value={value(selected?.wasenderWebhookUrl)}
                dir="ltr"
                onFocus={(event) => event.currentTarget.select()}
              />
              <small>
                فعّل الأحداث messages.received وmessages.upsert وmessages.update
                وmessages-group.received وsession.status في جلسة WasenderAPI.
              </small>
            </label>
          )}
          <p className="committee-hint wide">
            بعد الحفظ اضغط «اختبار الاتصال». يجب أن تكون الجلسة في WasenderAPI
            بحالة connected.
          </p>
          <div className="committee-form-actions">
            <button
              type="button"
              className="adm-secondary"
              disabled={
                testing ||
                selected?.provider !== "wasender" ||
                selected?.apiKeyConfigured !== true
              }
              onClick={() => void testConnection()}
            >
              {testing ? "جارٍ الاختبار…" : "اختبار الاتصال"}
            </button>
            <button className="adm-primary" disabled={busy}>
              {busy ? "جارٍ الحفظ…" : "حفظ وتفعيل WasenderAPI"}
            </button>
          </div>
        </form>
      )}
    </article>
  );
}

export function WhatsAppMetaCredentials({ notify }: NotifyProps) {
  const [numbers, setNumbers] = useState<Row[]>([]);
  const [selectedId, setSelectedId] = useState("");
  const [appKey, setAppKey] = useState("");
  const [appSecret, setAppSecret] = useState("");
  const [showSecret, setShowSecret] = useState(false);
  const [currentPassword, setCurrentPassword] = useState("");
  const [revealOpen, setRevealOpen] = useState(false);
  const [revealedSecret, setRevealedSecret] = useState("");
  const [revealing, setRevealing] = useState(false);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await request("/api/admin/whatsapp-numbers");
      const next = rows(data, "numbers", "channels");
      setNumbers(next);
      setSelectedId(
        (current) =>
          current ||
          value(
            next.find((item) => item.isDefault === true)?.id || next[0]?.id,
            "",
          ),
      );
    } catch (cause) {
      setError(
        cause instanceof Error ? cause.message : "تعذر تحميل إعدادات Meta",
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void Promise.resolve().then(load);
  }, [load]);
  const selected =
    numbers.find((item) => value(item.id, "") === selectedId) || null;
  useEffect(() => {
    setAppKey(value(selected?.appKey, ""));
    setAppSecret("");
    setCurrentPassword("");
    setRevealOpen(false);
    setRevealedSecret("");
  }, [selectedId, selected?.appKey]);
  useEffect(() => {
    if (!revealedSecret) return;
    const timer = window.setTimeout(() => setRevealedSecret(""), 60_000);
    return () => window.clearTimeout(timer);
  }, [revealedSecret]);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedId) return;
    setBusy(true);
    setError("");
    try {
      const payload: Record<string, string> = { appKey: appKey.trim() };
      if (appSecret.trim()) payload.appSecret = appSecret.trim();
      await request(
        `/api/admin/whatsapp-numbers/${encodeURIComponent(selectedId)}`,
        { method: "PATCH", body: JSON.stringify(payload) },
      );
      setAppSecret("");
      notify("تم حفظ App Key وApp Secret بصورة آمنة");
      await load();
    } catch (cause) {
      setError(
        cause instanceof Error ? cause.message : "تعذر حفظ بيانات تطبيق Meta",
      );
    } finally {
      setBusy(false);
    }
  }

  async function revealSavedSecret() {
    if (!selectedId || !currentPassword) return;
    setRevealing(true);
    setError("");
    try {
      const data = await request(
        "/api/admin/integrations/whatsapp-meta/reveal",
        {
          method: "POST",
          body: JSON.stringify({
            currentPassword,
            whatsappAccountId: selectedId,
          }),
        },
      );
      setAppKey(value(data.appKey, appKey));
      setRevealedSecret(value(data.appSecret, ""));
      setCurrentPassword("");
      setRevealOpen(false);
      notify("تم عرض App Secret مؤقتًا لمدة 60 ثانية");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر عرض App Secret");
    } finally {
      setRevealing(false);
    }
  }

  if (loading) return <Busy />;
  return (
    <article className="adm-card meta-credentials-card">
      <div className="committee-toolbar">
        <div>
          <h2>بيانات تطبيق Meta لواتساب</h2>
          <p>
            يظهر App Key مباشرة، ويمكن لمدير النظام عرض App Secret مؤقتًا بعد
            تأكيد كلمة المرور.
          </p>
        </div>
        <span
          className={`safe-chip ${selected?.appKeyConfigured === true && selected?.appSecretConfigured === true ? "" : "is-pending"}`}
        >
          {selected?.appKeyConfigured === true &&
          selected?.appSecretConfigured === true
            ? "المفاتيح مهيأة"
            : "الإعداد غير مكتمل"}
        </span>
      </div>
      {error && <ErrorNote message={error} />}
      {!numbers.length ? (
        <div className="committee-empty">
          أضف رقم واتساب أولًا من قسم «أرقام واتساب»، ثم ارجع إلى مركز التكاملات
          لإضافة بيانات التطبيق.
        </div>
      ) : (
        <form className="committee-form" onSubmit={save}>
          <label className="wide">
            قناة واتساب
            <select
              value={selectedId}
              onChange={(event) => setSelectedId(event.target.value)}
            >
              {numbers.map((item) => (
                <option key={value(item.id)} value={value(item.id)}>
                  {value(item.name)} —{" "}
                  {value(item.phoneNumberMasked || item.phoneNumber)}
                </option>
              ))}
            </select>
          </label>
          <label>
            App ID / App Key
            <input
              value={appKey}
              onChange={(event) => setAppKey(event.target.value)}
              required
              inputMode="numeric"
              pattern="[0-9]{5,40}"
              dir="ltr"
              autoComplete="off"
              placeholder="123456789012345"
            />
            <small>هو App ID الظاهر في الإعدادات الأساسية لتطبيق Meta.</small>
          </label>
          <label>
            App Secret
            <div className="secret-field">
              <input
                type={showSecret ? "text" : "password"}
                value={appSecret}
                onChange={(event) => setAppSecret(event.target.value)}
                required={selected?.appSecretConfigured !== true}
                minLength={16}
                maxLength={128}
                dir="ltr"
                autoComplete="new-password"
                placeholder={
                  selected?.appSecretConfigured === true
                    ? "محفوظ — اتركه فارغًا للإبقاء عليه"
                    : "أدخل App Secret"
                }
              />
              <button
                type="button"
                className="adm-secondary"
                onClick={() => setShowSecret((visible) => !visible)}
              >
                {showSecret ? "إخفاء" : "إظهار"}
              </button>
            </div>
            <small>
              {selected?.appSecretConfigured === true
                ? "App Secret محفوظ ومشفّر. إدخال قيمة جديدة يستبدله."
                : "يستخدم للتحقق من توقيع Webhook الوارد من Meta."}
            </small>
          </label>
          {selected?.appSecretConfigured === true && (
            <div className="saved-secret-panel wide">
              <div>
                <b>App Secret المحفوظ</b>
                <small>لا يُكشف تلقائيًا، ويُخفى مجددًا بعد 60 ثانية.</small>
              </div>
              {revealedSecret ? (
                <div className="revealed-secret">
                  <input
                    aria-label="App Secret المحفوظ"
                    readOnly
                    value={revealedSecret}
                    dir="ltr"
                    autoComplete="off"
                  />
                  <button
                    type="button"
                    className="adm-secondary"
                    onClick={() => setRevealedSecret("")}
                  >
                    إخفاء الآن
                  </button>
                </div>
              ) : revealOpen ? (
                <div className="reveal-confirm">
                  <input
                    aria-label="كلمة المرور الحالية"
                    type="password"
                    value={currentPassword}
                    onChange={(event) => setCurrentPassword(event.target.value)}
                    minLength={8}
                    maxLength={255}
                    dir="ltr"
                    autoComplete="current-password"
                    placeholder="أدخل كلمة مرور مدير النظام"
                  />
                  <button
                    type="button"
                    className="adm-primary"
                    disabled={revealing || !currentPassword}
                    onClick={() => void revealSavedSecret()}
                  >
                    {revealing ? "جارٍ التحقق…" : "تأكيد وعرض"}
                  </button>
                  <button
                    type="button"
                    className="adm-secondary"
                    onClick={() => {
                      setRevealOpen(false);
                      setCurrentPassword("");
                    }}
                  >
                    إلغاء
                  </button>
                </div>
              ) : (
                <button
                  type="button"
                  className="adm-secondary reveal-secret-button"
                  onClick={() => setRevealOpen(true)}
                >
                  عرض App Secret المحفوظ
                </button>
              )}
            </div>
          )}
          <p className="committee-hint wide">
            لا تستخدم رمز الوصول المؤقت مكان App Secret. رمز Access Token يبقى
            في مخزن أسرار الخادم.
          </p>
          <div className="committee-form-actions">
            <button className="adm-primary" disabled={busy}>
              {busy ? "جارٍ الحفظ…" : "حفظ بيانات Meta"}
            </button>
          </div>
        </form>
      )}
    </article>
  );
}
