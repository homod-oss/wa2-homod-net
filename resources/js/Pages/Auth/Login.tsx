import { FormEvent, useState } from "react";

type LoginProps = {
  errors: Record<string, string[]>;
  companyName: string;
  appVersion: string;
};

export default function Login({ errors, companyName, appVersion }: LoginProps) {
  const [busy, setBusy] = useState(false);
  const submit = (event: FormEvent<HTMLFormElement>) => {
    setBusy(true);
    if (!event.currentTarget.checkValidity()) {
      event.preventDefault();
      setBusy(false);
    }
  };

  return <main className="login-shell" dir="rtl">
    <section className="login-card">
      <a className="login-brand" href="/">
        <span>W</span>
        <div><b>WA2</b><small>مركز التواصل الذكي • {companyName} • v{appVersion}</small></div>
      </a>
      <div>
        <p className="login-kicker">دخول الموظفين</p>
        <h1>مرحبًا بعودتك</h1>
        <p>استخدم حساب القسم المخصص لك. ستظهر فقط الأدوات والتقارير التي تسمح بها صلاحياتك.</p>
      </div>
      <form method="post" action="/login" onSubmit={submit}>
        <input type="hidden" name="_token" value={document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || ""} />
        <label>البريد الإلكتروني<input name="email" type="email" autoComplete="email" required dir="ltr" /></label>
        <label>كلمة المرور<input name="password" type="password" autoComplete="current-password" required minLength={12} dir="ltr" /></label>
        <label>رمز المصادقة الثنائية (إن كانت مفعلة)<input name="two_factor_code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} autoComplete="one-time-code" dir="ltr" /></label>
        <label className="login-check"><input name="remember" type="checkbox" value="1" /> تذكرني</label>
        {Object.values(errors).flat().map((error, index) => <p className="login-error" key={`${index}-${error}`}>{error}</p>)}
        <button disabled={busy}>{busy ? "جارٍ التحقق…" : "دخول آمن"}</button>
      </form>
      <a className="login-back" href="/">العودة إلى موقع العميل</a>
    </section>
  </main>;
}
