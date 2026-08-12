"use client";

import { FormEvent, useCallback, useEffect, useState } from "react";
import {
  AssistantSettings,
  WasenderCredentials,
  WhatsAppNumbers,
} from "./committee-panels";
import { AutomationPanel } from "./operations-panels";
import { IntegrationCenterPanel } from "./sales-suite-panels";

type JsonRow = Record<string, unknown>;
type User = { name: string; email: string };
type Section =
  | "dashboard"
  | "whatsapp"
  | "support"
  | "sales"
  | "marketing"
  | "business"
  | "crm"
  | "experience"
  | "bookings"
  | "products"
  | "companies"
  | "organization"
  | "team"
  | "files"
  | "knowledge"
  | "assistant"
  | "whatsappNumbers"
  | "reports"
  | "integrations"
  | "automation"
  | "campaigns"
  | "alerts"
  | "security"
  | "sales_hub"
  | "quotes_orders"
  | "payments_finance"
  | "integration_center";

const NAV: Array<{ id: Section; label: string; icon: string }> = [
  { id: "dashboard", label: "مركز العمليات", icon: "⌂" },
  { id: "whatsapp", label: "واتساب", icon: "◉" },
  { id: "knowledge", label: "المعرفة والفتاوى", icon: "▣" },
  { id: "automation", label: "مسارات الرد الآلي", icon: "⌘" },
  { id: "support", label: "خدمة العملاء", icon: "☏" },
  { id: "sales", label: "المبيعات", icon: "↗" },
  { id: "integration_center", label: "مركز التكاملات", icon: "⌁" },
  { id: "products", label: "المنتجات", icon: "◇" },
  { id: "companies", label: "الشركات", icon: "▦" },
  { id: "organization", label: "الأقسام والفروع", icon: "▤" },
  { id: "team", label: "الفريق والصلاحيات", icon: "♙" },
  { id: "assistant", label: "إعدادات المساعد", icon: "✦" },
  { id: "whatsappNumbers", label: "أرقام واتساب", icon: "◉" },
  { id: "reports", label: "التقارير و KPI", icon: "▥" },
  { id: "integrations", label: "التكاملات", icon: "⚙" },
];

const TITLES: Record<Section, [string, string]> = {
  dashboard: ["مركز العمليات", "مؤشرات تشغيلية مباشرة من النظام"],
  whatsapp: ["صندوق واتساب", "إدارة المحادثات والردود والإسناد من مكان واحد"],
  automation: ["مسارات الرد الآلي", "بناء الأسئلة والتفرعات والإسناد بدون برمجة"],
  campaigns: ["الحملات", "حملات مجدولة للعملاء الموافقين مع قياس التسليم والقراءة"],
  support: ["خدمة العملاء", "التذاكر ومستوى الخدمة ورضا العملاء"],
  sales: ["المبيعات", "الفرص والمتابعة والتحويل إلى طلب مدفوع"],
  sales_hub: ["المبيعات والفرص", "من محادثة واتساب إلى فرصة قابلة للقياس والتحليل"],
  quotes_orders: ["العروض والطلبات", "التسعير والخصومات والضريبة والتحويل إلى طلب وفاتورة"],
  payments_finance: ["التحصيل والموافقات", "روابط الدفع والمتأخرات وموافقات الخصم والاسترداد"],
  integration_center: ["مركز التكاملات", "بوابات الدفع وواتساب وواجهات API لكل شركة"],
  marketing: ["التسويق والجمهور", "حملات واتساب للعملاء الموافقين فقط"],
  business: ["تطوير الأعمال", "الشركاء والإحالات وفرص النمو"],
  crm: ["CRM والعملاء", "سجل العميل الموحد والرحلة الكاملة"],
  experience: ["تجربة العميل", "الرضا والرحلة ونقاط التحسين"],
  bookings: ["الحجوزات", "متابعة التنفيذ والمواعيد وحالة الدفع"],
  products: ["المنتجات والخدمات", "إدارة عمرة البدل والخدمات الإضافية"],
  companies: ["الشركات", "كل شركة بموظفيها وأدوارها وقنوات واتساب الخاصة بها"],
  organization: ["الأقسام والفروع", "إدارة هيكل كل شركة والقائمة الجانبية"],
  team: ["الفريق والصلاحيات", "الموظفون والأدوار وحالة الوصول"],
  files: ["مركز الملفات", "رفع وتنزيل وأرشفة الملفات حسب الشركة والفرع والقسم"],
  knowledge: ["المعرفة والفتاوى", "المحتوى التشغيلي وحالة الاعتماد"],
  assistant: ["إعدادات المساعد", "النبرة وحدود الإجابة والتحويل الآمن للموظف"],
  whatsappNumbers: [
    "أرقام واتساب",
    "إدارة أرقام الأقسام وحالة الربط دون كشف المفاتيح",
  ],
  reports: ["التقارير ومؤشرات الأداء", "بيانات حقيقية قابلة للتصفية والتصدير"],
  integrations: [
    "مركز التكاملات",
    "سلامة اتصال واتساب والدفع والذكاء الاصطناعي",
  ],
  alerts: ["التنبيهات والرقابة", "متابعة التأخير والقنوات المتوقفة والإجراءات المسجلة"],
  security: ["الحماية والنسخ الاحتياطي", "نسخ مشفرة وصلاحيات دقيقة ومصادقة ثنائية"],
};

const SECTION_PERMISSION: Record<Section, string> = {
  dashboard: "dashboard:read",
  whatsapp: "messages:read",
  automation: "automation:manage",
  campaigns: "campaigns:manage",
  support: "tickets:read",
  sales: "leads:read",
  sales_hub: "sales:manage",
  quotes_orders: "sales:manage",
  payments_finance: "finance:manage",
  integration_center: "integrations:manage",
  marketing: "marketing:read",
  business: "leads:read",
  crm: "customers:read",
  experience: "csat:read",
  bookings: "bookings:read",
  products: "products:write",
  companies: "employees:manage",
  organization: "employees:manage",
  team: "employees:manage",
  files: "files:read",
  knowledge: "knowledge:read",
  assistant: "assistant:manage",
  whatsappNumbers: "integrations:manage",
  reports: "reports:read",
  integrations: "integrations:manage",
  alerts: "alerts:read",
  security: "security:manage",
};

function text(value: unknown, fallback = "—") {
  return typeof value === "string" && value
    ? value
    : typeof value === "number"
      ? String(value)
      : fallback;
}
function number(value: unknown) {
  return typeof value === "number" ? value.toLocaleString("ar-SA") : "—";
}
function money(value: unknown, currency: unknown = "SAR") {
  return typeof value === "number"
    ? new Intl.NumberFormat("ar-SA", {
        style: "currency",
        currency: text(currency, "SAR"),
      }).format(value / 100)
    : "—";
}
function date(value: unknown) {
  if (!value) return "—";
  const d = new Date(value as string | number);
  return Number.isNaN(d.valueOf())
    ? text(value)
    : d.toLocaleString("ar-SA", { dateStyle: "medium", timeStyle: "short" });
}
function list(data: JsonRow | null, ...keys: string[]): JsonRow[] {
  for (const key of keys) {
    const v = data?.[key];
    if (Array.isArray(v)) return v as JsonRow[];
  }
  return [];
}

async function api(path: string, init?: RequestInit): Promise<JsonRow> {
  const isForm = init?.body instanceof FormData;
  const response = await fetch(path, {
    ...init,
    headers: {
      ...(init?.body && !isForm ? { "Content-Type": "application/json" } : {}),
      ...(init?.headers || {}),
    },
    cache: "no-store",
  });
  let body: JsonRow;
  try {
    body = (await response.json()) as JsonRow;
  } catch {
    body = { ok: false, error: "استجابة غير صالحة من الخادم" };
  }
  if (!response.ok || body.ok === false)
    throw new Error(text(body.error || body.message, `تعذر إكمال الطلب (${response.status})`));
  return body;
}

function Status({ value }: { value: unknown }) {
  const raw = text(value, "غير محدد");
  const positive = [
    "active",
    "open",
    "paid",
    "completed",
    "resolved",
    "configured",
    "healthy",
    "sent",
    "delivered",
    "read",
    "human",
  ].includes(raw.toLowerCase());
  const warning = [
    "pending",
    "awaiting_payment",
    "waiting_agent",
    "draft",
    "processing",
    "bot",
  ].includes(raw.toLowerCase());
  return (
    <span
      className={`adm-status ${positive ? "is-good" : warning ? "is-warn" : "is-muted"}`}
    >
      <i />
      {raw.replaceAll("_", " ")}
    </span>
  );
}

function Loading() {
  return (
    <div className="adm-state" role="status">
      <span className="adm-spinner" />
      <b>جارٍ تحميل البيانات الحقيقية…</b>
    </div>
  );
}
function Empty({ label = "لا توجد بيانات حتى الآن" }: { label?: string }) {
  return (
    <div className="adm-state">
      <span className="adm-empty-icon">◇</span>
      <b>{label}</b>
      <small>ستظهر هنا فور تسجيلها في النظام.</small>
    </div>
  );
}
function Failure({ message, retry }: { message: string; retry: () => void }) {
  return (
    <div className="adm-state adm-error" role="alert">
      <b>تعذر تحميل البيانات</b>
      <small>{message}</small>
      <button onClick={retry}>إعادة المحاولة</button>
    </div>
  );
}

function DataPanel({
  endpoint,
  keys,
  children,
  empty,
}: {
  endpoint: string;
  keys: string[];
  children: (
    rows: JsonRow[],
    raw: JsonRow,
    reload: () => void,
  ) => React.ReactNode;
  empty?: string;
}) {
  const [data, setData] = useState<JsonRow | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      setData(await api(endpoint));
    } catch (e) {
      setError(e instanceof Error ? e.message : "خطأ غير معروف");
    } finally {
      setLoading(false);
    }
  }, [endpoint]);
  useEffect(() => {
    void Promise.resolve().then(load);
  }, [load]);
  if (loading) return <Loading />;
  if (error) return <Failure message={error} retry={load} />;
  const rows = list(data, ...keys);
  if (!rows.length) return <Empty label={empty} />;
  return <>{children(rows, data || {}, load)}</>;
}

function useResource(endpoint: string) {
  const [data, setData] = useState<JsonRow | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const reload = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      setData(await api(endpoint));
    } catch (e) {
      setError(e instanceof Error ? e.message : "خطأ غير معروف");
    } finally {
      setLoading(false);
    }
  }, [endpoint]);
  useEffect(() => {
    void Promise.resolve().then(reload);
  }, [reload]);
  return { data, error, loading, reload };
}

function useOptionalResource(endpoint: string) {
  const [data, setData] = useState<JsonRow | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const reload = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const response = await fetch(endpoint, { cache: "no-store" });
      if (response.status === 404) {
        setData({ ok: true });
        return;
      }
      const body = (await response.json()) as JsonRow;
      if (!response.ok || body.ok === false)
        throw new Error(text(body.error, "تعذر تحميل البيانات"));
      setData(body);
    } catch (e) {
      setError(e instanceof Error ? e.message : "خطأ غير معروف");
    } finally {
      setLoading(false);
    }
  }, [endpoint]);
  useEffect(() => {
    void Promise.resolve().then(reload);
  }, [reload]);
  return { data, error, loading, reload };
}

export default function AdminClient({
  user,
  companyName,
  appVersion,
}: {
  user: User;
  companyName: string;
  appVersion: string;
}) {
  const [section, setSection] = useState<Section>("dashboard");
  const [menu, setMenu] = useState(false);
  const [query, setQuery] = useState("");
  const [toast, setToast] = useState("");
  const [now, setNow] = useState("");
  const [role, setRole] = useState("");
  const [permissions, setPermissions] = useState<string[]>([]);
  const navigation = useResource("/api/admin/navigation");
  useEffect(() => {
    void Promise.resolve().then(() =>
      setNow(
        new Date().toLocaleString("ar-SA", {
          dateStyle: "long",
          timeStyle: "short",
        }),
      ),
    );
  }, []);
  useEffect(() => {
    void api("/api/admin/me")
      .then((data) => {
        setRole(text(data.role, ""));
        setPermissions(
          Array.isArray(data.permissions)
            ? data.permissions.filter(
                (value): value is string => typeof value === "string",
              )
            : [],
        );
      })
      .catch(() => {
        setRole("");
        setPermissions([]);
      });
  }, []);
  useEffect(() => {
    if (!toast) return;
    const id = setTimeout(() => setToast(""), 3200);
    return () => clearTimeout(id);
  }, [toast]);
  const notify = useCallback((message: string) => setToast(message), []);
  const open = (id: Section) => {
    setSection(id);
    setMenu(false);
  };
  const configured = list(navigation.data, "navigation");
  const configuredNav = configured.length ? configured
    .filter((row) => row.isVisible !== false && NAV.some((n) => n.id === row.sectionKey))
    .map((row) => ({ id: text(row.sectionKey) as Section, label: text(row.label), icon: text(row.icon, "•") })) : NAV;
  const visibleNav = configuredNav.filter(
    (item) =>
      permissions.includes("*") ||
      permissions.includes(SECTION_PERMISSION[item.id]) ||
      item.id === "dashboard",
  );

  return (
    <div className="adm-shell" dir="rtl">
      <a className="adm-skip" href="#admin-content">
        انتقل إلى المحتوى
      </a>
      <aside
        className={`adm-sidebar ${menu ? "is-open" : ""}`}
        aria-label="التنقل الرئيسي"
      >
        <div className="adm-brand">
          <span className="adm-brandmark">W</span>
          <div>
            <b>WA2</b>
            <small>
              مركز التواصل الذكي • {companyName} • v{appVersion}
            </small>
          </div>
        </div>
        <nav>
          {visibleNav.map((item) => (
            <button
              key={item.id}
              className={section === item.id ? "is-active" : ""}
              aria-current={section === item.id ? "page" : undefined}
              onClick={() => open(item.id)}
            >
              <span>{item.icon}</span>
              {item.label}
            </button>
          ))}
        </nav>
        <div className="adm-sidebar-foot">
          <span className="adm-live">
            <i /> لوحة التشغيل متاحة
          </span>
          <small>تحقق من حالة كل تكامل في مركز التكاملات</small>
          <a
            href="/logout"
            onClick={(event) => {
              event.preventDefault();
              (
                document.getElementById("logout-form") as HTMLFormElement | null
              )?.requestSubmit();
            }}
          >
            تسجيل الخروج
          </a>
          <form
            id="logout-form"
            method="post"
            action="/logout"
            className="adm-hidden-form"
          >
            <input
              type="hidden"
              name="_token"
              value={
                (
                  document.querySelector(
                    'meta[name="csrf-token"]',
                  ) as HTMLMetaElement | null
                )?.content || ""
              }
            />
          </form>
        </div>
      </aside>
      {menu && (
        <button
          className="adm-overlay"
          aria-label="إغلاق القائمة"
          onClick={() => setMenu(false)}
        />
      )}
      <main className="adm-main" id="admin-content">
        <header className="adm-topbar">
          <button
            className="adm-menu"
            onClick={() => setMenu(true)}
            aria-label="فتح القائمة"
          >
            ☰
          </button>
          <label className="adm-search">
            <span>⌕</span>
            <input
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="ابحث في القسم الحالي…"
              aria-label="بحث"
            />
          </label>
          <div className="adm-user">
            <span>{user.name.slice(0, 1)}</span>
            <div>
              <b>{user.name}</b>
              <small>{user.email}</small>
            </div>
          </div>
        </header>
        <div className="adm-pagehead">
          <div>
            <p>{now || "—"}</p>
            <h1>{TITLES[section][0]}</h1>
            <span>{TITLES[section][1]}</span>
          </div>
          <div className="adm-trust">
            <i /> بيانات مباشرة
          </div>
        </div>
        <section className="adm-content" aria-live="polite">
          {section === "dashboard" && (
            <Dashboard go={open} permissions={permissions} />
          )}
          {section === "whatsapp" && <WhatsApp notify={notify} />}
          {section === "knowledge" && <Knowledge notify={notify} />}
          {section === "automation" && <AutomationPanel notify={notify} />}
          {section === "support" && <Support />}
          {section === "sales" && <Sales />}
          {section === "integration_center" && <IntegrationCenterPanel notify={notify} />}
          {section === "products" && <Products query={query} notify={notify} />}
          {section === "companies" && <Companies notify={notify} />}
          {section === "organization" && <Organization notify={notify} />}
          {section === "team" && <Team query={query} notify={notify} />}
          {section === "assistant" && <AssistantSettings notify={notify} />}
          {section === "whatsappNumbers" && <WhatsAppNumbers notify={notify} />}
          {section === "reports" && <Reports role={role} />}
          {section === "integrations" && <Integrations notify={notify} />}
        </section>
      </main>
      {toast && (
        <div className="adm-toast" role="status">
          ✓ {toast}
        </div>
      )}
    </div>
  );
}

function Dashboard({
  go,
  permissions,
}: {
  go: (s: Section) => void;
  permissions: string[];
}) {
  const dashboard = useResource("/api/admin/dashboard");
  const kpiResource = useResource("/api/admin/kpis");
  if (dashboard.loading || kpiResource.loading) return <Loading />;
  if (dashboard.error && kpiResource.error)
    return (
      <Failure
        message={`${dashboard.error} — ${kpiResource.error}`}
        retry={() => {
          void dashboard.reload();
          void kpiResource.reload();
        }}
      />
    );
  const raw = dashboard.data || {};
  const metricObject = (kpiResource.data?.kpis ||
    raw.metrics ||
    raw.kpis ||
    {}) as JsonRow | JsonRow[];
  const kpis: JsonRow[] = Array.isArray(metricObject)
    ? metricObject
    : Object.entries(metricObject).map(([key, value]) =>
        typeof value === "object" && value
          ? { key, ...(value as JsonRow) }
          : { key, value },
      );
  if (!kpis.length && !list(raw, "alerts", "issues").length)
    return <Empty label="لم تُحتسب مؤشرات التشغيل بعد" />;
  return (
    <>
      <div className="adm-kpis">
        {kpis.slice(0, 6).map((k, i) => {
          const key = text(k.id || k.key, String(i));
          return (
            <article key={key}>
              <span>{text(k.label || k.name, kpiLabel(key))}</span>
              <strong>
                {key.toLowerCase().includes("halalas") &&
                typeof k.value === "number"
                  ? money(k.value)
                  : typeof k.value === "number"
                    ? number(k.value)
                    : text(k.value)}
              </strong>
              <small>{text(k.note || k.change, "بيانات مباشرة")}</small>
            </article>
          );
        })}
      </div>
      <div className="adm-grid-2">
        <article className="adm-card">
          <CardTitle
            title="حالة التشغيل الآن"
            sub="التنبيهات التي تحتاج إجراء"
          />
          <Alerts rows={list(raw, "alerts", "issues")} />
        </article>
        <article className="adm-card">
          <CardTitle
            title="اختصارات الفريق"
            sub="انتقل إلى المسارات المسموحة لدورك"
          />
          <div className="adm-actions-grid">
            {(permissions.includes("*") ||
              permissions.includes("messages:read")) && (
              <button onClick={() => go("whatsapp")}>
                محادثات واتساب <b>←</b>
              </button>
            )}
            {(permissions.includes("*") ||
              permissions.includes("tickets:read")) && (
              <button onClick={() => go("support")}>
                تذاكر العملاء <b>←</b>
              </button>
            )}
            {(permissions.includes("*") ||
              permissions.includes("leads:read")) && (
              <button onClick={() => go("sales")}>
                فرص المبيعات <b>←</b>
              </button>
            )}
            {(permissions.includes("*") ||
              permissions.includes("reports:read")) && (
              <button onClick={() => go("reports")}>
                تقرير الأداء <b>←</b>
              </button>
            )}
          </div>
        </article>
      </div>
    </>
  );
}

function Alerts({ rows }: { rows: JsonRow[] }) {
  return rows.length ? (
    <div className="adm-alerts">
      {rows.map((r, i) => (
        <div key={text(r.id, String(i))}>
          <span className={text(r.severity) === "critical" ? "danger" : "warn"}>
            !
          </span>
          <div>
            <b>{text(r.title || r.message)}</b>
            <small>{text(r.detail)}</small>
          </div>
        </div>
      ))}
    </div>
  ) : (
    <Empty label="لا توجد تنبيهات تشغيلية" />
  );
}
function CardTitle({
  title,
  sub,
  action,
}: {
  title: string;
  sub?: string;
  action?: React.ReactNode;
}) {
  return (
    <div className="adm-card-title">
      <div>
        <h2>{title}</h2>
        {sub && <p>{sub}</p>}
      </div>
      {action}
    </div>
  );
}

function WhatsApp({ notify }: { notify: (s: string) => void }) {
  const [conversations, setConversations] = useState<JsonRow[]>([]);
  const [selected, setSelected] = useState<JsonRow | null>(null);
  const [messages, setMessages] = useState<JsonRow[]>([]);
  const [employees, setEmployees] = useState<JsonRow[]>([]);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [draft, setDraft] = useState("");
  const [attachment, setAttachment] = useState<File | null>(null);
  const [sending, setSending] = useState(false);
  const [companies, setCompanies] = useState<JsonRow[]>([]);
  const [companyFilter, setCompanyFilter] = useState("");
  const load = useCallback(async (silent = false) => {
    if (!silent) setLoading(true);
    setError("");
    try {
      const companyQuery = companyFilter ? `&companyId=${encodeURIComponent(companyFilter)}` : "";
      const [c, e, comp] = await Promise.all([
        api(`/api/admin/conversations?channel=whatsapp${companyQuery}`),
        api("/api/admin/assignees"),
        api("/api/admin/companies"),
      ]);
      const rows = list(c, "conversations");
      setConversations(rows);
      setEmployees(list(e, "employees", "assignees"));
      setCompanies(list(comp, "companies"));
      setSelected((old) =>
        old
          ? rows.find((r) => r.id === old.id) || rows[0] || null
          : rows[0] || null,
      );
    } catch (e) {
      setError(e instanceof Error ? e.message : "تعذر التحميل");
    } finally {
      if (!silent) setLoading(false);
    }
  }, []);
  const loadMessages = useCallback(async (id: unknown) => {
    if (!id) return;
    try {
      const r = await api(
        `/api/admin/conversations/${encodeURIComponent(text(id))}/messages`,
      );
      setMessages(list(r, "messages"));
    } catch (e) {
      setMessages([]);
      setError(e instanceof Error ? e.message : "تعذر تحميل الرسائل");
    }
  }, []);
  useEffect(() => {
    void Promise.resolve().then(() => load());
    const timer = window.setInterval(() => {
      void load(true);
    }, 15000);
    return () => window.clearInterval(timer);
  }, [load, companyFilter]);
  useEffect(() => {
    if (!selected?.id) return;
    void Promise.resolve().then(() => loadMessages(selected.id));
    const timer = window.setInterval(() => {
      void loadMessages(selected.id);
    }, 15000);
    return () => window.clearInterval(timer);
  }, [selected?.id, loadMessages]);
  async function mutate(body: JsonRow) {
    if (!selected?.id) return;
    try {
      await api(`/api/admin/conversations/${text(selected.id)}`, {
        method: "PATCH",
        body: JSON.stringify(body),
      });
      notify("تم تحديث المحادثة");
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : "تعذر التحديث");
    }
  }
  async function reply(e: FormEvent) {
    e.preventDefault();
    if ((!draft.trim() && !attachment) || !selected?.id) return;
    setSending(true);
    try {
      const payload = new FormData();
      if (draft.trim()) { payload.append("message", draft.trim()); payload.append("body", draft.trim()); }
      if (attachment) payload.append("attachment", attachment);
      const result = await api(`/api/admin/conversations/${text(selected.id)}/messages`, {
        method: "POST",
        body: payload,
      });
      setDraft("");
      setAttachment(null);
      if (result.conversation && typeof result.conversation === "object") {
        setSelected(result.conversation as JsonRow);
      } else {
        setSelected((old) => old ? { ...old, mode: "human" } : old);
      }
      notify("تم الإرسال يدويًا وإيقاف المساعد الآلي لهذه المحادثة");
      await loadMessages(selected.id);
    } catch (e) {
      setError(e instanceof Error ? e.message : "تعذر الإرسال");
    } finally {
      setSending(false);
    }
  }
  if (loading) return <Loading />;
  if (error && !conversations.length)
    return <Failure message={error} retry={load} />;
  if (!conversations.length)
    return (
      <article className="adm-card">
        <CardTitle
          title="صندوق واتساب"
          sub="تظهر المحادثة هنا فور وصول أول رسالة واردة"
        />
        <Empty label="لا توجد محادثات واتساب حتى الآن" />
        <button className="adm-btn primary" onClick={() => void load()}>
          تحديث المحادثات
        </button>
      </article>
    );
  return (
    <div className="adm-inbox">
      <aside className="adm-thread-list">
        <CardTitle
          title="المحادثات"
          sub={`${conversations.length} محادثة حقيقية`}
          action={
            <div style={{ display: "flex", gap: 8, alignItems: "center", flexWrap: "wrap" }}>
              <select
                aria-label="فلترة حسب الشركة"
                value={companyFilter}
                onChange={(e) => setCompanyFilter(e.target.value)}
                style={{ maxWidth: 180, minWidth: 140, fontSize: 13 }}
              >
                <option value="">كل الشركات</option>
                {companies.map((co) => (
                  <option key={text(co.id)} value={text(co.id)} disabled={!Number(co.whatsappAccountsCount)}>
                    {text(co.name)}{Number(co.whatsappAccountsCount) ? "" : " (لا يوجد ربط)"}
                  </option>
                ))}
              </select>
              <button className="adm-btn" onClick={() => void load()}>
                تحديث
              </button>
            </div>
          }
        />
        {conversations.map((c) => (
          <button
            className={selected?.id === c.id ? "is-active" : ""}
            key={text(c.id)}
            onClick={() => setSelected(c)}
          >
            <span className="avatar">
              {text(c.customerName, "ع").slice(0, 1)}
            </span>
            <div>
              <b>{text(c.customerName, "عميل واتساب")}</b>
              <small>{text(c.customerPhone)}</small>
            </div>
            <Status value={c.status} />
          </button>
        ))}
      </aside>
      <article className="adm-chat">
        <div className="adm-chat-head">
          <div>
            <b>{text(selected?.customerName, "عميل واتساب")}</b>
            <small>{text(selected?.customerPhone)}</small>
          </div>
          <div className="adm-chat-controls">
            <select
              aria-label="إسناد الموظف"
              value={text(selected?.assignedEmployeeId, "")}
              onChange={(e) =>
                void mutate({ assignedEmployeeId: e.target.value || null })
              }
            >
              <option value="">غير مسند</option>
              {employees.map((x) => (
                <option key={text(x.id)} value={text(x.id)}>
                  {text(x.name)}
                </option>
              ))}
            </select>
            <select
              aria-label="وضع المحادثة"
              value={text(selected?.mode, "human")}
              onChange={(e) => void mutate({ mode: e.target.value })}
            >
              <option value="human">موظف</option>
              <option value="waiting_agent">بانتظار موظف</option>
              <option value="bot">مساعد آلي</option>
            </select>
            <select
              aria-label="حالة المحادثة"
              value={text(selected?.status, "open")}
              onChange={(e) => void mutate({ status: e.target.value })}
            >
              <option value="open">مفتوحة</option>
              <option value="pending">معلقة</option>
              <option value="resolved">محلولة</option>
              <option value="closed">مغلقة</option>
            </select>
          </div>
        </div>
        {error && (
          <div className="adm-inline-error">
            {error}
            <button onClick={() => setError("")}>×</button>
          </div>
        )}
        <div className="adm-messages">
          {messages.length ? (
            messages.map((m) => (
              <div
                key={text(m.id)}
                className={`adm-message ${text(m.direction) === "outbound" ? "out" : "in"}`}
              >
                {text(m.mediaType, "") === "image" || text(m.mediaType, "") === "sticker" ? <img className={`adm-message-media ${text(m.mediaType, "") === "sticker" ? "is-sticker" : ""}`} src={text(m.mediaUrl)} alt={text(m.mediaName, "صورة واتساب")} loading="lazy" /> : null}
                {text(m.mediaType, "") === "audio" ? <audio className="adm-message-audio" src={text(m.mediaUrl)} controls preload="metadata" /> : null}
                {text(m.mediaType, "") === "video" ? <video className="adm-message-media" src={text(m.mediaUrl)} controls preload="metadata" /> : null}
                {text(m.mediaType, "") === "document" ? <a className="adm-media-download" href={text(m.mediaUrl)} target="_blank" rel="noreferrer">تنزيل {text(m.mediaName, "الملف")}</a> : null}
                {text(m.mediaType, "") === "location" && m.location && typeof m.location === "object" ? <a className="adm-location-card" href={text((m.location as JsonRow).mapUrl)} target="_blank" rel="noreferrer"><span>⌖</span><div><b>{text(m.mediaName, "موقع واتساب")}</b><small>{number((m.location as JsonRow).latitude)}، {number((m.location as JsonRow).longitude)}</small></div><i>فتح في خرائط Google</i></a> : null}
                {text(m.body || m.message, "") && !/^\[(صورة|رسالة صوتية|فيديو|ملف|ملصق|موقع)\]$/.test(text(m.body || m.message, "")) ? <p>{text(m.body || m.message)}</p> : null}
                <small>
                  {date(m.createdAt)} · {text(m.deliveryStatus || m.status)}
                </small>
              </div>
            ))
          ) : (
            <Empty label="لا توجد رسائل في المحادثة" />
          )}
        </div>
        <form className="adm-reply" onSubmit={reply}>
          <>
            <div className="adm-window-note is-open">الإرسال اليدوي مباشر عبر WaSenderAPI، ولا يتطلب قالبًا أو نافذة 24 ساعة.</div>
            <textarea
              value={draft}
              onChange={(e) => setDraft(e.target.value)}
              maxLength={4000}
              placeholder="اكتب ردًا معتمدًا…"
              aria-label="نص الرد"
            />
            <label className="adm-attachment">
              <span>إرفاق صورة، صوت، فيديو، PDF أو ملصق WebP</span>
              <input type="file" accept="image/jpeg,image/png,image/webp,audio/*,video/mp4,application/pdf" onChange={(e) => setAttachment(e.target.files?.[0] || null)} />
              {attachment && <small>{attachment.name}</small>}
            </label>
          </>
          <button disabled={sending || (!draft.trim() && !attachment)}>
            {sending ? "جارٍ الإرسال…" : "إرسال"}
          </button>
          <small>سيُحوّل وضع المحادثة تلقائيًا إلى «موظف» عند الإرسال.</small>
        </form>
      </article>
    </div>
  );
}

function Support() {
  const [status, setStatus] = useState("all");
  const [open, setOpen] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <div className="committee-stack">
      <div className="adm-toolbar">
        <label>
          حالة التذاكر
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="all">الكل</option>
            <option value="open">مفتوحة</option>
            <option value="pending">معلقة</option>
            <option value="resolved">محلولة</option>
            <option value="closed">مغلقة</option>
          </select>
        </label>
        <button
          className="adm-primary"
          onClick={() => setOpen((value) => !value)}
        >
          + تذكرة جديدة
        </button>
      </div>
      {open && (
        <TicketForm
          done={() => {
            setOpen(false);
            setVersion((value) => value + 1);
          }}
        />
      )}
      <div className="adm-grid-2">
        <article className="adm-card">
          <CardTitle
            title="لوحة تذاكر العملاء"
            sub="فلترة الحالات ومتابعة الأولوية والتصعيد"
          />
          <DataPanel
            key={version}
            endpoint="/api/admin/tickets"
            keys={["tickets"]}
            empty="لا توجد تذاكر"
          >
            {(rows) => {
              const filtered =
                status === "all"
                  ? rows
                  : rows.filter((row) => row.status === status);
              return filtered.length ? (
                <Table
                  rowsKey="tickets"
                  rows={filtered}
                  columns={[
                    ["reference", "المرجع"],
                    ["subject", "الموضوع"],
                    ["category", "التصنيف"],
                    ["priority", "الأولوية"],
                    ["status", "الحالة"],
                  ]}
                />
              ) : (
                <Empty label="لا توجد تذاكر بهذه الحالة" />
              );
            }}
          </DataPanel>
        </article>
        <article className="adm-card">
          <CardTitle
            title="رضا العملاء CSAT"
            sub="تقييمات فعلية بعد إغلاق الخدمة"
          />
          <DataPanel
            endpoint="/api/admin/csat"
            keys={["responses"]}
            empty="لم تصل تقييمات بعد"
          >
            {(rows, raw) => (
              <>
                <div className="adm-big-score">
                  <strong>
                    {typeof (raw.summary as JsonRow)?.average === "number"
                      ? `${Number((raw.summary as JsonRow).average).toFixed(1)}/5`
                      : "—"}
                  </strong>
                  <span>
                    متوسط الرضا من {number((raw.summary as JsonRow)?.responses)}{" "}
                    تقييم
                  </span>
                </div>
                <SimpleRows rows={rows} />
              </>
            )}
          </DataPanel>
        </article>
      </div>
    </div>
  );
}

function TicketForm({ done }: { done: () => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await api("/api/admin/tickets", {
        method: "POST",
        body: JSON.stringify(Object.fromEntries(form)),
      });
      done();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر إنشاء التذكرة");
    } finally {
      setBusy(false);
    }
  }
  return (
    <form className="adm-form" onSubmit={submit}>
      <label>
        الموضوع
        <input name="subject" required maxLength={200} />
      </label>
      <label>
        التصنيف
        <select name="category">
          <option value="general">عام</option>
          <option value="payment">الدفع</option>
          <option value="booking">الحجز</option>
          <option value="certificate">الشهادة</option>
          <option value="complaint">شكوى</option>
        </select>
      </label>
      <label>
        الأولوية
        <select name="priority">
          <option value="normal">عادية</option>
          <option value="high">عالية</option>
          <option value="urgent">عاجلة</option>
        </select>
      </label>
      <label className="wide">
        الوصف
        <textarea name="description" required maxLength={4000} />
      </label>
      {error && <p className="form-error">{error}</p>}
      <button className="adm-primary" disabled={busy}>
        {busy ? "جارٍ الإنشاء…" : "إنشاء التذكرة"}
      </button>
    </form>
  );
}

function Sales() {
  const [stage, setStage] = useState("all");
  const [open, setOpen] = useState(false);
  const [version, setVersion] = useState(0);
  const [error, setError] = useState("");
  async function changeStage(id: unknown, next: string) {
    try {
      await api(`/api/admin/leads/${encodeURIComponent(text(id))}`, {
        method: "PATCH",
        body: JSON.stringify({ stage: next }),
      });
      setVersion((value) => value + 1);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر تحديث الفرصة");
    }
  }
  return (
    <div className="committee-stack">
      <div className="adm-toolbar">
        <label>
          مرحلة البيع
          <select value={stage} onChange={(e) => setStage(e.target.value)}>
            <option value="all">كل المراحل</option>
            <option value="new">جديدة</option>
            <option value="qualified">مؤهلة</option>
            <option value="proposal">عرض سعر</option>
            <option value="payment">بانتظار الدفع</option>
            <option value="won">ناجحة</option>
            <option value="lost">مفقودة</option>
          </select>
        </label>
        <button
          className="adm-primary"
          onClick={() => setOpen((value) => !value)}
        >
          + فرصة جديدة
        </button>
      </div>
      {error && (
        <div className="adm-inline-error">
          {error}
          <button onClick={() => setError("")}>×</button>
        </div>
      )}
      {open && (
        <LeadForm
          done={() => {
            setOpen(false);
            setVersion((value) => value + 1);
          }}
        />
      )}
      <article className="adm-card">
        <CardTitle
          title="لوحة مسار فرص المبيعات"
          sub="تغيير المرحلة ومتابعة القيمة والإجراء التالي مباشرة"
        />
        <DataPanel
          key={version}
          endpoint="/api/admin/leads"
          keys={["leads"]}
          empty="لا توجد فرص مبيعات"
        >
          {(rows) => {
            const filtered =
              stage === "all"
                ? rows
                : rows.filter((row) => row.stage === stage);
            return filtered.length ? (
              <div className="adm-table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>الفرصة</th>
                      <th>المصدر</th>
                      <th>القيمة</th>
                      <th>الإجراء التالي</th>
                      <th>المرحلة</th>
                    </tr>
                  </thead>
                  <tbody>
                    {filtered.map((row, index) => (
                      <tr key={text(row.id, String(index))}>
                        <td>{text(row.title)}</td>
                        <td>{text(row.source)}</td>
                        <td>{money(row.expectedValueHalalas)}</td>
                        <td>{text(row.nextAction)}</td>
                        <td>
                          <select
                            className="inline-select"
                            value={text(row.stage, "new")}
                            onChange={(e) =>
                              void changeStage(row.id, e.target.value)
                            }
                          >
                            <option value="new">جديدة</option>
                            <option value="qualified">مؤهلة</option>
                            <option value="proposal">عرض سعر</option>
                            <option value="payment">بانتظار الدفع</option>
                            <option value="won">ناجحة</option>
                            <option value="lost">مفقودة</option>
                          </select>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            ) : (
              <Empty label="لا توجد فرص في هذه المرحلة" />
            );
          }}
        </DataPanel>
      </article>
    </div>
  );
}

function LeadForm({ done }: { done: () => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await api("/api/admin/leads", {
        method: "POST",
        body: JSON.stringify({
          title: form.get("title"),
          source: form.get("source"),
          stage: form.get("stage"),
          expectedValueHalalas: Math.round(Number(form.get("value")) * 100),
          nextAction: form.get("nextAction"),
        }),
      });
      done();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر إنشاء الفرصة");
    } finally {
      setBusy(false);
    }
  }
  return (
    <form className="adm-form" onSubmit={submit}>
      <label>
        اسم الفرصة
        <input name="title" required maxLength={200} />
      </label>
      <label>
        المصدر
        <select name="source">
          <option value="whatsapp">واتساب</option>
          <option value="website">الموقع</option>
          <option value="referral">إحالة</option>
          <option value="campaign">حملة</option>
        </select>
      </label>
      <label>
        المرحلة
        <select name="stage">
          <option value="new">جديدة</option>
          <option value="qualified">مؤهلة</option>
          <option value="proposal">عرض سعر</option>
        </select>
      </label>
      <label>
        القيمة المتوقعة بالريال
        <input name="value" type="number" min="0" step="0.01" />
      </label>
      <label className="wide">
        الإجراء التالي
        <input name="nextAction" maxLength={500} />
      </label>
      {error && <p className="form-error">{error}</p>}
      <button className="adm-primary" disabled={busy}>
        {busy ? "جارٍ الإنشاء…" : "إنشاء الفرصة"}
      </button>
    </form>
  );
}

function Marketing({ notify }: { notify: (message: string) => void }) {
  const resource = useResource("/api/admin/marketing/audience");
  const [selected, setSelected] = useState<string[]>([]);
  const [campaignName, setCampaignName] = useState("");
  const [templateName, setTemplateName] = useState("");
  const [accountId, setAccountId] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  if (resource.loading) return <Loading />;
  if (resource.error)
    return <Failure message={resource.error} retry={resource.reload} />;
  const audience = list(resource.data, "audience");
  const channels = list(resource.data, "channels");
  const summary = (resource.data?.summary || {}) as JsonRow;
  const selectedRows = audience.filter((row) =>
    selected.includes(text(row.id)),
  );
  function toggle(id: string) {
    setSelected((current) =>
      current.includes(id)
        ? current.filter((value) => value !== id)
        : [...current, id],
    );
  }
  async function sendCampaign() {
    if (
      !campaignName.trim() ||
      !templateName.trim() ||
      !accountId ||
      !selectedRows.length
    )
      return;
    setBusy(true);
    setError("");
    let sent = 0;
    try {
      for (const row of selectedRows) {
        await api("/api/whatsapp/send", {
          method: "POST",
          body: JSON.stringify({
            to: row.phone,
            purpose: "marketing",
            campaignName,
            templateName,
            templateParameters: [text(row.name)],
            whatsappAccountId: accountId,
          }),
        });
        sent += 1;
      }
      setSelected([]);
      notify(`تمت جدولة الحملة لـ ${sent} عميل موافق`);
      await resource.reload();
    } catch (cause) {
      setError(
        `${cause instanceof Error ? cause.message : "تعذر جدولة الحملة"} — تم جدولة ${sent} قبل التوقف`,
      );
    } finally {
      setBusy(false);
    }
  }
  return (
    <div className="committee-stack">
      <div className="adm-kpis">
        <article>
          <span>إجمالي العملاء</span>
          <strong>{number(summary.total)}</strong>
          <small>كل السجلات</small>
        </article>
        <article>
          <span>الموافقون والمؤهلون</span>
          <strong>{number(summary.eligible)}</strong>
          <small>يمكن استهدافهم تسويقيًا</small>
        </article>
        <article>
          <span>إلغاء الاشتراك</span>
          <strong>{number(summary.optedOut)}</strong>
          <small>محجوبون تلقائيًا</small>
        </article>
        <article>
          <span>رسائل أرسلت</span>
          <strong>{number(summary.sent)}</strong>
          <small>من حملات واتساب</small>
        </article>
      </div>
      <div className="marketing-policy">
        <b>ضابط إلزامي</b>
        <span>
          لا تظهر هنا إلا أرقام العملاء ذوي الموافقة التسويقية الفعالة. الإرسال
          يتطلب قالب Meta معتمدًا، ويُعاد فحص الموافقة لحظة الإرسال.
        </span>
      </div>
      {error && (
        <div className="adm-inline-error">
          {error}
          <button onClick={() => setError("")}>×</button>
        </div>
      )}
      <div className="adm-grid-2 marketing-layout">
        <article className="adm-card">
          <CardTitle
            title="الجمهور المسموح"
            sub={`${audience.length} عميل موافق`}
            action={
              audience.length ? (
                <button
                  className="adm-secondary"
                  onClick={() =>
                    setSelected(
                      selected.length === audience.length
                        ? []
                        : audience.map((row) => text(row.id)),
                    )
                  }
                >
                  {selected.length === audience.length
                    ? "إلغاء التحديد"
                    : "تحديد الكل"}
                </button>
              ) : null
            }
          />
          {audience.length ? (
            <div className="audience-list">
              {audience.map((row) => {
                const id = text(row.id);
                return (
                  <label key={id}>
                    <input
                      type="checkbox"
                      checked={selected.includes(id)}
                      onChange={() => toggle(id)}
                    />
                    <span>
                      <b>{text(row.name)}</b>
                      <small dir="ltr">{text(row.phone)}</small>
                    </span>
                    <i>{text(row.source, "مباشر")}</i>
                  </label>
                );
              })}
            </div>
          ) : (
            <Empty label="لا يوجد عملاء وافقوا على التسويق" />
          )}
        </article>
        <article className="adm-card campaign-composer">
          <CardTitle
            title="إنشاء حملة واتساب"
            sub="لن تُرسل إلا للجمهور المحدد والموافق"
          />
          <label>
            اسم الحملة
            <input
              value={campaignName}
              onChange={(e) => setCampaignName(e.target.value)}
              maxLength={160}
              placeholder="متابعة المهتمين - يوليو"
            />
          </label>
          <label>
            قالب Meta المعتمد
            <input
              value={templateName}
              onChange={(e) => setTemplateName(e.target.value)}
              dir="ltr"
              placeholder="approved_campaign_template"
            />
          </label>
          <label>
            رقم واتساب المرسل
            <select
              value={accountId}
              onChange={(e) => setAccountId(e.target.value)}
            >
              <option value="">اختر الرقم</option>
              {channels.map((channel) => (
                <option key={text(channel.id)} value={text(channel.id)}>
                  {text(channel.name)} — {text(channel.phoneNumber)}
                </option>
              ))}
            </select>
          </label>
          <div className="campaign-summary">
            <span>المحددون</span>
            <strong>{selectedRows.length}</strong>
            <small>سيصل الاسم كمتغير أول للقالب</small>
          </div>
          <button
            className="adm-primary"
            disabled={
              busy ||
              !campaignName.trim() ||
              !templateName.trim() ||
              !accountId ||
              !selectedRows.length
            }
            onClick={() => void sendCampaign()}
          >
            {busy ? "جارٍ الجدولة…" : `جدولة الحملة (${selectedRows.length})`}
          </button>
          {!channels.length && (
            <p className="form-error">
              لا يوجد رقم واتساب نشط. فعّل رقمًا من قسم «أرقام واتساب» أولًا.
            </p>
          )}
        </article>
      </div>
    </div>
  );
}

function BusinessDevelopment() {
  const partners = useOptionalResource("/api/admin/partners");
  const referrals = useOptionalResource("/api/admin/referrals");
  if (partners.loading || referrals.loading) return <Loading />;
  if (partners.error || referrals.error)
    return (
      <Failure
        message={partners.error || referrals.error}
        retry={() => {
          void partners.reload();
          void referrals.reload();
        }}
      />
    );
  const partnerRows = list(partners.data, "partners");
  const referralRows = list(referrals.data, "referrals");
  return (
    <div className="adm-grid-2">
      <article className="adm-card">
        <CardTitle title="الشركاء" sub="العقود والحالة والاتفاقيات" />
        {partnerRows.length ? (
          <Table
            rowsKey="partners"
            rows={partnerRows}
            columns={[
              ["name", "الشريك"],
              ["type", "النوع"],
              ["status", "الحالة"],
              ["contractEndsAt", "نهاية الاتفاقية"],
            ]}
          />
        ) : (
          <Empty label="وحدة الشركاء غير مفعلة أو لا توجد بيانات" />
        )}
      </article>
      <article className="adm-card">
        <CardTitle title="الإحالات" sub="رموز الإحالة ونتائج التحويل" />
        {referralRows.length ? (
          <Table
            rowsKey="referrals"
            rows={referralRows}
            columns={[
              ["referralCode", "رمز الإحالة"],
              ["partnerId", "الشريك"],
              ["status", "الحالة"],
              ["commissionHalalas", "العمولة"],
              ["createdAt", "التاريخ"],
            ]}
            moneyKeys={["commissionHalalas"]}
          />
        ) : (
          <Empty label="وحدة الإحالات غير مفعلة أو لا توجد بيانات" />
        )}
      </article>
    </div>
  );
}

function CustomerExperience() {
  const kpis = useResource("/api/admin/kpis");
  const csat = useResource("/api/admin/csat");
  const tickets = useResource("/api/admin/tickets");
  if (kpis.loading || csat.loading || tickets.loading) return <Loading />;
  if (kpis.error || csat.error || tickets.error)
    return (
      <Failure
        message={kpis.error || csat.error || tickets.error}
        retry={() => {
          void kpis.reload();
          void csat.reload();
          void tickets.reload();
        }}
      />
    );
  const metrics = Object.entries((kpis.data?.kpis || {}) as JsonRow).map(
    ([key, value]) => ({ key, value }),
  );
  const responses = list(csat.data, "responses");
  const ticketRows = list(tickets.data, "tickets");
  return (
    <>
      <div className="adm-kpis">
        {metrics.map((k) => (
          <article key={text(k.key)}>
            <span>{kpiLabel(text(k.key))}</span>
            <strong>
              {typeof k.value === "number" ? number(k.value) : text(k.value)}
            </strong>
            <small>محسوب من بيانات الرحلة</small>
          </article>
        ))}
      </div>
      <div className="adm-grid-2">
        <article className="adm-card">
          <CardTitle title="صوت العميل" sub="أحدث تقييمات الرضا" />
          {responses.length ? (
            <SimpleRows rows={responses} />
          ) : (
            <Empty label="لم تصل تقييمات بعد" />
          )}
        </article>
        <article className="adm-card">
          <CardTitle title="نقاط التعثر" sub="تذاكر مفتوحة خلال الرحلة" />
          {ticketRows.length ? (
            <Table
              rowsKey="tickets"
              rows={ticketRows.filter(
                (x) => !["resolved", "closed"].includes(text(x.status)),
              )}
              columns={[
                ["reference", "المرجع"],
                ["subject", "الموضوع"],
                ["priority", "الأولوية"],
                ["status", "الحالة"],
              ]}
            />
          ) : (
            <Empty label="لا توجد نقاط تعثر مسجلة" />
          )}
        </article>
      </div>
    </>
  );
}

function kpiLabel(key: string) {
  return (
    (
      {
        completionRate: "إتمام الطلب",
        paidConversionRate: "التحويل المدفوع",
        csatAverage: "متوسط الرضا",
        csatResponses: "عدد التقييمات",
        firstResponseSlaRate: "الرد ضمن SLA",
        whatsappFailureRate: "فشل رسائل واتساب",
        bookings: "الحجوزات",
        bookingRows: "سجلات الحجوزات",
        conversations: "المحادثات",
        leads: "الفرص",
        tickets: "التذاكر",
        openTickets: "تذاكر مفتوحة",
        resolvedTickets: "تذاكر محلولة",
        urgentTickets: "تذاكر عاجلة",
        pipelineLeads: "فرص المسار",
        pipelineValueHalalas: "قيمة المسار",
        wonLeads: "فرص ناجحة",
        lostLeads: "فرص مفقودة",
        customers: "إجمالي العملاء",
        marketingEligible: "الجمهور الموافق",
        marketingOptOut: "إلغاء التسويق",
        marketingQueued: "رسائل الحملات",
        marketingSent: "تم الإرسال",
        marketingFailed: "فشل التسويق",
        paidRevenueHalalas: "الإيراد المدفوع",
      } as Record<string, string>
    )[key] || key
  );
}

function CRM({ query }: { query: string }) {
  return (
    <article className="adm-card">
      <CardTitle title="قاعدة العملاء" sub="افتح الملف الموحد لمراجعة الرحلة" />
      <DataPanel
        endpoint="/api/admin/conversations"
        keys={["conversations"]}
        empty="لا يوجد عملاء مطابقون"
      >
        {(rows) => {
          const seen = new Set<string>();
          const customers = rows
            .filter((r) => {
              const id = text(r.customerId, "");
              if (!id || seen.has(id)) return false;
              seen.add(id);
              return (
                !query ||
                JSON.stringify(r).toLowerCase().includes(query.toLowerCase())
              );
            })
            .map((r) => ({
              id: r.customerId,
              name: r.customerName,
              phone: r.customerPhone,
            }));
          return customers.length ? (
            <CustomerList rows={customers} />
          ) : (
            <Empty label="لا يوجد عملاء مطابقون" />
          );
        }}
      </DataPanel>
    </article>
  );
}
function CustomerList({ rows }: { rows: JsonRow[] }) {
  const [id, setId] = useState("");
  return (
    <div className="adm-customer-layout">
      <div className="adm-customer-list">
        {rows.map((r) => (
          <button
            className={id === r.id ? "is-active" : ""}
            key={text(r.id)}
            onClick={() => setId(text(r.id))}
          >
            <span className="avatar">{text(r.name, "ع").slice(0, 1)}</span>
            <div>
              <b>{text(r.name)}</b>
              <small>{text(r.phone)}</small>
            </div>
          </button>
        ))}
      </div>
      <div className="adm-customer-360">
        {id ? (
          <Customer360 id={id} />
        ) : (
          <Empty label="اختر عميلًا لفتح ملف 360°" />
        )}
      </div>
    </div>
  );
}

function Customer360({ id }: { id: string }) {
  const resource = useResource(
    `/api/admin/customers/${encodeURIComponent(id)}`,
  );
  if (resource.loading) return <Loading />;
  if (resource.error)
    return <Failure message={resource.error} retry={resource.reload} />;
  const raw = resource.data || {};
  const timeline: JsonRow[] = (
    [
      ...list(raw, "bookings").map((x) => ({
        ...x,
        title: "حجز",
        description: x.status,
      })),
      ...list(raw, "payments").map((x) => ({
        ...x,
        title: "دفعة",
        description: x.status,
      })),
      ...list(raw, "conversations").map((x) => ({
        ...x,
        title: "محادثة",
        description: x.status,
      })),
      ...list(raw, "tickets").map((x) => ({
        ...x,
        title: "تذكرة",
        description: x.subject,
      })),
    ] as JsonRow[]
  ).sort(
    (a, b) =>
      new Date(text(b.updatedAt || b.createdAt, "0")).valueOf() -
      new Date(text(a.updatedAt || a.createdAt, "0")).valueOf(),
  );
  return (
    <>
      <CardTitle
        title={text((raw.customer as JsonRow)?.name, "ملف العميل 360°")}
        sub="الحجوزات والمدفوعات والمحادثات والتذاكر"
      />
      {timeline.length ? (
        <div className="adm-timeline">
          {timeline.map((e, i) => (
            <div key={text(e.id, String(i))}>
              <i />
              <div>
                <b>{text(e.title)}</b>
                <p>{text(e.description)}</p>
                <small>{date(e.updatedAt || e.createdAt)}</small>
              </div>
            </div>
          ))}
        </div>
      ) : (
        <Empty label="لا توجد أحداث للعميل" />
      )}
    </>
  );
}

function Bookings({ query }: { query: string }) {
  const [busy, setBusy] = useState("");
  const [error, setError] = useState("");
  async function complete(id: string, reload: () => void) {
    setBusy(id);
    setError("");
    try {
      await api(`/api/admin/bookings/${encodeURIComponent(id)}/complete`, {
        method: "POST",
      });
      reload();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر إتمام الحجز");
    } finally {
      setBusy("");
    }
  }
  return (
    <article className="adm-card">
      <CardTitle
        title="سجل الحجوزات"
        sub="المواعيد وحالة التنفيذ والدفع والشهادة"
      />
      {error && (
        <div className="adm-inline-error">
          {error}
          <button onClick={() => setError("")}>×</button>
        </div>
      )}
      <DataPanel
        endpoint="/api/bookings"
        keys={["bookings"]}
        empty="لا توجد حجوزات"
      >
        {(rows, _raw, reload) => {
          const filtered = rows.filter(
            (r) =>
              !query ||
              JSON.stringify(r).toLowerCase().includes(query.toLowerCase()),
          );
          return (
            <div className="adm-table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>المرجع</th>
                    <th>المعتمر عنه</th>
                    <th>الموعد</th>
                    <th>الحالة</th>
                    <th>القيمة</th>
                    <th>الشهادة / الإجراء</th>
                  </tr>
                </thead>
                <tbody>
                  {filtered.map((r, i) => {
                    const id = text(r.id);
                    return (
                      <tr key={id || String(i)}>
                        <td>{text(r.publicReference)}</td>
                        <td>{text(r.beneficiaryName)}</td>
                        <td>{date(r.scheduledDate)}</td>
                        <td>
                          <Status value={r.status} />
                        </td>
                        <td>{money(r.amountHalalas, r.currency)}</td>
                        <td>
                          {r.certificateUrl ? (
                            <a
                              href={text(r.certificateUrl)}
                              target="_blank"
                              rel="noreferrer"
                            >
                              فتح الشهادة
                            </a>
                          ) : ["paid", "scheduled", "in_progress"].includes(
                              text(r.status),
                            ) ? (
                            <button
                              className="adm-secondary"
                              disabled={busy === id}
                              onClick={() => void complete(id, reload)}
                            >
                              {busy === id
                                ? "جارٍ الإصدار…"
                                : "إتمام وإصدار الشهادة"}
                            </button>
                          ) : (
                            "—"
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          );
        }}
      </DataPanel>
    </article>
  );
}

function Products({
  query,
  notify,
}: {
  query: string;
  notify: (s: string) => void;
}) {
  const [open, setOpen] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <article className="adm-card">
      <CardTitle
        title="كتالوج الخدمات"
        sub="الأسعار والسعة والنشر"
        action={
          <button className="adm-primary" onClick={() => setOpen(!open)}>
            + إضافة خدمة
          </button>
        }
      />
      {open && (
        <ProductForm
          done={() => {
            setOpen(false);
            setVersion((v) => v + 1);
            notify("تمت إضافة الخدمة");
          }}
        />
      )}
      <DataPanel
        key={version}
        endpoint="/api/products"
        keys={["products"]}
        empty="لا توجد منتجات منشورة"
      >
        {(rows) => (
          <Table
            rowsKey="products"
            rows={rows.filter(
              (r) =>
                !query ||
                JSON.stringify(r).toLowerCase().includes(query.toLowerCase()),
            )}
            columns={[
              ["code", "الرمز"],
              ["name", "الخدمة"],
              ["category", "التصنيف"],
              ["priceHalalas", "السعر"],
              ["costHalalas", "التكلفة"],
              ["taxRate", "الضريبة %"],
              ["dailyCapacity", "السعة اليومية"],
              ["status", "الحالة"],
            ]}
            moneyKeys={["priceHalalas", "costHalalas"]}
          />
        )}
      </DataPanel>
    </article>
  );
}
function ProductForm({ done }: { done: () => void }) {
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    setBusy(true);
    setError("");
    try {
      await api("/api/products", {
        method: "POST",
        body: JSON.stringify({
          code: form.get("code"),
          name: form.get("name"),
          category: form.get("category"),
          description: form.get("description"),
          priceHalalas: Math.round(Number(form.get("price")) * 100),
          costHalalas: Math.round(Number(form.get("cost")) * 100),
          taxRate: Number(form.get("tax")),
          isTaxInclusive: form.get("taxInclusive") === "on",
          dailyCapacity: Number(form.get("capacity")),
          currency: "SAR",
          status: "active",
        }),
      });
      done();
    } catch (e) {
      setError(e instanceof Error ? e.message : "تعذر الحفظ");
    } finally {
      setBusy(false);
    }
  }
  return (
    <form className="adm-form" onSubmit={submit}>
      <label>
        رمز الخدمة
        <input name="code" required maxLength={50} />
      </label>
      <label>
        اسم الخدمة
        <input name="name" required maxLength={120} />
      </label>
      <label>
        التصنيف
        <input name="category" defaultValue="service" />
      </label>
      <label>
        السعر بالريال
        <input name="price" type="number" min="0" step="0.01" required />
      </label>
      <label>
        السعة اليومية
        <input name="capacity" type="number" min="0" required />
      </label>
      <label>
        التكلفة بالريال
        <input name="cost" type="number" min="0" step="0.01" defaultValue="0" />
      </label>
      <label>
        نسبة الضريبة
        <input name="tax" type="number" min="0" max="100" step="0.01" defaultValue="15" />
      </label>
      <label>
        <input name="taxInclusive" type="checkbox" /> السعر شامل الضريبة
      </label>
      <label className="wide">
        الوصف
        <textarea name="description" maxLength={2000} />
      </label>
      {error && <p className="form-error">{error}</p>}
      <button className="adm-primary" disabled={busy}>
        {busy ? "جارٍ الحفظ…" : "حفظ ونشر"}
      </button>
    </form>
  );
}

function Knowledge({ notify }: { notify: (s: string) => void }) {
  const { data, error, loading, reload } = useResource("/api/admin/knowledge");
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<JsonRow | null>(null);
  const [formError, setFormError] = useState("");
  const articles = list(data, "articles");
  async function create(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    setFormError("");
    try {
      await api("/api/admin/knowledge", {
        method: "POST",
        body: JSON.stringify(Object.fromEntries(f)),
      });
      setAdding(false);
      e.currentTarget.reset();
      await reload();
      notify("تمت إضافة المقال");
    } catch (cause) {
      setFormError(cause instanceof Error ? cause.message : "تعذر إضافة المقال");
    }
  }
  async function update(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!editing) return;
    const f = new FormData(e.currentTarget);
    setFormError("");
    try {
      await api(`/api/admin/knowledge/${text(editing.id)}`, {
        method: "PATCH",
        body: JSON.stringify(Object.fromEntries(f)),
      });
      setEditing(null);
      await reload();
      notify("تم تحديث المقال");
    } catch (cause) {
      setFormError(cause instanceof Error ? cause.message : "تعذر تحديث المقال");
    }
  }
  async function setStatus(row: JsonRow, status: string) {
    setFormError("");
    try {
      await api(`/api/admin/knowledge/${text(row.id)}`, {
        method: "PATCH",
        body: JSON.stringify({ status }),
      });
      await reload();
      notify(status === "approved" ? "تم اعتماد المقال" : "تم تحديث الحالة");
    } catch (cause) {
      setFormError(cause instanceof Error ? cause.message : "تعذر تحديث الحالة");
    }
  }
  if (loading) return <Loading />;
  if (error) return <Failure message={error} retry={reload} />;
  return (
    <article className="adm-card">
      <CardTitle
        title="المعرفة والفتاوى"
        sub="الأسئلة والأجوبة المعتمدة التي يعتمد عليها المساعد الآلي بالرد"
        action={
          <button className="adm-primary" onClick={() => setAdding(!adding)}>
            + إضافة مقال
          </button>
        }
      />
      {adding && (
        <form className="adm-form" onSubmit={create}>
          <label>العنوان<input name="title" required maxLength={240} /></label>
          <label>المعرّف (slug)<input name="slug" required dir="ltr" pattern="[A-Za-z0-9_-]+" placeholder="mowaad-omra" /></label>
          <label>
            التصنيف
            <select name="category" required defaultValue="faq">
              <option value="faq">سؤال شائع</option>
              <option value="fatwa">فتوى</option>
              <option value="general">عام</option>
            </select>
          </label>
          <label className="wide">المحتوى<textarea name="content" required maxLength={50000} rows={5} /></label>
          <label className="wide">المصدر<input name="source" required maxLength={1000} placeholder="مثال: دليل السياسات الداخلي" /></label>
          {formError && <p className="form-error">{formError}</p>}
          <button className="adm-primary">حفظ المقال</button>
        </form>
      )}
      {editing && (
        <form className="adm-form" onSubmit={update}>
          <div className="wide company-edit-heading"><div><b>تعديل المقال</b><small>{text(editing.title)}</small></div><button type="button" className="adm-secondary" onClick={() => setEditing(null)}>إغلاق</button></div>
          <label>العنوان<input name="title" required maxLength={240} defaultValue={text(editing.title)} /></label>
          <label>
            التصنيف
            <select name="category" defaultValue={text(editing.category, "faq")}>
              <option value="faq">سؤال شائع</option>
              <option value="fatwa">فتوى</option>
              <option value="general">عام</option>
            </select>
          </label>
          <label className="wide">المحتوى<textarea name="content" maxLength={50000} rows={5} defaultValue={text(editing.content)} /></label>
          <label className="wide">المصدر<input name="source" maxLength={1000} defaultValue={text(editing.source)} /></label>
          {formError && <p className="form-error">{formError}</p>}
          <button className="adm-primary">حفظ التعديلات</button>
        </form>
      )}
      {articles.length ? (
        <div className="adm-table-wrap">
          <table>
            <thead><tr><th>العنوان</th><th>التصنيف</th><th>الحالة</th><th>الإصدار</th><th>الإجراءات</th></tr></thead>
            <tbody>
              {articles.map((a) => (
                <tr key={text(a.id)}>
                  <td><b>{text(a.title)}</b></td>
                  <td>{text(a.category) === "faq" ? "سؤال شائع" : text(a.category) === "fatwa" ? "فتوى" : "عام"}</td>
                  <td>
                    <span className={`company-state ${text(a.status) === "approved" ? "is-active" : "is-inactive"}`}>
                      <i />
                      {text(a.status) === "draft" ? "مسودة" : text(a.status) === "review" ? "مراجعة" : text(a.status) === "approved" ? "معتمد" : "مؤرشف"}
                    </span>
                  </td>
                  <td>{number(a.version)}</td>
                  <td>
                    <div className="company-row-actions">
                      <button className="adm-secondary" onClick={() => { setEditing(a); setAdding(false); setFormError(""); }}>تعديل</button>
                      {text(a.status) !== "approved" ? (
                        <button className="adm-secondary" onClick={() => void setStatus(a, "approved")}>اعتماد</button>
                      ) : (
                        <button className="adm-secondary" onClick={() => void setStatus(a, "archived")}>أرشفة</button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <Empty label="لا توجد مقالات معرفة بعد" />
      )}
    </article>
  );
}

function Companies({ notify }: { notify: (s: string) => void }) {
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<JsonRow | null>(null);
  const [version, setVersion] = useState(0);
  const [error, setError] = useState("");
  async function create(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    setError("");
    try {
      await api("/api/admin/companies", {
        method: "POST",
        body: JSON.stringify(Object.fromEntries(f)),
      });
      setAdding(false);
      e.currentTarget.reset();
      setVersion((v) => v + 1);
      notify("تمت إضافة الشركة");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر إضافة الشركة");
    }
  }
  async function update(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!editing) return;
    const f = new FormData(e.currentTarget);
    setError("");
    try {
      await api(`/api/admin/companies/${text(editing.id)}`, {
        method: "PATCH",
        body: JSON.stringify(Object.fromEntries(f)),
      });
      setEditing(null);
      setVersion((v) => v + 1);
      notify("تم تحديث بيانات الشركة");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر تعديل الشركة");
    }
  }
  async function toggle(row: JsonRow) {
    const next = text(row.status) === "active" ? "inactive" : "active";
    setError("");
    try {
      await api(`/api/admin/companies/${text(row.id)}`, {
        method: "PATCH",
        body: JSON.stringify({ status: next }),
      });
      setVersion((v) => v + 1);
      notify(next === "active" ? "تم تفعيل الشركة" : "تم تعطيل الشركة");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر تغيير حالة الشركة");
    }
  }
  async function remove(row: JsonRow) {
    if (!window.confirm(`هل تريد حذف «${text(row.name)}» نهائيًا؟ لن يسمح النظام بالحذف إذا كانت لها بيانات مرتبطة.`)) return;
    setError("");
    try {
      await api(`/api/admin/companies/${text(row.id)}`, { method: "DELETE" });
      if (text(editing?.id) === text(row.id)) setEditing(null);
      setVersion((v) => v + 1);
      notify("تم حذف الشركة");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "تعذر حذف الشركة");
    }
  }
  return (
    <article className="adm-card">
      <CardTitle
        title="إدارة الشركات"
        sub="فصل الموظفين والصلاحيات وقنوات واتساب بين الشركات"
        action={
          <button className="adm-primary" onClick={() => setAdding(!adding)}>
            + إضافة شركة
          </button>
        }
      />
      {adding && (
        <form className="adm-form" onSubmit={create}>
          <label>
            اسم الشركة
            <input name="name" required maxLength={180} />
          </label>
          <label>
            الرمز المختصر
            <input name="code" required dir="ltr" pattern="[A-Za-z0-9_-]+" />
          </label>
          <label>
            السجل التجاري
            <input name="commercialRegistration" dir="ltr" />
          </label>
          <label>
            الرقم الضريبي
            <input name="taxNumber" dir="ltr" />
          </label>
          {error && <p className="form-error">{error}</p>}
          <button className="adm-primary">حفظ الشركة</button>
        </form>
      )}
      {editing && (
        <form className="adm-form company-edit-form" onSubmit={update}>
          <div className="wide company-edit-heading"><div><b>تعديل الشركة</b><small>{text(editing.name)}</small></div><button type="button" className="adm-secondary" onClick={() => setEditing(null)}>إغلاق</button></div>
          <label>اسم الشركة<input name="name" required maxLength={180} defaultValue={text(editing.name)} /></label>
          <label>الرمز المختصر<input name="code" required dir="ltr" pattern="[A-Za-z0-9_-]+" defaultValue={text(editing.code)} /></label>
          <label>السجل التجاري<input name="commercialRegistration" dir="ltr" defaultValue={text(editing.commercialRegistration, "")} /></label>
          <label>الرقم الضريبي<input name="taxNumber" dir="ltr" defaultValue={text(editing.taxNumber, "")} /></label>
          <label>الحالة<select name="status" defaultValue={text(editing.status, "active")}><option value="active">نشطة</option><option value="inactive">معطلة</option></select></label>
          <button className="adm-primary">حفظ التعديلات</button>
        </form>
      )}
      {error && <p className="company-action-error">{error}</p>}
      <DataPanel
        key={version}
        endpoint="/api/admin/companies"
        keys={["companies"]}
        empty="لا توجد شركات"
      >
        {(rows) => rows.length ? <div className="adm-table-wrap"><table><thead><tr><th>الشركة</th><th>الرمز</th><th>الموظفون</th><th>قنوات واتساب</th><th>الحالة</th><th>الإجراءات</th></tr></thead><tbody>{rows.map((row) => <tr key={text(row.id)}><td><b>{text(row.name)}</b></td><td><code dir="ltr">{text(row.code)}</code></td><td>{number(row.employeesCount)}</td><td>{number(row.whatsappAccountsCount)}</td><td><span className={`company-state ${text(row.status) === "active" ? "is-active" : "is-inactive"}`}><i />{text(row.status) === "active" ? "نشطة" : "معطلة"}</span></td><td><div className="company-row-actions"><button className="adm-secondary" onClick={() => { setEditing(row); setAdding(false); setError(""); }}>تعديل</button><button className="adm-secondary" onClick={() => toggle(row)}>{text(row.status) === "active" ? "تعطيل" : "تفعيل"}</button><button className="adm-danger" onClick={() => remove(row)}>حذف</button></div></td></tr>)}</tbody></table></div> : null}
      </DataPanel>
    </article>
  );
}

function Organization({ notify }: { notify: (s: string) => void }) {
  const companies = useResource("/api/admin/companies");
  const companyRows = list(companies.data, "companies");
  const [companyId, setCompanyId] = useState("");
  const [version, setVersion] = useState(0);
  const effectiveCompany = companyId || text(companyRows[0]?.id, "");
  const organization = useResource(`/api/admin/organization?${effectiveCompany ? `companyId=${effectiveCompany}&` : ""}v=${version}`);
  const navigation = useResource(`/api/admin/navigation?${effectiveCompany ? `companyId=${effectiveCompany}&` : ""}v=${version}`);
  async function create(e: FormEvent<HTMLFormElement>, type: "branch" | "department") {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const payload = Object.fromEntries(form);
    await api(`/api/admin/${type === "branch" ? "branches" : "departments"}`, { method: "POST", body: JSON.stringify({ ...payload, companyId: effectiveCompany }) });
    e.currentTarget.reset(); setVersion((v) => v + 1); notify(type === "branch" ? "تمت إضافة الفرع" : "تمت إضافة القسم");
  }
  async function edit(path: string, row: JsonRow, kind: string) {
    const name = window.prompt(`اسم ${kind}`, text(row.name)); if (!name) return;
    await api(`/api/admin/${path}/${text(row.id)}`, { method: "PATCH", body: JSON.stringify({ name }) });
    setVersion((v) => v + 1); notify(`تم تعديل ${kind}`);
  }
  async function remove(path: string, row: JsonRow, kind: string) {
    if (!window.confirm(`تأكيد حذف ${kind}: ${text(row.name)}؟`)) return;
    await api(`/api/admin/${path}/${text(row.id)}`, { method: "DELETE" });
    setVersion((v) => v + 1); notify(`تم حذف ${kind}`);
  }
  async function updateNav(row: JsonRow, hide = false) {
    const label = hide ? text(row.label) : window.prompt("اسم العنصر في القائمة", text(row.label));
    if (!label) return;
    await api(`/api/admin/navigation/${text(row.id)}`, { method: hide ? "DELETE" : "PATCH", body: hide ? undefined : JSON.stringify({ label }) });
    setVersion((v) => v + 1); notify(hide ? "تم إخفاء العنصر" : "تم تعديل القائمة");
  }
  async function showNav(row: JsonRow) {
    await api(`/api/admin/navigation/${text(row.id)}`, { method: "PATCH", body: JSON.stringify({ isVisible: true }) });
    setVersion((v) => v + 1); notify("تم إظهار العنصر في القائمة");
  }
  const branches = list(organization.data, "branches");
  const departments = list(organization.data, "departments");
  return <div className="committee-stack">
    <article className="adm-card"><CardTitle title="اختيار الشركة" sub="كل شركة لها فروع وأقسام وقائمة جانبية مستقلة" />
      <div className="adm-toolbar"><label>الشركة<select value={effectiveCompany} onChange={(e) => setCompanyId(e.target.value)}>{companyRows.map((c) => <option key={text(c.id)} value={text(c.id)}>{text(c.name)}</option>)}</select></label></div>
    </article>
    <div className="adm-grid-2">
      <article className="adm-card"><CardTitle title="الفروع" sub="إضافة وتعديل وحذف وتعطيل الفروع" />
        <form className="adm-form compact" onSubmit={(e) => void create(e, "branch")}><label>اسم الفرع<input name="name" required /></label><label>الرمز<input name="code" required dir="ltr" /></label><label>المدينة<input name="city" /></label><button className="adm-primary">إضافة فرع</button></form>
        <ManagementTable rows={branches} columns={[["name","الفرع"],["city","المدينة"],["departmentsCount","الأقسام"],["employeesCount","الموظفون"],["status","الحالة"]]} onEdit={(r) => void edit("branches",r,"الفرع")} onDelete={(r) => void remove("branches",r,"الفرع")} />
      </article>
      <article className="adm-card"><CardTitle title="الأقسام" sub="يمكن ربط القسم بفرع أو بالشركة مباشرة" />
        <form className="adm-form compact" onSubmit={(e) => void create(e, "department")}><label>اسم القسم<input name="name" required /></label><label>الرمز<input name="code" required dir="ltr" /></label><label>الفرع<select name="branchId"><option value="">بدون فرع</option>{branches.map((b)=><option key={text(b.id)} value={text(b.id)}>{text(b.name)}</option>)}</select></label><button className="adm-primary">إضافة قسم</button></form>
        <ManagementTable rows={departments} columns={[["name","القسم"],["branchName","الفرع"],["employeesCount","الموظفون"],["status","الحالة"]]} onEdit={(r) => void edit("departments",r,"القسم")} onDelete={(r) => void remove("departments",r,"القسم")} />
      </article>
    </div>
    <article className="adm-card"><CardTitle title="تخصيص القائمة الجانبية" sub="تعديل اسم العنصر أو إخفاؤه؛ مركز العمليات محمي من الحذف" />
      <div className="nav-management">{list(navigation.data,"navigation").map((row)=><div key={text(row.id)}><span>{text(row.icon)}</span><b>{text(row.label)} {row.isVisible===false&&"(مخفي)"}</b><small>ترتيب {text(row.sortOrder)}</small><button className="adm-secondary" onClick={()=>void updateNav(row)}>تعديل</button>{row.isVisible===false?<button className="adm-primary" onClick={()=>void showNav(row)}>إظهار</button>:<button className="adm-danger" onClick={()=>void updateNav(row,true)}>إخفاء</button>}</div>)}</div>
    </article>
  </div>;
}

function Files({ notify }: { notify: (s: string) => void }) {
  const [version, setVersion] = useState(0); const [busy, setBusy] = useState(false); const [error, setError] = useState("");
  const companies=useResource("/api/admin/companies"); const companyRows=list(companies.data,"companies"); const [companyId,setCompanyId]=useState(""); const effectiveCompany=companyId||text(companyRows[0]?.id,"");
  const organization = useResource(`/api/admin/organization?${effectiveCompany?`companyId=${effectiveCompany}&`:""}v=${version}`);
  const files = useResource(`/api/admin/files?${effectiveCompany?`companyId=${effectiveCompany}&`:""}v=${version}`);
  async function upload(e: FormEvent<HTMLFormElement>) {
    e.preventDefault(); setBusy(true); setError("");
    try { await api("/api/admin/files", { method: "POST", body: new FormData(e.currentTarget) }); e.currentTarget.reset(); setVersion((v)=>v+1); notify("تم رفع الملف وحفظ بصمته الرقمية"); }
    catch (cause) { setError(cause instanceof Error ? cause.message : "تعذر رفع الملف"); } finally { setBusy(false); }
  }
  async function removeFile(row: JsonRow) { if (!window.confirm(`حذف ${text(row.originalName)}؟`)) return; await api(`/api/admin/files/${text(row.id)}`,{method:"DELETE"}); setVersion((v)=>v+1); notify("تم حذف الملف"); }
  const branches=list(organization.data,"branches"), departments=list(organization.data,"departments"), rows=list(files.data,"files");
  return <div className="committee-stack"><article className="adm-card"><CardTitle title="رفع ملف" sub="حتى 100MB؛ المستندات والصور والصوت والفيديو والملفات المضغوطة والهندسية مدعومة" />
    <form className="adm-form" onSubmit={upload} encType="multipart/form-data"><input type="hidden" name="companyId" value={effectiveCompany}/><label>الشركة<select value={effectiveCompany} onChange={(e)=>setCompanyId(e.target.value)}>{companyRows.map((c)=><option key={text(c.id)} value={text(c.id)}>{text(c.name)}</option>)}</select></label><label>عنوان الملف<input name="title" maxLength={200}/></label><label>الفرع<select name="branchId"><option value="">عام للشركة</option>{branches.map((b)=><option key={text(b.id)} value={text(b.id)}>{text(b.name)}</option>)}</select></label><label>القسم<select name="departmentId"><option value="">بدون قسم</option>{departments.map((d)=><option key={text(d.id)} value={text(d.id)}>{text(d.name)}</option>)}</select></label><label className="wide">اختيار الملف<input name="file" type="file" required /></label>{error&&<p className="form-error">{error}</p>}<button className="adm-primary" disabled={busy}>{busy?"جارٍ الرفع…":"رفع الملف"}</button></form>
  </article><article className="adm-card"><CardTitle title="الملفات المحفوظة" sub={`${rows.length.toLocaleString("ar-SA")} ملف`} />
    <div className="adm-table-wrap"><table><thead><tr><th>العنوان</th><th>الملف</th><th>النوع</th><th>الحجم</th><th>الفرع/القسم</th><th>الإجراءات</th></tr></thead><tbody>{rows.map((r)=><tr key={text(r.id)}><td>{text(r.title)}</td><td>{text(r.originalName)}</td><td>{text(r.extension).toUpperCase()}</td><td>{typeof r.sizeBytes==="number"?`${(r.sizeBytes/1024/1024).toFixed(2)} MB`:"—"}</td><td>{text(r.branchName)} / {text(r.departmentName)}</td><td><a className="adm-secondary" href={text(r.downloadUrl)}>تنزيل/تصدير</a> <button className="adm-danger" onClick={()=>void removeFile(r)}>حذف</button></td></tr>)}</tbody></table></div>
  </article></div>;
}

function ManagementTable({rows,columns,onEdit,onDelete}:{rows:JsonRow[];columns:[string,string][];onEdit:(r:JsonRow)=>void;onDelete:(r:JsonRow)=>void}) {
  return <div className="adm-table-wrap"><table><thead><tr>{columns.map(([k,l])=><th key={k}>{l}</th>)}<th>الإجراءات</th></tr></thead><tbody>{rows.map((r)=><tr key={text(r.id)}>{columns.map(([k])=><td key={k}>{k==="status"?<Status value={r[k]}/>:text(r[k])}</td>)}<td><button className="adm-secondary" onClick={()=>onEdit(r)}>تعديل</button> <button className="adm-danger" onClick={()=>onDelete(r)}>حذف</button></td></tr>)}</tbody></table></div>;
}

function Team({
  query,
  notify,
}: {
  query: string;
  notify: (s: string) => void;
}) {
  const [open, setOpen] = useState(false);
  const [version, setVersion] = useState(0);
  const companies = useResource("/api/admin/companies");
  const organization = useResource("/api/admin/organization");
  async function editEmployee(row: JsonRow) {
    const name=window.prompt("اسم الموظف",text(row.name)); if(!name)return;
    await api(`/api/admin/employees/${text(row.id)}`,{method:"PATCH",body:JSON.stringify({name})}); setVersion((v)=>v+1); notify("تم تعديل الموظف");
  }
  async function deleteEmployee(row: JsonRow) {
    if(!window.confirm(`حذف الموظف ${text(row.name)}؟`))return;
    await api(`/api/admin/employees/${text(row.id)}`,{method:"DELETE"}); setVersion((v)=>v+1); notify("تم حذف الموظف");
  }
  return (
    <div className="committee-stack">
      <article className="adm-card">
        <CardTitle
          title="الفريق والصلاحيات"
          sub="كل موظف مرتبط بشركة واحدة ولا يرى بيانات الشركات الأخرى"
          action={
            <button className="adm-primary" onClick={() => setOpen(!open)}>
              + إضافة موظف
            </button>
          }
        />
        {open && (
          <EmployeeForm
            companies={list(companies.data, "companies")}
            branches={list(organization.data, "branches")}
            departments={list(organization.data, "departments")}
            done={() => {
              setOpen(false);
              setVersion((v) => v + 1);
              notify("تمت إضافة الموظف");
            }}
          />
        )}
        <DataPanel
          key={version}
          endpoint="/api/admin/employees"
          keys={["employees"]}
          empty="لم تتم إضافة موظفين"
        >
          {(rows) => (
            <ManagementTable
              rows={rows.filter(
                (r) =>
                  !query ||
                  JSON.stringify(r).toLowerCase().includes(query.toLowerCase()),
              )}
              columns={[
                ["name", "الموظف"],
                ["companyName", "الشركة"],
                ["branchName", "الفرع"],
                ["departmentName", "القسم"],
                ["email", "البريد"],
                ["role", "الدور"],
                ["status", "الحالة"],
              ]}
              onEdit={(row)=>void editEmployee(row)}
              onDelete={(row)=>void deleteEmployee(row)}
            />
          )}
        </DataPanel>
      </article>
      <article className="adm-card">
        <CardTitle
          title="نطاق الوصول حسب الدور"
          sub="الصلاحيات تطبق داخل شركة الموظف فقط"
        />
        <div className="role-scope-grid">
          <div>
            <b>خدمة العملاء</b>
            <span>محادثات وعملاء وتذاكر شركته فقط.</span>
          </div>
          <div>
            <b>المبيعات</b>
            <span>فرص وعملاء وحملات الشركة المرتبط بها.</span>
          </div>
          <div>
            <b>مدير الشركة</b>
            <span>الفريق والتقارير وقنوات واتساب الخاصة بشركته.</span>
          </div>
          <div>
            <b>المدير العام</b>
            <span>إدارة جميع الشركات والموظفين والقنوات.</span>
          </div>
        </div>
      </article>
    </div>
  );
}
function EmployeeForm({
  done,
  companies,
  branches,
  departments,
}: {
  done: () => void;
  companies: JsonRow[];
  branches: JsonRow[];
  departments: JsonRow[];
}) {
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    setBusy(true);
    setError("");
    try {
      await api("/api/admin/employees", {
        method: "POST",
        body: JSON.stringify(Object.fromEntries(f)),
      });
      done();
    } catch (e) {
      setError(e instanceof Error ? e.message : "تعذر الحفظ");
    } finally {
      setBusy(false);
    }
  }
  return (
    <form className="adm-form" onSubmit={submit}>
      <label>
        الشركة
        <select name="companyId" required>
          <option value="">اختر الشركة</option>
          {companies.map((c) => (
            <option key={text(c.id)} value={text(c.id)}>
              {text(c.name)}
            </option>
          ))}
        </select>
      </label>
      <label>
        الاسم
        <input name="name" required maxLength={160} />
      </label>
      <label>
        البريد
        <input name="email" type="email" required dir="ltr" />
      </label>
      <label>
        كلمة مرور أولية
        <input
          name="password"
          type="password"
          required
          minLength={12}
          autoComplete="new-password"
          dir="ltr"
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
          <option value="analytics">التحليلات</option>
          <option value="knowledge">المعرفة والفتاوى</option>
        </select>
      </label>
      <label>الفرع<select name="branchId"><option value="">بدون فرع</option>{branches.map((b)=><option key={text(b.id)} value={text(b.id)}>{text(b.name)}</option>)}</select></label>
      <label>القسم الإداري<select name="departmentId"><option value="">بدون قسم</option>{departments.map((d)=><option key={text(d.id)} value={text(d.id)}>{text(d.name)}</option>)}</select></label>
      <label>
        الدور
        <select name="role">
          <option value="customer_service">موظف خدمة عملاء</option>
          <option value="sales">موظف مبيعات</option>
          <option value="marketing">موظف تسويق</option>
          <option value="operations">موظف عمليات</option>
          <option value="knowledge_editor">محرر المعرفة والفتاوى</option>
          <option value="manager">مدير شركة/قسم</option>
          <option value="analyst">محلل تقارير</option>
          <option value="admin">مدير نظام</option>
        </select>
      </label>
      {error && <p className="form-error">{error}</p>}
      <button className="adm-primary" disabled={busy}>
        {busy ? "جارٍ الحفظ…" : "إضافة الموظف"}
      </button>
    </form>
  );
}

async function downloadReportPdf(elementId: string, filename: string) {
  const element = document.getElementById(elementId);
  if (!element) throw new Error("تعذر تجهيز التقرير");
  const [{ default: html2canvas }, { jsPDF }] = await Promise.all([
    import("html2canvas"),
    import("jspdf"),
  ]);
  const canvas = await html2canvas(element, {
    scale: 1.7,
    backgroundColor: "#ffffff",
    useCORS: true,
  });
  const image = canvas.toDataURL("image/jpeg", 0.92);
  const pdf = new jsPDF({
    orientation: "landscape",
    unit: "mm",
    format: "a4",
    compress: true,
  });
  const pageWidth = pdf.internal.pageSize.getWidth();
  const pageHeight = pdf.internal.pageSize.getHeight();
  const imageHeight = (canvas.height * pageWidth) / canvas.width;
  let remaining = imageHeight;
  let offset = 0;
  pdf.addImage(image, "JPEG", 0, offset, pageWidth, imageHeight);
  remaining -= pageHeight;
  while (remaining > 0) {
    offset = remaining - imageHeight;
    pdf.addPage();
    pdf.addImage(image, "JPEG", 0, offset, pageWidth, imageHeight);
    remaining -= pageHeight;
  }
  pdf.save(filename);
}

const REPORT_OPTIONS = [
  {
    value: "all",
    label: "التقرير التنفيذي",
    roles: ["admin", "manager", "analyst", "server"],
  },
  { value: "bookings", label: "الحجوزات", roles: ["admin", "manager", "analyst", "server"] },
  { value: "customers", label: "العملاء", roles: ["admin", "manager", "analyst", "server"] },
  { value: "whatsapp", label: "محادثات واتساب", roles: ["admin", "manager", "analyst", "server"] },
  {
    value: "support",
    label: "خدمة العملاء",
    roles: ["admin", "manager", "analyst", "customer_service", "server"],
  },
  {
    value: "sales",
    label: "المبيعات",
    roles: ["admin", "manager", "analyst", "sales", "server"],
  },
  {
    value: "marketing",
    label: "التسويق",
    roles: ["admin", "manager", "analyst", "sales", "marketing", "server"],
  },
  { value: "companies", label: "الشركات", roles: ["admin", "manager", "analyst", "server"] },
  { value: "employees", label: "الموظفون", roles: ["admin", "manager", "analyst", "server"] },
  { value: "branches", label: "الفروع", roles: ["admin", "manager", "analyst", "server"] },
  { value: "departments", label: "الأقسام", roles: ["admin", "manager", "analyst", "server"] },
  { value: "files", label: "الملفات", roles: ["admin", "manager", "analyst", "server"] },
  { value: "automation", label: "مسارات الرد الآلي", roles: ["admin", "manager", "analyst", "server"] },
  { value: "campaigns", label: "الحملات", roles: ["admin", "manager", "analyst", "server"] },
  { value: "alerts", label: "التنبيهات", roles: ["admin", "manager", "analyst", "server"] },
  { value: "audit", label: "السجل الرقابي", roles: ["admin", "manager", "analyst", "server"] },
  { value: "opportunities", label: "الفرص البيعية", roles: ["admin", "manager", "analyst", "sales", "server"] },
  { value: "quotes", label: "عروض الأسعار", roles: ["admin", "manager", "analyst", "sales", "server"] },
  { value: "orders", label: "طلبات المبيعات", roles: ["admin", "manager", "analyst", "sales", "server"] },
  { value: "invoices", label: "الفواتير والتحصيل", roles: ["admin", "manager", "analyst", "server"] },
  { value: "approvals", label: "الموافقات", roles: ["admin", "manager", "analyst", "server"] },
  { value: "integrations", label: "التكاملات", roles: ["admin", "manager", "analyst", "server"] },
];

function Reports({ role }: { role: string }) {
  const options = REPORT_OPTIONS.filter((option) =>
    option.roles.includes(role),
  );
  const initialSection = options[0]?.value || "all";
  const [range, setRange] = useState("30d");
  const [section, setSection] = useState(initialSection);
  const [pdfBusy, setPdfBusy] = useState(false);
  const [pdfError, setPdfError] = useState("");
  const effectiveSection = options.some((option) => option.value === section)
    ? section
    : initialSection;
  const endpoint = `/api/admin/reports?section=${effectiveSection}&range=${range}&format=json`;
  const resource = useResource(endpoint);
  if (resource.loading) return <Loading />;
  if (resource.error)
    return <Failure message={resource.error} retry={resource.reload} />;
  const raw = resource.data || {};
  const summary = Object.entries((raw.summary || {}) as JsonRow).map(
    ([key, value]) => ({ key, value }),
  );
  const rows = list(raw, "rows");
  const columns = list(raw, "columns").map(
    (column) => [text(column.key), text(column.label)] as [string, string],
  );
  const moneyKeys = columns
    .map(([key]) => key)
    .filter((key) => key.toLowerCase().includes("halalas"));
  async function pdf() {
    setPdfBusy(true);
    setPdfError("");
    try {
      await downloadReportPdf(
        "report-export-area",
        `almoatamer-${effectiveSection}-report-${new Date().toISOString().slice(0, 10)}.pdf`,
      );
    } catch (cause) {
      setPdfError(cause instanceof Error ? cause.message : "تعذر إنشاء PDF");
    } finally {
      setPdfBusy(false);
    }
  }
  return (
    <>
      <div className="adm-toolbar">
        <label>
          القسم
          <select
            value={effectiveSection}
            onChange={(e) => setSection(e.target.value)}
          >
            {options.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        </label>
        <label>
          الفترة
          <select value={range} onChange={(e) => setRange(e.target.value)}>
            <option value="7d">آخر 7 أيام</option>
            <option value="30d">آخر 30 يومًا</option>
            <option value="90d">آخر 90 يومًا</option>
            <option value="365d">آخر سنة</option>
            <option value="all">كل الفترات</option>
          </select>
        </label>
        <a className="adm-secondary" href={`/api/admin/reports?section=${effectiveSection}&range=${range}&format=pdf`} target="_blank" rel="noreferrer">تحميل PDF</a>
        <a
          className="adm-secondary"
          href={`/api/admin/reports?section=${effectiveSection}&range=${range}&format=csv`}
          target="_blank"
          rel="noreferrer"
        >
          تحميل CSV
        </a>
      </div>
      {pdfError && (
        <div className="adm-inline-error">
          {pdfError}
          <button onClick={() => setPdfError("")}>×</button>
        </div>
      )}
      <div id="report-export-area" className="report-export">
        <div className="report-export-head">
          <div>
            <b>
              المعتمر — تقرير{" "}
              {
                (
                  {
                    all: "تنفيذي",
                    bookings: "الحجوزات",
                    customers: "العملاء",
                    whatsapp: "محادثات واتساب",
                    support: "خدمة العملاء",
                    sales: "المبيعات",
                    marketing: "التسويق",
                    companies: "الشركات",
                    employees: "الموظفين",
                    branches: "الفروع",
                    departments: "الأقسام",
                    files: "الملفات",
                    automation: "مسارات الرد الآلي",
                    campaigns: "الحملات",
                    alerts: "التنبيهات",
                    audit: "السجل الرقابي",
                    opportunities: "الفرص البيعية",
                    quotes: "عروض الأسعار",
                    orders: "طلبات المبيعات",
                    invoices: "الفواتير والتحصيل",
                    approvals: "الموافقات",
                    integrations: "التكاملات",
                  } as Record<string, string>
                )[effectiveSection]
              }
            </b>
            <small>
              الفترة:{" "}
              {range === "7d"
                ? "7 أيام"
                : range === "90d"
                  ? "90 يومًا"
                  : range === "365d" ? "سنة" : range === "all" ? "كل الفترات" : "30 يومًا"}{" "}
              · تاريخ الإنشاء: {date(raw.generatedAt)}
            </small>
          </div>
          <span>بيانات تشغيلية فعلية</span>
        </div>
        {summary.length ? (
          <div className="adm-kpis">
            {summary.map((k) => (
              <article key={k.key}>
                <span>{kpiLabel(k.key)}</span>
                <strong>
                  {k.key.toLowerCase().includes("halalas") &&
                  typeof k.value === "number"
                    ? money(k.value)
                    : typeof k.value === "number"
                      ? number(k.value)
                      : text(k.value)}
                </strong>
                <small>محسوب من السجلات الفعلية</small>
              </article>
            ))}
          </div>
        ) : (
          <Empty label="لا تتوفر مؤشرات لهذه الفترة" />
        )}
        <article className="adm-card">
          <CardTitle
            title="تفاصيل التقرير"
            sub="السجلات المطابقة للفترة والقسم"
          />
          {rows.length && columns.length ? (
            <Table
              rowsKey="report"
              rows={rows}
              columns={columns}
              moneyKeys={moneyKeys}
            />
          ) : (
            <Empty label="لا توجد سجلات في الفترة" />
          )}
        </article>
      </div>
    </>
  );
}

function Integrations({ notify }: { notify: (message: string) => void }) {
  const resource = useResource("/api/integrations/status");
  if (resource.loading) return <Loading />;
  if (resource.error)
    return <Failure message={resource.error} retry={resource.reload} />;
  const raw = resource.data || {};
  const all: JsonRow[] = Object.entries(
    (raw.integrations || {}) as JsonRow,
  ).map(([id, v]) => ({
    id,
    ...((v || {}) as JsonRow),
    webhookUrl: ((raw.webhooks || {}) as JsonRow)[id],
  }));
  const health = (raw.health || {}) as JsonRow;
  const database = (health.database || {}) as JsonRow;
  const queue = (health.queue || {}) as JsonRow;
  const channels = Array.isArray(health.channels)
    ? (health.channels as JsonRow[])
    : [];
  if (!all.length) return <Empty label="لم يتم تعريف التكاملات" />;
  return (
    <div className="committee-stack">
      <article className="adm-card">
        <div className="committee-toolbar">
          <div>
            <h2>الفحص التشغيلي الشامل</h2>
            <p>قاعدة البيانات والطابور وآخر إرسال وWebhook لكل قناة.</p>
          </div>
          <button className="adm-secondary" onClick={resource.reload}>
            إعادة الفحص
          </button>
        </div>
        <div className="integration-key-summary">
          <span>الحالة العامة</span>
          <Status value={health.status} />
          <span>قاعدة البيانات</span>
          <Status value={database.status} />
          <span>ترحيلات قاعدة البيانات</span>
          <code>{number(database.migrationCount)}</code>
          <span>وظائف Queue المعلقة</span>
          <code>{number(queue.pendingJobs)}</code>
          <span>وظائف Queue الفاشلة</span>
          <code>{number(queue.failedJobs)}</code>
          <span>رسائل معلقة</span>
          <code>{number(queue.pendingMessages)}</code>
          <span>رسائل فاشلة</span>
          <code>{number(queue.failedMessages)}</code>
          <span>أحداث Wasender فاشلة</span>
          <code>{number(queue.failedWebhooks)}</code>
          <span>عامل Queue</span>
          <Status
            value={queue.workerLikelyStopped === true ? "متوقف غالبًا" : "سليم"}
          />
        </div>
        {channels.length > 0 && (
          <div className="adm-table-wrap">
            <table>
              <thead>
                <tr>
                  <th>القناة</th>
                  <th>المزوّد</th>
                  <th>آخر إرسال</th>
                  <th>آخر Webhook</th>
                  <th>معلقة</th>
                  <th>رسائل فاشلة</th>
                  <th>Webhook فاشلة</th>
                </tr>
              </thead>
              <tbody>
                {channels.map((channel) => (
                  <tr key={text(channel.id)}>
                    <td>{text(channel.name)}</td>
                    <td>{text(channel.provider)}</td>
                    <td>
                      <Status value={channel.lastSendStatus || "لم يرسل"} />{" "}
                      <small>{date(channel.lastSendAt)}</small>
                    </td>
                    <td>
                      {text(channel.lastWebhookEvent, "لم يصل")}{" "}
                      <small>{date(channel.lastWebhookAt)}</small>
                    </td>
                    <td>{number(channel.pendingMessages)}</td>
                    <td>{number(channel.failedMessages)}</td>
                    <td>{number(channel.failedWebhooks)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </article>
      <div className="adm-integrations">
        {all.map((x) => {
          const configured = x.configured === true;
          return (
            <article key={text(x.id || x.provider)}>
              <div className="integration-icon">
                {text(x.id || x.provider)
                  .slice(0, 2)
                  .toUpperCase()}
              </div>
              <div>
                <h2>{text(x.label || x.name || x.id || x.provider)}</h2>
                <p>{text(x.description, "اتصال خادمي آمن")}</p>
                <span
                  className={
                    configured ? "integration-ready" : "integration-off"
                  }
                >
                  <i />
                  {configured ? "مهيأ" : "غير مهيأ"}
                </span>
                {x.id === "whatsapp" && (
                  <div className="integration-key-summary">
                    <span>Meta App Key</span>
                    <code dir="ltr">{text(x.appKey, "غير مهيأ")}</code>
                    <span>Meta App Secret</span>
                    <code dir="ltr">
                      {x.appSecretConfigured === true
                        ? "••••••••••••••••••••••••"
                        : "غير مهيأ"}
                    </code>
                  </div>
                )}
                {x.id === "wasender" && (
                  <div className="integration-key-summary">
                    <span>API Key</span>
                    <code dir="ltr">
                      {configured ? "••••••••••••••••••••••••" : "غير مهيأ"}
                    </code>
                    <span>Webhook Secret</span>
                    <code dir="ltr">
                      {x.webhookSecretConfigured === true
                        ? "••••••••••••••••••••••••"
                        : "غير مهيأ"}
                    </code>
                  </div>
                )}
                {x.webhookUrl ? (
                  <small>Webhook: {text(x.webhookUrl)}</small>
                ) : null}
              </div>
            </article>
          );
        })}
      </div>
      <WasenderCredentials notify={notify} />
    </div>
  );
}

function SimpleRows({ rows }: { rows: JsonRow[] }) {
  return rows.length ? (
    <div className="adm-simple-rows">
      {rows.map((r, i) => (
        <div key={text(r.id, String(i))}>
          <div>
            <b>
              {text(
                r.title || r.label || r.customerName || r.name,
                r.score ? `تقييم ${text(r.score)}/5` : "سجل",
              )}
            </b>
            <small>{text(r.description || r.comment || r.status)}</small>
          </div>
          <span>
            {text(r.value || r.rating || r.score || date(r.createdAt))}
          </span>
        </div>
      ))}
    </div>
  ) : (
    <Empty />
  );
}

function Table({
  rows = [],
  columns,
  moneyKeys = [],
}: {
  rows?: JsonRow[];
  rowsKey: string;
  columns: [string, string][];
  moneyKeys?: string[];
}) {
  if (!rows.length) return null;
  return (
    <div className="adm-table-wrap">
      <table>
        <thead>
          <tr>
            {columns.map(([key, label]) => (
              <th key={key}>{label}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((r, i) => (
            <tr key={text(r.id, String(i))}>
              {columns.map(([key]) => (
                <td key={key}>
                  {key === "status" || key === "priority" || key === "stage" ? (
                    <Status value={r[key]} />
                  ) : key.toLowerCase().includes("at") ||
                    key.toLowerCase().includes("date") ? (
                    date(r[key])
                  ) : moneyKeys.includes(key) ? (
                    money(r[key], r.currency)
                  ) : key === "certificateUrl" ? (
                    r[key] ? (
                      <a href={text(r[key])} target="_blank" rel="noreferrer">
                        فتح الشهادة
                      </a>
                    ) : (
                      "—"
                    )
                  ) : (
                    text(r[key])
                  )}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
