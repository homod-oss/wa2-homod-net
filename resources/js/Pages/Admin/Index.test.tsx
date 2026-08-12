import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import AdminClient from "./Index";
import { AssistantSettings, WasenderCredentials, WhatsAppMetaCredentials } from "./committee-panels";
import { AiOperationsPanel } from "./ai-operations-panel";

function json(body: Record<string, unknown>) {
  return Promise.resolve(new Response(JSON.stringify(body), { status: 200, headers: { "Content-Type": "application/json" } }));
}

describe("admin role-aware shell", () => {
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it("shows only the sections permitted for customer service", async () => {
    vi.stubGlobal("fetch", vi.fn((input: RequestInfo | URL) => {
      const url = String(input);
      if (url.includes("/api/admin/me")) return json({ ok: true, role: "customer_service", permissions: ["dashboard:read", "messages:read", "tickets:read", "reports:read"] });
      if (url.includes("/api/admin/kpis")) return json({ ok: true, kpis: { openConversations: 2, openTickets: 1 } });
      return json({ ok: true, metrics: { openConversations: 2, openTickets: 1 }, alerts: [] });
    }));

    render(<AdminClient user={{ name: "موظف الدعم", email: "support@example.test" }} companyName="شركة سواعد" appVersion="1.4.6" />);

    expect(await screen.findByRole("button", { name: /خدمة العملاء/ })).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByRole("button", { name: /^المبيعات/ })).not.toBeInTheDocument());
    expect(screen.getAllByText("مركز العمليات").length).toBeGreaterThan(0);
  });
});

describe("AI Operations V1.6.0", () => {
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it("shows audited language, dialect and tone and keeps group auto-reply explicit", async () => {
    vi.stubGlobal("fetch", vi.fn((input: RequestInfo | URL) => {
      const url=String(input);
      if(url.includes("/api/admin/companies")) return json({ok:true,companies:[{id:"co-1",name:"شركة سواعد"}]});
      if(url.includes("/api/admin/whatsapp-groups")) return json({ok:true,groups:[{id:"g-1",name:"متابعة القدية",groupJid:"120363@g.us",groupType:"project",assistantType:"project_followup",assistantEnabled:true,autoReplyEnabled:false,allowMediaAnalysis:true}]});
      return json({ok:true,kpis:{activeProjects:1,openTasks:2},projects:[],equipment:[],progress:[],requirements:[],issues:[],tasks:[],tickets:[],approvals:[],knowledgeFiles:[],events:[{id:"e-1",message_type:"audio",transcript:"المعدة حرارتها مرتفعة",detected_language:"ar",detected_dialect:"ar-saudi-hijazi",detected_tone:"urgent",ai_summary:"ارتفاع حرارة المعدة",processing_status:"completed"}]});
    }));
    render(<AiOperationsPanel notify={vi.fn()}/>);
    expect(await screen.findByText(/V1\.6\.7/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button",{name:"تحليل الوسائط"}));
    expect(await screen.findByText("ar-saudi-hijazi")).toBeInTheDocument();
    expect(screen.getByText("urgent")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button",{name:"قروبات واتساب"}));
    expect(await screen.findByText("متابعة القدية")).toBeInTheDocument();
    expect(screen.getByText("الرد الآلي").closest("label")?.querySelector("input")).not.toBeChecked();
  });
});

describe("assistant knowledge center V1.6.1", () => {
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it("shows the upload box in assistant settings and sends files as multipart", async () => {
    let uploadedBody: FormData | null = null;
    class FakeXMLHttpRequest {
      status = 202;
      responseText = JSON.stringify({ ok: true, files: [{ id: "kf-1", title: "دليل الكمبروسر", status: "processing" }] });
      withCredentials = false;
      upload: { onprogress: ((event: ProgressEvent) => void) | null } = { onprogress: null };
      onload: (() => void) | null = null;
      onerror: (() => void) | null = null;
      open() {}
      send(body: Document | XMLHttpRequestBodyInit | null) {
        uploadedBody = body instanceof FormData ? body : null;
        this.upload.onprogress?.({ lengthComputable: true, loaded: 1, total: 1 } as ProgressEvent);
        this.onload?.();
      }
    }
    const fetchMock = vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
      const url = String(input);
      if (url.includes("/assistant-settings")) return json({ ok: true, companyId: "co-1", companies: [{ id: "co-1", name: "شركة سواعد" }], settings: { whatsappEnabled: true, groupsEnabled: true, allowedTopics: [], blockedTopics: [], fallbackMessage: "تحويل للموظف" } });
      if (url.includes("/assistant-knowledge") && init?.method === "POST") return json({ ok: true, files: [{ id: "kf-1", title: "دليل الكمبروسر", status: "processing" }] });
      if (url.includes("/assistant-knowledge")) return json({ ok: true, health: { openaiConnected: true, totalFiles: 0, readyFiles: 0, processingFiles: 0, failedFiles: 0 }, assistants: [{ id: "as-1", name: "AI صيانة المعدات" }], files: [] });
      if (url.includes("/ai-assistants")) return json({ ok: true, assistants: [{ id: "as-1", name: "AI صيانة المعدات", status: "active", auto_reply_enabled: true }] });
      if (url.includes("/whatsapp-numbers")) return json({ ok: true, numbers: [] });
      if (url.includes("/whatsapp-groups")) return json({ ok: true, groups: [] });
      return json({ ok: true });
    });
    vi.stubGlobal("fetch", fetchMock);
    vi.stubGlobal("XMLHttpRequest", FakeXMLHttpRequest);
    render(<AssistantSettings notify={vi.fn()} />);

    expect(await screen.findByText("تغذية معرفة المساعد الوظيفي")).toBeInTheDocument();
    await waitFor(() => expect(screen.getByLabelText("المساعد الوظيفي لقاعدة المعرفة")).toHaveValue("as-1"));
    const file = new File(["manual"], "compressor-manual.pdf", { type: "application/pdf" });
    fireEvent.change(screen.getByLabelText("اختيار ملفات معرفة المساعد"), { target: { files: [file] } });
    fireEvent.click(screen.getByRole("button", { name: /رفع وربط 1 ملف/ }));

    await waitFor(() => expect(uploadedBody).toBeInstanceOf(FormData));
    const body = uploadedBody as unknown as FormData;
    expect(body.get("assistantId")).toBe("as-1");
    expect(body.getAll("files[]")).toHaveLength(1);
  });
});

describe("Meta WhatsApp credentials", () => {
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it("sends App Key and the write-only App Secret to the protected admin endpoint", async () => {
    const fetchMock = vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === "PATCH") return json({ ok: true, number: { id: "wa-1", appKey: "123456789012345", appSecretConfigured: true } });
      return json({ ok: true, numbers: [{ id: "wa-1", name: "خدمة العملاء", phoneNumberMasked: "••••0000", isDefault: true, appKey: "123456789012345", appKeyConfigured: true, appSecretConfigured: true }] });
    });
    const notify = vi.fn();
    vi.stubGlobal("fetch", fetchMock);

    render(<WhatsAppMetaCredentials notify={notify} />);

    expect(await screen.findByDisplayValue("123456789012345")).toBeInTheDocument();
    const secret = screen.getByPlaceholderText("محفوظ — اتركه فارغًا للإبقاء عليه");
    expect(secret).toHaveAttribute("type", "password");
    fireEvent.change(secret, { target: { value: "0123456789abcdef0123456789abcdef" } });
    fireEvent.click(screen.getByRole("button", { name: "حفظ بيانات Meta" }));

    await waitFor(() => expect(notify).toHaveBeenCalledWith("تم حفظ App Key وApp Secret بصورة آمنة"));
    const patch = fetchMock.mock.calls.find((call) => call[1]?.method === "PATCH");
    expect(patch?.[0]).toBe("/api/admin/whatsapp-numbers/wa-1");
    expect(JSON.parse(String(patch?.[1]?.body))).toEqual({ appKey: "123456789012345", appSecret: "0123456789abcdef0123456789abcdef" });
  });

  it("reveals the saved App Secret only after password confirmation", async () => {
    const savedSecret = "fedcba9876543210fedcba9876543210";
    const fetchMock = vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
      if (String(input).endsWith("/integrations/whatsapp-meta/reveal") && init?.method === "POST") {
        return json({ ok: true, appKey: "123456789012345", appSecret: savedSecret, expiresInSeconds: 60 });
      }
      return json({ ok: true, numbers: [{ id: "wa-1", name: "خدمة العملاء", phoneNumberMasked: "••••0000", isDefault: true, appKey: "123456789012345", appKeyConfigured: true, appSecretConfigured: true }] });
    });
    const notify = vi.fn();
    vi.stubGlobal("fetch", fetchMock);

    render(<WhatsAppMetaCredentials notify={notify} />);

    fireEvent.click(await screen.findByRole("button", { name: "عرض App Secret المحفوظ" }));
    fireEvent.change(await screen.findByLabelText("كلمة المرور الحالية"), { target: { value: "correct-password" } });
    fireEvent.click(screen.getByRole("button", { name: "تأكيد وعرض" }));

    expect(await screen.findByDisplayValue(savedSecret)).toBeInTheDocument();
    await waitFor(() => expect(notify).toHaveBeenCalledWith("تم عرض App Secret مؤقتًا لمدة 60 ثانية"));
    const reveal = fetchMock.mock.calls.find((call) => String(call[0]).endsWith("/integrations/whatsapp-meta/reveal"));
    expect(JSON.parse(String(reveal?.[1]?.body))).toEqual({ currentPassword: "correct-password", whatsappAccountId: "wa-1" });
  });
});

describe("WasenderAPI credentials", () => {
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it("saves write-only API and webhook secrets then allows a connection test", async () => {
    const apiKey = "a".repeat(64);
    const webhookSecret = "wasender-webhook-secret-123";
    const fetchMock = vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === "PATCH") return json({ ok: true, number: { id: "wa-1", provider: "wasender", apiKeyConfigured: true, webhookSecretConfigured: true } });
      if (init?.method === "POST") return json({ ok: true, number: { id: "wa-1", provider: "wasender", status: "active" } });
      return json({ ok: true, numbers: [{ id: "wa-1", name: "خدمة العملاء", phoneNumberMasked: "••••0000", isDefault: true, provider: "meta", providerLabel: "Meta Cloud API", apiKeyConfigured: false, webhookSecretConfigured: false, wasenderWebhookUrl: "https://example.test/api/whatsapp/wasender/webhook?account=wa-1" }] });
    });
    const notify = vi.fn();
    vi.stubGlobal("fetch", fetchMock);

    render(<WasenderCredentials notify={notify} />);

    fireEvent.change(await screen.findByPlaceholderText("الصق API Key"), { target: { value: apiKey } });
    fireEvent.change(screen.getByPlaceholderText("أنشئ سرًا عشوائيًا"), { target: { value: webhookSecret } });
    fireEvent.click(screen.getByRole("button", { name: "حفظ وتفعيل WasenderAPI" }));

    await waitFor(() => expect(notify).toHaveBeenCalledWith("تم حفظ ربط WasenderAPI بصورة مشفّرة"));
    const patch = fetchMock.mock.calls.find((call) => call[1]?.method === "PATCH");
    expect(JSON.parse(String(patch?.[1]?.body))).toEqual({ provider: "wasender", wasenderApiKey: apiKey, wasenderWebhookSecret: webhookSecret });
  });
});
