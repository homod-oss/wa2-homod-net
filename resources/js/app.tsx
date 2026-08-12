import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import CustomerApp from "./Pages/Customer/Index";
import AdminApp from "./Pages/Admin/Index";
import Login from "./Pages/Auth/Login";
import Policy from "./Pages/Policy";
import "../css/app.css";
import "../css/admin.css";
import "../css/policies.css";

type Bootstrap = { page: "customer" | "admin" | "login" | "policy"; companyName?: string; appVersion?: string; user?: { name: string; email: string }; errors?: Record<string, string[]>; policy?: { title: string; content: string } };
declare global { interface Window { __ALMOATAMER__?: Bootstrap } }

const nativeFetch = window.fetch.bind(window);
window.fetch = (input: RequestInfo | URL, init: RequestInit = {}) => {
  const method = (init.method || (input instanceof Request ? input.method : "GET")).toUpperCase();
  const url = typeof input === "string" ? input : input instanceof URL ? input.toString() : input.url;
  if (!["GET", "HEAD", "OPTIONS"].includes(method) && new URL(url, window.location.href).origin === window.location.origin) {
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    init = { ...init, credentials: "same-origin", headers: { ...(token ? { "X-CSRF-TOKEN": token } : {}), ...(init.headers || {}) } };
  }
  return nativeFetch(input, init);
};

const root = document.getElementById("app");
if (!root) throw new Error("Missing #app root");
let embedded: Bootstrap | undefined;
try { embedded = root.dataset.bootstrap ? JSON.parse(root.dataset.bootstrap) as Bootstrap : undefined; } catch { embedded = undefined; }
const data = window.__ALMOATAMER__ || embedded || { page: "customer" };
const view = data.page === "admin" && data.user ? <AdminApp user={data.user} companyName={data.companyName || "شركة سواعد"} appVersion={data.appVersion || "1.6.7"} /> : data.page === "login" ? <Login errors={data.errors || {}} companyName={data.companyName || "شركة سواعد"} appVersion={data.appVersion || "1.6.7"} /> : data.page === "policy" && data.policy ? <Policy {...data.policy} /> : <CustomerApp />;
createRoot(root).render(<StrictMode>{view}</StrictMode>);
