"use client";

import { FormEvent, useEffect, useMemo, useRef, useState } from "react";

type Message = {
  id: number;
  from: "bot" | "user" | "agent";
  text: string;
  time: string;
  kind?: "text" | "fatwa" | "price" | "booking" | "warning";
};

type Product = {
  id: number;
  name: string;
  code: string;
  category: "خدمة أساسية" | "إضافة" | "باقة";
  description: string;
  price: number;
  capacity: number;
  status: "نشط" | "مسودة" | "متوقف";
  orders: number;
  icon: string;
};

type ReportFormat = "pdf" | "csv";
type ReportData = {
  title: string;
  description: string;
  metrics: Array<{ label: string; value: string }>;
  headers: string[];
  rows: string[][];
};

type AdminSection = "overview" | "whatsapp" | "customer_service" | "sales" | "products" | "conversations" | "bookings" | "team" | "fatwas" | "integrations" | "settings";

const initialMessages: Message[] = [
  { id: 1, from: "bot", text: "السلام عليكم، حيّاك الله في منصة المعتمر. كيف أقدر أخدمك؟", time: "10:00 ص" },
  { id: 2, from: "user", text: "هل تجوز عمرة البدل؟", time: "10:01 ص" },
  {
    id: 3,
    from: "bot",
    text: "لا توجد فتوى منشورة في قاعدة المعرفة حاليًا. سأحوّل السؤال لموظف حتى يجيبك من محتوى راجعته الجهة المختصة.",
    time: "10:02 ص",
    kind: "warning",
  },
];

const dates = [
  { day: "الخميس", date: "23 يوليو 2026", slots: 8 },
  { day: "الجمعة", date: "24 يوليو 2026", slots: 5 },
  { day: "السبت", date: "25 يوليو 2026", slots: 11 },
];

const gregorianMonths = ["يناير", "فبراير", "مارس", "أبريل", "مايو", "يونيو", "يوليو", "أغسطس", "سبتمبر", "أكتوبر", "نوفمبر", "ديسمبر"];
const calendarWeekdays = ["السبت", "الأحد", "الاثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة"];
const fullWeekdays = ["الأحد", "الاثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة", "السبت"];

const navItems = ["الرئيسية", "خدماتنا", "الفتاوى", "الحجوزات"];

function BrandMark({ small = false }: { small?: boolean }) {
  return (
    <span className={small ? "brand-mark small" : "brand-mark"} aria-hidden="true">
      <span className="brand-arch" />
      <span className="brand-dot" />
    </span>
  );
}

function StatusDot({ label = "متصل الآن" }: { label?: string }) {
  return (
    <span className="status-pill">
      <span className="live-dot" />
      {label}
    </span>
  );
}

function MessageBubble({ message }: { message: Message }) {
  return (
    <div className={`message-row ${message.from}`}>
      <div className={`message ${message.kind ? `message-${message.kind}` : ""}`}>
        {message.kind === "fatwa" && (
          <div className="message-label">
            <span className="verified-icon">✓</span>
            فتوى معتمدة
          </div>
        )}
        {message.kind === "price" && <div className="message-label price-label">سعر الخدمة</div>}
        {message.kind === "warning" && <div className="message-label warning-label">خارج نطاق المساعد</div>}
        <p>{message.text}</p>
        {message.kind === "fatwa" && (
          <div className="source-line">المصدر: قاعدة الفتاوى المعتمدة — نص تجريبي للمراجعة</div>
        )}
        <span className="message-time">{message.time}{message.from === "user" ? "  ✓✓" : ""}</span>
      </div>
    </div>
  );
}

function ChatDemo({ messages, setMessages, servicePrice }: { messages: Message[]; setMessages: React.Dispatch<React.SetStateAction<Message[]>>; servicePrice: number }) {
  const [input, setInput] = useState("");
  const [webConversation, setWebConversation] = useState<{ id: string; token: string } | null>(null);
  const [bookingStep, setBookingStep] = useState<"name" | "date" | "payment" | "tracking" | "certificate" | null>(null);
  const [customerName, setCustomerName] = useState("");
  const [customerPhone, setCustomerPhone] = useState("");
  const [beneficiaryName, setBeneficiaryName] = useState("");
  const [selectedDate, setSelectedDate] = useState("");
  const [selectedIsoDate, setSelectedIsoDate] = useState("");
  const [typing, setTyping] = useState(false);
  const [calendarMonth, setCalendarMonth] = useState(6);
  const [calendarYear, setCalendarYear] = useState(2026);
  const [serverAvailability, setServerAvailability] = useState<Record<string, number> | null>(null);
  const [availabilityError, setAvailabilityError] = useState("");
  const [bookingBusy, setBookingBusy] = useState(false);
  const [bookingError, setBookingError] = useState("");
  const [booking, setBooking] = useState<{ id: string; reference: string; statusToken?: string; statusUrl?: string } | null>(null);
  const [bookingStatus, setBookingStatus] = useState("awaiting_payment");
  const [certificateUrl, setCertificateUrl] = useState("");
  const [serviceConsent, setServiceConsent] = useState(false);
  const [marketingConsent, setMarketingConsent] = useState(false);
  const [csatScore, setCsatScore] = useState(0);
  const [csatComment, setCsatComment] = useState("");
  const [csatSubmitted, setCsatSubmitted] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  const calendarDays = useMemo(() => {
    const firstDay = new Date(calendarYear, calendarMonth, 1).getDay();
    const emptyBefore = (firstDay + 1) % 7;
    const totalDays = new Date(calendarYear, calendarMonth + 1, 0).getDate();
    const cells: Array<{ day: number; slots: number; disabled: boolean } | null> = Array.from({ length: emptyBefore }, () => null);
    for (let day = 1; day <= totalDays; day += 1) {
      const isoDate = `${calendarYear}-${String(calendarMonth + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
      const isPast = isoDate < new Date().toISOString().slice(0, 10);
      const slots = serverAvailability?.[isoDate] ?? 0;
      cells.push({ day, slots, disabled: isPast });
    }
    while (cells.length % 7 !== 0) cells.push(null);
    return cells;
  }, [calendarMonth, calendarYear, serverAvailability]);

  useEffect(() => {
    if (bookingStep !== "date") return;
    const controller = new AbortController();
    const month = `${calendarYear}-${String(calendarMonth + 1).padStart(2, "0")}`;
    fetch(`/api/availability?productId=umrah-badal&month=${month}`, { cache: "no-store", signal: controller.signal })
      .then((response) => response.ok ? response.json() : Promise.reject(new Error("availability unavailable")))
      .then((result: { days?: Array<{ date: string; availableSlots: number }> }) => setServerAvailability(Object.fromEntries((result.days || []).map((day) => [day.date, day.availableSlots]))))
      .catch((error) => { if (error instanceof Error && error.name === "AbortError") return; setServerAvailability({}); setAvailabilityError("تعذر تحميل المواعيد الآن. حاول مرة أخرى قبل إكمال الحجز."); });
    return () => controller.abort();
  }, [bookingStep, calendarMonth, calendarYear]);

  useEffect(() => {
    if (bookingStep !== "tracking" || !booking?.statusToken) return;
    const controller = new AbortController();
    const poll = () => fetch(`/api/bookings/status/${booking.statusToken}`, { cache: "no-store", signal: controller.signal })
      .then((response) => response.ok ? response.json() : null)
      .then((result: { booking?: { status?: string; certificateUrl?: string | null } } | null) => {
        if (!result?.booking) return;
        setBookingStatus(result.booking.status || "awaiting_payment");
        if (result.booking.certificateUrl) { setCertificateUrl(result.booking.certificateUrl); setBookingStep("certificate"); }
      }).catch(() => undefined);
    poll();
    const timer = window.setInterval(poll, 12000);
    return () => { controller.abort(); window.clearInterval(timer); };
  }, [bookingStep, booking?.statusToken]);

  const now = () => new Intl.DateTimeFormat("ar-SA", { hour: "numeric", minute: "2-digit" }).format(new Date());

  const addBot = (text: string, kind: Message["kind"] = "text") => {
    setTyping(true);
    window.setTimeout(() => {
      setMessages((current) => [...current, { id: Date.now(), from: "bot", text, time: now(), kind }]);
      setTyping(false);
    }, 420);
  };

  const askAssistant = async (question: string) => {
    setTyping(true);
    try {
      const response = await fetch("/api/chat", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ message: question, conversationId: webConversation?.id, conversationToken: webConversation?.token }) });
      const result = await response.json() as { reply?: string; conversationId?: string; conversationToken?: string; handoff?: boolean };
      if (!response.ok || !result.reply) throw new Error("assistant unavailable");
      if (result.conversationId && result.conversationToken) setWebConversation({ id: result.conversationId, token: result.conversationToken });
      setMessages((current) => [...current, { id: Date.now() + 1, from: "bot", text: result.reply!, time: now(), kind: result.handoff ? "warning" : "text" }]);
    } catch {
      setMessages((current) => [...current, { id: Date.now() + 1, from: "bot", text: "لم أتمكن من الإجابة بثقة. يمكنك اختيار الحجز أو طلب موظف خدمة العملاء، ولن أقدّم فتوى غير معتمدة.", time: now(), kind: "warning" }]);
    } finally {
      setTyping(false);
    }
  };

  const runIntent = (intent: "fatwa" | "price" | "booking" | "agent" | "greeting" | "restricted") => {
    if (intent === "fatwa") void askAssistant("هل تجوز عمرة البدل؟");
    if (intent === "price") addBot(`سعر خدمة عمرة البدل الحالية ${servicePrice} ريال، وتشمل التنفيذ والمتابعة وإثبات الإتمام.`, "price");
    if (intent === "booking") {
      addBot("بكل سرور. نبدأ أولًا بإدخال اسم المعتمر عنه، ثم تختار يوم التنفيذ وبعدها تنتقل للدفع.", "booking");
      setBookingStep("name");
      setCustomerName("");
      setCustomerPhone("");
      setBeneficiaryName("");
      setSelectedDate("");
      setSelectedIsoDate("");
      setCalendarMonth(new Date().getMonth());
      setCalendarYear(new Date().getFullYear());
      setBooking(null);
      setBookingError("");
      setServiceConsent(false);
      setMarketingConsent(false);
      setCsatScore(0);
      setCsatComment("");
      setCsatSubmitted(false);
    }
    if (intent === "agent") void askAssistant("أريد التحويل إلى موظف خدمة العملاء");
    if (intent === "greeting") addBot("وعليكم السلام ورحمة الله وبركاته، أهلًا وسهلًا بك. أستطيع مساعدتك في السعر والحجز والمتابعة، وأحوّل الأسئلة الشرعية للمحتوى المعتمد أو الموظف.");
    if (intent === "restricted") addBot("أعتذر، المساعد لا يدخل في الموضوعات السياسية أو الطائفية. أستطيع خدمتك فيما يتعلق بعمرة البدل والحجوزات فقط.", "warning");
  };

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault();
    const clean = input.trim();
    if (!clean) return;
    setMessages((current) => [...current, { id: Date.now(), from: "user", text: clean, time: now() }]);
    setInput("");
    const normalized = clean.replace(/[أإآ]/g, "ا");
    if (/سياس|طائف|حزب/.test(normalized)) runIntent("restricted");
    else if (/سعر|كم|ريال|تكلف/.test(normalized)) runIntent("price");
    else if (/فتو|يجوز|حكم/.test(normalized)) runIntent("fatwa");
    else if (/حجز|موعد|تاريخ|يوم/.test(normalized)) runIntent("booking");
    else if (/موظف|انسان|خدمه عملاء/.test(normalized)) runIntent("agent");
    else if (/سلام|مرحبا|هلا|صباح|مساء/.test(normalized)) runIntent("greeting");
    else await askAssistant(clean);
  };

  const chooseDate = (date: string, isoDate: string) => {
    setSelectedDate(date);
    setSelectedIsoDate(isoDate);
  };

  const selectCalendarDay = (day: number, slots: number, disabled: boolean) => {
    if (disabled || slots === 0) return;
    const date = new Date(calendarYear, calendarMonth, day);
    chooseDate(`${fullWeekdays[date.getDay()]} ${day} ${gregorianMonths[calendarMonth]} ${calendarYear}`, `${calendarYear}-${String(calendarMonth + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`);
  };

  const moveMonth = (direction: number) => {
    const next = new Date(calendarYear, calendarMonth + direction, 1);
    setCalendarMonth(next.getMonth());
    setCalendarYear(next.getFullYear());
    setServerAvailability(null);
    setAvailabilityError("");
    setSelectedDate("");
    setSelectedIsoDate("");
  };

  const confirmName = () => {
    const cleanName = beneficiaryName.trim();
    const cleanCustomer = customerName.trim();
    const cleanPhone = customerPhone.replace(/[^+\d]/g, "");
    if (!cleanName || !cleanCustomer || cleanPhone.length < 9 || !serviceConsent) return;
    setCustomerPhone(cleanPhone);
    setMessages((current) => [...current, { id: Date.now(), from: "user", text: `طلب حجز عمرة البدل عن: ${cleanName}`, time: now() }]);
    setBookingStep("date");
  };

  const confirmDate = async () => {
    if (!selectedDate || !selectedIsoDate || bookingBusy) return;
    setBookingBusy(true);
    setBookingError("");
    try {
      const response = await fetch("/api/bookings", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ customerName, customerPhone, beneficiaryName, productId: "umrah-badal", scheduledDate: selectedIsoDate, serviceNotificationConsent: serviceConsent, marketingConsent }) });
      const result = await response.json() as { booking?: { id: string; reference: string; statusToken?: string; statusUrl?: string }; error?: string };
      if (!response.ok || !result.booking) throw new Error(result.error || "تعذر إنشاء الحجز");
      setBooking(result.booking);
      setMessages((current) => [...current, { id: Date.now(), from: "user", text: `تم اختيار يوم التنفيذ: ${selectedDate}`, time: now() }]);
      setBookingStep("payment");
    } catch (error) {
      setBookingError(error instanceof Error ? error.message : "تعذر إنشاء الحجز");
    } finally { setBookingBusy(false); }
  };

  const openPayment = async () => {
    if (!booking || bookingBusy) return;
    setBookingBusy(true);
    setBookingError("");
    try {
      const response = await fetch("/api/payments/create", { method: "POST", headers: { "Content-Type": "application/json", "Idempotency-Key": `booking-${booking.id}` }, body: JSON.stringify({ bookingId: booking.id }) });
      const result = await response.json() as { payment?: { checkoutUrl?: string }; error?: string };
      if (!response.ok || !result.payment?.checkoutUrl) throw new Error(result.error || "بوابة الدفع غير متاحة");
      window.localStorage.setItem("almoatamer:last-booking", JSON.stringify(booking));
      window.location.assign(result.payment.checkoutUrl);
    } catch (error) { setBookingError(error instanceof Error ? error.message : "تعذر فتح بوابة الدفع"); }
    finally { setBookingBusy(false); }
  };

  const submitCsat = async () => {
    if (!booking || csatScore < 1 || csatSubmitted) return;
    try {
      const response = await fetch("/api/csat", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ bookingId: booking.id, statusToken: booking.statusToken, score: csatScore, comment: csatComment }) });
      if (!response.ok) throw new Error("تعذر إرسال التقييم");
      setCsatSubmitted(true);
    } catch (error) { setBookingError(error instanceof Error ? error.message : "تعذر إرسال التقييم"); }
  };

  return (
    <section className="chat-card" id="chat-demo" aria-label="ديمو محادثة مساعد المعتمر">
      <div className="chat-header">
        <button className="more-button" aria-label="خيارات المحادثة">•••</button>
        <div className="chat-title">
          <BrandMark small />
          <div>
            <strong>مساعد المعتمر الذكي</strong>
            <span><i className="mini-live" /> متصل الآن</span>
          </div>
        </div>
      </div>

      <div className="chat-body" aria-live="polite">
        {messages.map((message) => <MessageBubble key={message.id} message={message} />)}
        {typing && <div className="typing"><i /><i /><i /></div>}

        {bookingStep === "name" && (
          <div className="booking-picker order-flow-card">
            <div className="flow-progress"><b className="active">1</b><i /><b>2</b><i /><b>3</b></div>
            <div className="picker-head">
              <span className="calendar-icon">أ</span>
              <div><strong>اسم المعتمر عنه</strong><small>المتوفى أو العاجز الذي ستؤدى العمرة عنه</small></div>
            </div>
            <label className="beneficiary-field">
              <span>اسم طالب الخدمة</span>
              <input value={customerName} onChange={(event) => setCustomerName(event.target.value)} placeholder="الاسم كما يظهر في الطلب" aria-label="اسم طالب الخدمة" autoComplete="name" />
            </label>
            <label className="beneficiary-field">
              <span>رقم واتساب</span>
              <input value={customerPhone} onChange={(event) => setCustomerPhone(event.target.value)} placeholder="9665xxxxxxxx" aria-label="رقم واتساب" inputMode="tel" autoComplete="tel" />
            </label>
            <label className="beneficiary-field">
              <span>اسم المعتمر عنه</span>
              <input value={beneficiaryName} onChange={(event) => setBeneficiaryName(event.target.value)} placeholder="مثال: عبدالله محمد أحمد" aria-label="اسم المعتمر عنه" />
            </label>
            <label className="booking-consent"><input type="checkbox" checked={serviceConsent} onChange={(event) => setServiceConsent(event.target.checked)} /><span>أوافق على استخدام رقم واتساب لإشعارات هذا الطلب والشهادة. هذه رسائل خدمية وليست تسويقية.</span></label>
            <label className="booking-consent"><input type="checkbox" checked={marketingConsent} onChange={(event) => setMarketingConsent(event.target.checked)} /><span>أرغب اختياريًا في استلام العروض والرسائل التسويقية، ويمكنني إلغاؤها في أي وقت.</span></label>
            <button className="confirm-date" disabled={!beneficiaryName.trim() || !customerName.trim() || customerPhone.replace(/[^+\d]/g, "").length < 9 || !serviceConsent} onClick={confirmName}>التالي: اختيار اليوم</button>
          </div>
        )}

        {bookingStep === "date" && (
          <div className="booking-picker">
            <div className="flow-progress"><b className="done">✓</b><i className="done" /><b className="active">2</b><i /><b>3</b></div>
            <div className="picker-head">
              <span className="calendar-icon">□</span>
              <div><strong>اختر يوم تنفيذ العمرة</strong><small>عن: {beneficiaryName} — المواعيد تُحدّث لحظيًا</small></div>
            </div>
            <div className="monthly-calendar">
              <div className="calendar-toolbar">
                <button aria-label="الشهر السابق" onClick={() => moveMonth(-1)}>‹</button>
                <div><strong>{gregorianMonths[calendarMonth]} {calendarYear}</strong><small>اختر يومًا متاحًا لإتمام العمرة</small></div>
                <button aria-label="الشهر التالي" onClick={() => moveMonth(1)}>›</button>
              </div>
              <div className="weekday-row">{calendarWeekdays.map((day) => <span key={day}>{day}</span>)}</div>
              <div className="calendar-grid">
                {calendarDays.map((item, index) => {
                  if (!item) return <span className="calendar-empty" key={`empty-${index}`} />;
                  const dateLabel = `${fullWeekdays[new Date(calendarYear, calendarMonth, item.day).getDay()]} ${item.day} ${gregorianMonths[calendarMonth]} ${calendarYear}`;
                  const selected = selectedDate === dateLabel;
                  return (
                    <button key={item.day} aria-label={`${item.day} ${gregorianMonths[calendarMonth]}، ${item.disabled ? "غير متاح" : item.slots === 0 ? "مكتمل" : `${item.slots} مواعيد متاحة`}`} disabled={item.disabled || item.slots === 0} className={`${selected ? "selected" : ""} ${item.disabled ? "past" : ""} ${item.slots === 0 ? "full" : ""}`} onClick={() => selectCalendarDay(item.day, item.slots, item.disabled)}>
                      <b>{item.day}</b>
                      {!item.disabled && <small>{item.slots === 0 ? "مكتمل" : `${item.slots} متاح`}</small>}
                    </button>
                  );
                })}
              </div>
              {serverAvailability === null && <div className="flow-info">جارٍ تحميل المواعيد الحقيقية...</div>}
              {availabilityError && <div className="flow-error">{availabilityError}</div>}
              <div className="calendar-legend"><span><i className="available" />متاح</span><span><i className="chosen" />اختيارك</span><span><i className="unavailable" />مكتمل/غير متاح</span></div>
              {selectedDate && <div className="selected-date-summary"><span>✓</span><div><small>اليوم المختار</small><strong>{selectedDate}</strong></div></div>}
            </div>
            {bookingError && <div className="flow-error">{bookingError}</div>}
            <button className="confirm-date" disabled={!selectedDate || bookingBusy} onClick={confirmDate}>{bookingBusy ? "جارٍ تثبيت الموعد..." : "التالي: الدفع"}</button>
          </div>
        )}

        {bookingStep === "payment" && (
          <div className="booking-picker payment-card">
            <div className="flow-progress"><b className="done">✓</b><i className="done" /><b className="done">✓</b><i className="done" /><b className="active">3</b></div>
            <div className="whatsapp-flow-note"><span>طلب محفوظ</span><p>تم تثبيت الموعد بالرقم {booking?.reference}. الدفع لا يُؤكد إلا بعد إشعار موثق من بوابة الدفع.</p></div>
            <div className="payment-summary"><span>المبلغ المطلوب</span><strong>{servicePrice} ريال</strong></div>
            <dl><div><dt>المعتمر عنه</dt><dd>{beneficiaryName}</dd></div><div><dt>يوم التنفيذ</dt><dd>{selectedDate}</dd></div><div><dt>الخدمة</dt><dd>عمرة البدل مع شهادة إتمام</dd></div></dl>
            {bookingError && <div className="flow-error">{bookingError}</div>}
            <button className="confirm-date payment-link-button" disabled={bookingBusy || !booking} onClick={openPayment}>{bookingBusy ? "جارٍ إنشاء رابط الدفع..." : "الانتقال إلى بوابة الدفع الآمنة ↗"}</button>
            <button className="back-to-whatsapp" onClick={() => setBookingStep("tracking")}>متابعة حالة الطلب دون دفع</button>
            <small className="secure-payment">لن يعرض الموقع بيانات البطاقة؛ تتم العملية داخل صفحة المزود المتعاقد معه.</small>
          </div>
        )}

        {bookingStep === "tracking" && (
          <div className="booking-picker tracking-card">
            <div className="tracking-head"><span>✓</span><div><strong>تم حفظ الطلب</strong><small>رقم الطلب {booking?.reference}</small></div></div>
            <div className="tracking-steps"><span className="done"><i>✓</i>استلام الطلب</span><span className={bookingStatus !== "awaiting_payment" ? "done" : "current"}><i>{bookingStatus !== "awaiting_payment" ? "✓" : "2"}</i>{bookingStatus === "awaiting_payment" ? "بانتظار الدفع" : "تأكيد الدفع"}</span><span className={["in_progress","completed"].includes(bookingStatus) ? "done" : ""}><i>3</i>التنفيذ</span><span className={bookingStatus === "completed" ? "done" : ""}><i>4</i>إرسال الشهادة</span></div>
            <small className="secure-payment">تتحدث الحالة تلقائيًا من الخادم. احتفظ برقم الطلب للمتابعة.</small>
          </div>
        )}

        {bookingStep === "certificate" && (
          <div className="certificate-card">
            <div className="certificate-seal">✓</div><small>بسم الله الرحمن الرحيم</small>
            <h3>شهادة إتمام عمرة البدل</h3><p>تشهد منصة المعتمر بأنه تم بحمد الله إتمام عمرة البدل عن</p>
            <strong>{beneficiaryName}</strong><p>بتاريخ {selectedDate}</p>
            <div><span>رقم الشهادة</span><b>AM-CERT-260723</b></div>
            <a className="certificate-link" href={certificateUrl} target="_blank" rel="noreferrer">عرض شهادة الإتمام</a><em>✓ الشهادة متاحة برابط تحقق فريد</em>
            <div className="csat-box"><b>كيف كانت تجربتك؟</b>{!csatSubmitted ? <><div>{[1,2,3,4,5].map((score) => <button type="button" className={csatScore === score ? "active" : ""} onClick={() => setCsatScore(score)} key={score} aria-label={`تقييم ${score} من 5`}>★</button>)}</div><textarea value={csatComment} onChange={(event) => setCsatComment(event.target.value)} placeholder="ملاحظة اختيارية تساعدنا على التحسين" /><button type="button" disabled={!csatScore} onClick={submitCsat}>إرسال التقييم</button></> : <span>شكرًا، تم تسجيل تقييمك.</span>}</div>
          </div>
        )}
      </div>

      <div className="quick-actions" aria-label="خيارات سريعة">
        <button onClick={() => runIntent("fatwa")}>فتوى عمرة البدل</button>
        <button onClick={() => runIntent("price")}>السعر</button>
        <button onClick={() => runIntent("booking")}>حجز موعد</button>
        <button onClick={() => runIntent("agent")}>تحويل لموظف</button>
      </div>

      <form className="chat-input" onSubmit={handleSubmit}>
        <button className="send-button" aria-label="إرسال الرسالة" type="submit">←</button>
        <input ref={inputRef} value={input} onChange={(event) => setInput(event.target.value)} placeholder="اكتب رسالتك..." aria-label="اكتب رسالتك" />
        <span className="attach-icon" aria-hidden="true">⌕</span>
      </form>
    </section>
  );
}

const metrics = [
  { label: "المحادثات اليوم", value: "148", change: "+18%", icon: "◎" },
  { label: "الحجوزات المؤكدة", value: "36", change: "+12%", icon: "▣" },
  { label: "نسبة الرد الآلي", value: "87%", change: "+5%", icon: "✦" },
  { label: "التحويل لموظف", value: "13%", change: "-3%", icon: "◉" },
];

const conversations = [
  { name: "أحمد محمد", phone: "••• 541", topic: "حجز عمرة بدل", status: "مفتوحة", time: "منذ دقيقتين" },
  { name: "عبدالله عمر", phone: "••• 029", topic: "استفسار عن السعر", status: "أجاب المساعد", time: "منذ 5 دقائق" },
  { name: "محمود السيد", phone: "••• 813", topic: "طلب موظف", status: "محولة", time: "منذ 9 دقائق" },
  { name: "محمد علي", phone: "••• 447", topic: "فتوى عمرة البدل", status: "أجاب المساعد", time: "منذ 14 دقيقة" },
];

function Overview() {
  return (
    <>
      <div className="operations-health" aria-label="حالة تكاملات النظام">
        <div className="health-title"><span>حالة التشغيل</span><small>مراقبة الخدمات المرتبطة لحظيًا</small></div>
        <div><i className="healthy" /><span><b>صندوق واتساب</b><small>محاكاة الربط جاهزة</small></span><em>تجريبي</em></div>
        <div><i className="healthy" /><span><b>بوابة الدفع</b><small>مسار الدفع يعمل</small></span><em>متصل</em></div>
        <div><i className="healthy" /><span><b>محرك الشهادات</b><small>الإرسال التلقائي جاهز</small></span><em>متصل</em></div>
        <div><i className="warning" /><span><b>WhatsApp Cloud API</b><small>ينتظر بيانات Meta</small></span><em className="warning">إعداد مطلوب</em></div>
      </div>
      <div className="metrics-grid">
        {metrics.map((metric) => (
          <article className="metric-card" key={metric.label}>
            <span className="metric-icon">{metric.icon}</span>
            <div><small>{metric.label}</small><strong>{metric.value}</strong><em>{metric.change} عن أمس</em></div>
          </article>
        ))}
      </div>
      <div className="dashboard-grid">
        <article className="dashboard-card chart-card">
          <div className="card-heading"><div><h3>نشاط المحادثات</h3><p>آخر 7 أيام</p></div><button>هذا الأسبوع⌄</button></div>
          <div className="chart-area">
            {[42, 58, 50, 72, 64, 83, 76].map((height, index) => (
              <div className="bar-wrap" key={index}><div className="bar" style={{ height: `${height}%` }}><i /></div><span>{["الأحد", "الاثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة", "السبت"][index]}</span></div>
            ))}
          </div>
        </article>
        <article className="dashboard-card intents-card">
          <div className="card-heading"><div><h3>أكثر الاستفسارات</h3><p>حسب نية العميل</p></div></div>
          {[
            ["الحجز والمواعيد", 38, "#00a58f"],
            ["السعر والباقات", 26, "#28b8a5"],
            ["الفتاوى المعتمدة", 22, "#68cfc0"],
            ["متابعة الطلب", 14, "#b5e7df"],
          ].map(([label, value, color]) => (
            <div className="intent-row" key={String(label)}><div><span>{label}</span><b>{value}%</b></div><div className="progress"><i style={{ width: `${value}%`, background: String(color) }} /></div></div>
          ))}
        </article>
      </div>
      <article className="dashboard-card recent-card">
        <div className="card-heading"><div><h3>المحادثات الأخيرة</h3><p>متابعة مباشرة لخدمة العملاء</p></div><button>عرض الكل</button></div>
        <ConversationTable />
      </article>
    </>
  );
}

function WhatsAppInbox({ messages, setMessages }: { messages: Message[]; setMessages: React.Dispatch<React.SetStateAction<Message[]>> }) {
  const [reply, setReply] = useState("");
  const [assignee, setAssignee] = useState("سارة أحمد");
  const [conversationState, setConversationState] = useState("مفتوحة");
  const now = () => new Intl.DateTimeFormat("ar-SA", { hour: "numeric", minute: "2-digit" }).format(new Date());
  const sendReply = (event: FormEvent) => {
    event.preventDefault();
    const clean = reply.trim();
    if (!clean) return;
    setMessages((current) => [...current, { id: Date.now(), from: "agent", text: clean, time: now() }]);
    setReply("");
    setConversationState("بانتظار العميل");
  };

  const quickReply = (text: string) => setReply(text);
  return (
    <div className="whatsapp-workspace">
      <aside className="inbox-list dashboard-card">
        <div className="inbox-heading"><div><h3>صندوق المحادثات</h3><p>4 تحتاج متابعة</p></div><button aria-label="تصفية المحادثات">⌁</button></div>
        <label className="inbox-search">⌕<input aria-label="البحث في المحادثات" placeholder="بحث بالاسم أو الرقم..." /></label>
        <div className="inbox-filters"><button className="active">الكل 148</button><button>غير مقروءة 4</button><button>مسندة لي 7</button></div>
        <div className="inbox-contacts">
          {[{name:"أحمد محمد",text:"أحتاج تأكيد موعد العمرة",time:"الآن",badge:"2",active:true},{name:"عبدالله عمر",text:"متى تصل شهادة الإتمام؟",time:"5 د",badge:"1"},{name:"محمود السيد",text:"تم التحويل إلى موظف",time:"9 د"},{name:"محمد علي",text:"شكرًا لكم",time:"14 د"}].map((contact) => (
            <button className={contact.active ? "active" : ""} key={contact.name}>
              <span className="avatar">{contact.name[0]}</span><span><b>{contact.name}</b><small>{contact.text}</small></span><em>{contact.time}{contact.badge && <i>{contact.badge}</i>}</em>
            </button>
          ))}
        </div>
      </aside>

      <section className="inbox-conversation dashboard-card">
        <header className="conversation-head">
          <div><span className="avatar">أ</span><span><b>أحمد محمد</b><small><i /> متصل عبر واتساب • ••• 541</small></span></div>
          <div><span className="simulation-badge">بيئة تجريبية</span><button aria-label="معلومات العميل">ⓘ</button></div>
        </header>
        <div className="conversation-thread" aria-live="polite">
          <div className="thread-date">اليوم</div>
          {messages.map((message) => (
            <div className={`wa-message-row ${message.from}`} key={`admin-${message.id}`}>
              <div className="wa-message"><p>{message.text}</p><span>{message.time}{message.from === "agent" && " • أرسلت بواسطة موظف"}</span></div>
            </div>
          ))}
        </div>
        <div className="quick-replies"><span>ردود سريعة:</span><button onClick={() => quickReply("أهلًا بك، أراجع طلبك الآن وسأؤكد لك التفاصيل خلال لحظات.")}>جارٍ المراجعة</button><button onClick={() => quickReply("تم تأكيد موعد التنفيذ، وستصلك التحديثات وشهادة الإتمام عبر واتساب.")}>تأكيد الموعد</button><button onClick={() => quickReply("تم إرسال رابط الدفع الآمن. أخبرني إذا احتجت أي مساعدة.")}>رابط الدفع</button></div>
        <form className="agent-composer" onSubmit={sendReply}>
          <button type="button" aria-label="إرفاق ملف">＋</button>
          <textarea value={reply} onChange={(event) => setReply(event.target.value)} placeholder="اكتب رد الموظف للعميل..." aria-label="رد الموظف" />
          <button className="agent-send" type="submit" disabled={!reply.trim()}>إرسال عبر واتساب ←</button>
        </form>
      </section>

      <aside className="customer-context dashboard-card">
        <div className="customer-profile"><span className="avatar">أ</span><h3>أحمد محمد</h3><p>عميل منذ يوليو 2026</p><span className="customer-tag">فرصة مبيعات</span></div>
        <div className="context-group"><b>إدارة المحادثة</b><label>الموظف المسؤول<select value={assignee} onChange={(event) => setAssignee(event.target.value)}><option>سارة أحمد</option><option>خالد محمد</option><option>نورة علي</option></select></label><label>الحالة<select value={conversationState} onChange={(event) => setConversationState(event.target.value)}><option>مفتوحة</option><option>بانتظار العميل</option><option>تم الحل</option></select></label></div>
        <div className="context-group"><b>بيانات الطلب</b><dl><div><dt>الخدمة</dt><dd>عمرة البدل</dd></div><div><dt>مرحلة العميل</dt><dd>اختيار موعد</dd></div><div><dt>القيمة</dt><dd>300 ر.س</dd></div><div><dt>المصدر</dt><dd>واتساب مباشر</dd></div></dl></div>
        <div className="context-group integration-detail"><b>حالة القناة</b><p><i /> Webhook تجريبي يستقبل الرسائل</p><small>للإطلاق الفعلي يلزم رقم WhatsApp Business ورمز الوصول من Meta.</small></div>
      </aside>
    </div>
  );
}

const permissionRows = [
  { id: "reply", label: "الرد على محادثات واتساب", roles: ["الإدارة", "خدمة العملاء"] },
  { id: "assign", label: "إسناد وإغلاق المحادثات", roles: ["الإدارة", "خدمة العملاء"] },
  { id: "leads", label: "إدارة فرص المبيعات", roles: ["الإدارة", "المبيعات"] },
  { id: "reports", label: "تنزيل تقارير الأداء", roles: ["الإدارة", "المبيعات"] },
  { id: "products", label: "إدارة المنتجات والأسعار", roles: ["الإدارة", "المبيعات", "العمليات"] },
  { id: "bookings", label: "تعديل الحجوزات وإرسال الشهادات", roles: ["الإدارة", "العمليات"] },
  { id: "integrations", label: "إدارة مفاتيح API والتكاملات", roles: ["الإدارة"] },
  { id: "settings", label: "تعديل إعدادات النظام", roles: ["الإدارة"] },
];

function TeamPermissions() {
  const roles = ["الإدارة", "خدمة العملاء", "المبيعات", "العمليات"];
  const [employees, setEmployees] = useState([
    { id: 1, name: "حمود الدعجاني", email: "hamoud@almoatamer.sa", role: "الإدارة", status: "نشط" },
    { id: 2, name: "سارة أحمد", email: "sara@almoatamer.sa", role: "خدمة العملاء", status: "نشط" },
    { id: 3, name: "خالد محمد", email: "khaled@almoatamer.sa", role: "المبيعات", status: "نشط" },
    { id: 4, name: "نورة علي", email: "noura@almoatamer.sa", role: "العمليات", status: "نشط" },
  ]);
  const initialPermissions = Object.fromEntries(permissionRows.flatMap((permission) => roles.map((role) => [`${permission.id}-${role}`, permission.roles.includes(role)])));
  const [permissions, setPermissions] = useState<Record<string, boolean>>(initialPermissions);
  const updateRole = (id: number, role: string) => setEmployees((current) => current.map((employee) => employee.id === id ? { ...employee, role } : employee));

  return (
    <>
      <div className="access-summary">
        <div><i>✓</i><span><b>التحكم حسب الدور مفعّل</b><small>كل موظف يرى الأدوات المصرح بها فقط</small></span></div>
        <div><b>4</b><span>موظفون نشطون</span></div><div><b>4</b><span>أدوار تشغيلية</span></div><div><b>آخر دخول</b><span>اليوم، 11:42 ص</span></div>
      </div>
      <article className="dashboard-card team-card">
        <div className="card-heading"><div><h3>الموظفون والأدوار</h3><p>تغيير الدور يحدد نطاق الوصول داخل لوحة التحكم</p></div><button className="solid-small">+ دعوة موظف</button></div>
        <div className="employee-list">
          {employees.map((employee) => <div className="employee-row" key={employee.id}><span className="avatar">{employee.name[0]}</span><span><b>{employee.name}</b><small>{employee.email}</small></span><label><small>الدور</small><select value={employee.role} onChange={(event) => updateRole(employee.id, event.target.value)}>{roles.map((role) => <option key={role}>{role}</option>)}</select></label><span className="employee-status"><i /> {employee.status}</span><button>•••</button></div>)}
        </div>
      </article>
      <article className="dashboard-card permissions-card">
        <div className="card-heading"><div><h3>مصفوفة الصلاحيات</h3><p>مراجعة واضحة لما يستطيع كل قسم تنفيذه</p></div><span className="saved-state">✓ محفوظ تلقائيًا</span></div>
        <div className="permission-table" role="table" aria-label="صلاحيات الموظفين">
          <div className="permission-row permission-head" role="row"><b>الصلاحية</b>{roles.map((role) => <b key={role}>{role}</b>)}</div>
          {permissionRows.map((permission) => <div className="permission-row" role="row" key={permission.id}><span>{permission.label}</span>{roles.map((role) => { const key = `${permission.id}-${role}`; return <label key={key} aria-label={`${permission.label} - ${role}`}><input type="checkbox" checked={permissions[key]} onChange={(event) => setPermissions((current) => ({ ...current, [key]: event.target.checked }))} /><i>✓</i></label>; })}</div>)}
        </div>
      </article>
      <article className="dashboard-card audit-card"><div className="card-heading"><div><h3>سجل النشاط والأمان</h3><p>آخر العمليات الحساسة داخل اللوحة</p></div><button>عرض السجل الكامل</button></div><div className="audit-list">{[["حمود الدعجاني","نزّل تقرير المبيعات","منذ 3 دقائق"],["سارة أحمد","أرسل ردًا للعميل أحمد محمد","منذ 7 دقائق"],["نورة علي","حدّثت حالة الطلب AM-260723","منذ 12 دقيقة"]].map(([name,action,time]) => <div key={action}><span className="avatar">{name[0]}</span><span><b>{action}</b><small>{name}</small></span><time>{time}</time></div>)}</div></article>
    </>
  );
}

const emptyProductForm = { name: "", code: "", category: "خدمة أساسية" as Product["category"], description: "", price: 300, capacity: 10, status: "مسودة" as Product["status"] };

function ProductManagement({ products, setProducts }: { products: Product[]; setProducts: React.Dispatch<React.SetStateAction<Product[]>> }) {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("الكل");
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [form, setForm] = useState(emptyProductForm);
  const [notice, setNotice] = useState("");
  const visibleProducts = useMemo(() => products.filter((product) => {
    const matchesSearch = product.name.includes(search.trim()) || product.code.toLowerCase().includes(search.trim().toLowerCase());
    return matchesSearch && (statusFilter === "الكل" || product.status === statusFilter);
  }), [products, search, statusFilter]);
  const activeCount = products.filter((product) => product.status === "نشط").length;
  const totalOrders = products.reduce((total, product) => total + product.orders, 0);

  const openCreate = () => {
    setEditingId(null);
    setForm({ ...emptyProductForm, code: `SRV-${String(products.length + 1).padStart(3, "0")}` });
    setShowForm(true);
  };

  const openEdit = (product: Product) => {
    setEditingId(product.id);
    setForm({ name: product.name, code: product.code, category: product.category, description: product.description, price: product.price, capacity: product.capacity, status: product.status });
    setShowForm(true);
  };

  const saveProduct = (event: FormEvent) => {
    event.preventDefault();
    if (!form.name.trim() || !form.code.trim() || form.price < 0 || form.capacity < 1) return;
    if (editingId) {
      setProducts((current) => current.map((product) => product.id === editingId ? { ...product, ...form, name: form.name.trim(), code: form.code.trim().toUpperCase() } : product));
      setNotice("تم تحديث الخدمة وربط السعر الجديد بالنظام");
    } else {
      setProducts((current) => [...current, { ...form, id: Date.now(), name: form.name.trim(), code: form.code.trim().toUpperCase(), orders: 0, icon: form.category === "إضافة" ? "+" : form.category === "باقة" ? "✦" : "◇" }]);
      setNotice("تمت إضافة الخدمة الجديدة بنجاح");
    }
    setShowForm(false);
    window.setTimeout(() => setNotice(""), 2600);
  };

  const toggleProduct = (id: number) => setProducts((current) => current.map((product) => product.id === id ? { ...product, status: product.status === "نشط" ? "مسودة" : "نشط" } : product));

  return (
    <>
      <div className="product-summary">
        <article><i>▤</i><span><small>إجمالي الخدمات</small><strong>{products.length}</strong><em>منتجات وباقات</em></span></article>
        <article><i>✓</i><span><small>خدمات منشورة</small><strong>{activeCount}</strong><em>متاحة للعملاء الآن</em></span></article>
        <article><i>◎</i><span><small>إجمالي الطلبات</small><strong>{totalOrders}</strong><em>عبر جميع الخدمات</em></span></article>
        <article><i>ر.س</i><span><small>سعر عمرة البدل</small><strong>{products.find((product) => product.name === "عمرة البدل")?.price ?? 300}</strong><em>مرتبط بالديمو والدفع</em></span></article>
      </div>

      <article className="dashboard-card product-catalog">
        <div className="catalog-heading">
          <div><h3>كتالوج المنتجات والخدمات</h3><p>إدارة ما يظهر للعملاء في واتساب ومسار الحجز والدفع</p></div>
          <div><label className="catalog-search">⌕<input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="ابحث عن خدمة..." aria-label="البحث في المنتجات" /></label><select value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)} aria-label="تصفية حالة المنتجات"><option>الكل</option><option>نشط</option><option>مسودة</option><option>متوقف</option></select><button className="solid-small" onClick={openCreate}>+ إضافة خدمة جديدة</button></div>
        </div>

        {showForm && (
          <form className="product-form" onSubmit={saveProduct}>
            <div className="product-form-title"><span><i>{editingId ? "✎" : "+"}</i><b>{editingId ? "تعديل الخدمة" : "إضافة خدمة جديدة"}</b><small>أدخل بيانات الخدمة التي ستظهر في لوحة التحكم ومسارات البيع</small></span><button type="button" onClick={() => setShowForm(false)} aria-label="إغلاق نموذج المنتج">×</button></div>
            <div className="product-form-grid">
              <label><span>اسم الخدمة</span><input value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} placeholder="مثال: باقة التوثيق المميز" required /></label>
              <label><span>رمز الخدمة</span><input value={form.code} onChange={(event) => setForm({ ...form, code: event.target.value })} placeholder="SRV-005" required /></label>
              <label><span>الفئة</span><select value={form.category} onChange={(event) => setForm({ ...form, category: event.target.value as Product["category"] })}><option>خدمة أساسية</option><option>إضافة</option><option>باقة</option></select></label>
              <label><span>السعر (ريال)</span><input type="number" min="0" value={form.price} onChange={(event) => setForm({ ...form, price: Number(event.target.value) })} required /></label>
              <label><span>الطاقة اليومية</span><input type="number" min="1" value={form.capacity} onChange={(event) => setForm({ ...form, capacity: Number(event.target.value) })} required /></label>
              <label><span>حالة النشر</span><select value={form.status} onChange={(event) => setForm({ ...form, status: event.target.value as Product["status"] })}><option>نشط</option><option>مسودة</option><option>متوقف</option></select></label>
              <label className="product-description"><span>وصف الخدمة</span><textarea value={form.description} onChange={(event) => setForm({ ...form, description: event.target.value })} placeholder="وصف مختصر وواضح للخدمة..." required /></label>
            </div>
            <div className="product-form-actions"><button type="button" onClick={() => setShowForm(false)}>إلغاء</button><button className="save-product" type="submit">{editingId ? "حفظ التغييرات" : "إضافة الخدمة"}</button></div>
          </form>
        )}

        <div className="product-grid">
          {visibleProducts.map((product) => (
            <article className={`product-card ${product.status !== "نشط" ? "muted" : ""}`} key={product.id}>
              <div className="product-card-top"><span className="product-icon">{product.icon}</span><span className={`product-state ${product.status === "نشط" ? "active" : product.status === "متوقف" ? "stopped" : ""}`}><i />{product.status}</span><button aria-label={`تعديل ${product.name}`} onClick={() => openEdit(product)}>✎</button></div>
              <span className="product-category">{product.category} • {product.code}</span>
              <h4>{product.name}</h4><p>{product.description}</p>
              <div className="product-price"><strong>{product.price.toLocaleString("ar-SA")} <small>ريال</small></strong><span><b>{product.capacity}</b> طلب/يوم</span></div>
              <div className="product-performance"><span><small>الطلبات</small><b>{product.orders}</b></span><span><small>الإيراد</small><b>{(product.orders * product.price).toLocaleString("ar-SA")} ر.س</b></span></div>
              <div className="product-card-actions"><label className="product-switch"><input type="checkbox" checked={product.status === "نشط"} onChange={() => toggleProduct(product.id)} aria-label={`تفعيل ${product.name}`} /><i /><span>{product.status === "نشط" ? "منشورة للعملاء" : "غير منشورة"}</span></label><button onClick={() => openEdit(product)}>إدارة</button></div>
            </article>
          ))}
        </div>
        {visibleProducts.length === 0 && <div className="empty-products"><i>⌕</i><b>لا توجد خدمات مطابقة</b><span>غيّر البحث أو حالة التصفية لعرض النتائج.</span></div>}
      </article>
      {notice && <div className="product-toast">✓ {notice}</div>}
    </>
  );
}

type IntegrationId = "payment" | "whatsapp_api" | "openai";

const integrationCatalog: Array<{ id: IntegrationId; name: string; provider: string; icon: string; color: string; description: string }> = [
  { id: "payment", name: "بوابة الدفع", provider: "Payment API", icon: "ر.س", color: "blue", description: "إنشاء روابط الدفع واستقبال تأكيد العمليات والاسترداد." },
  { id: "whatsapp_api", name: "WhatsApp Business", provider: "Meta Cloud API", icon: "◍", color: "green", description: "إرسال واستقبال الرسائل والقوالب وتحديثات الطلبات." },
  { id: "openai", name: "OpenAI / ChatGPT", provider: "Responses API", icon: "✦", color: "purple", description: "تشغيل المساعد الذكي وتصنيف النوايا وصياغة الردود." },
];

function IntegrationsHub() {
  const [activeId, setActiveId] = useState<IntegrationId>("payment");
  const [mode, setMode] = useState<"اختبار" | "إنتاج">("اختبار");
  const [showSecrets, setShowSecrets] = useState(false);
  const [testing, setTesting] = useState<IntegrationId | null>(null);
  const [notice, setNotice] = useState("");
  const [checked, setChecked] = useState<Record<IntegrationId, boolean>>({ payment: false, whatsapp_api: false, openai: false });
  const [fields, setFields] = useState({
    paymentProvider: "بوابة مخصصة", paymentPublicKey: "", paymentSecretKey: "", paymentWebhookSecret: "", captureMode: "تأكيد تلقائي",
    whatsappBusinessId: "", whatsappPhoneId: "", whatsappAppKey: "", whatsappAppSecret: "", whatsappToken: "", whatsappVerifyToken: "", whatsappVersion: "v24.0",
    openaiKey: "", openaiProject: "", openaiModel: "يُضبط في OPENAI_MODEL", openaiStore: "معطل", openaiInstructions: "الرد فقط في نطاق خدمات عمرة البدل والفتاوى المعتمدة والحجوزات.",
  });
  const activeIntegration = integrationCatalog.find((integration) => integration.id === activeId)!;
  const updateField = (field: keyof typeof fields, value: string) => setFields((current) => ({ ...current, [field]: value }));

  const testConnection = async () => {
    const provider = activeId;
    setTesting(provider);
    try {
      const response = await fetch(`/api/integrations/status?provider=${provider}`, { cache: "no-store" });
      const result = await response.json() as { configured?: boolean; missing?: string[]; error?: string };
      if (!response.ok) throw new Error(result.error || "تعذر فحص إعداد الخادم");
      setChecked((current) => ({ ...current, [provider]: Boolean(result.configured) }));
      setNotice(result.configured ? `تكامل ${activeIntegration.name} مهيأ على الخادم وجاهز للاختبار الحي` : `مسار الخادم يعمل، وينقص التكامل: ${(result.missing || []).join("، ")}`);
    } catch (error) {
      setChecked((current) => ({ ...current, [provider]: false }));
      setNotice(error instanceof Error ? error.message : "تعذر فحص إعداد الخادم");
    } finally {
      setTesting(null);
      window.setTimeout(() => setNotice(""), 5200);
    }
  };

  const saveConfiguration = (event: FormEvent) => {
    event.preventDefault();
    setNotice("لأمان الحساب لم تُرسل القيم من المتصفح. يضيف الفريق المفاتيح كأسرار خادم وفق ملف .env.example.");
    window.setTimeout(() => setNotice(""), 3800);
  };

  return (
    <>
      <div className="integration-overview">
        <div className="integration-overview-title"><i>⌘</i><span><b>مركز التكاملات</b><small>إدارة جميع قنوات النظام من مكان واحد</small></span></div>
        <div><b>3</b><span>تكاملات جاهزة للإعداد</span></div><div><b>{Object.values(checked).filter(Boolean).length}</b><span>تكاملات مهيأة</span></div><div><b>99.9%</b><span>هدف استقرار الخدمة</span></div>
        <label className="environment-switch"><span><small>بيئة التشغيل</small><b>{mode}</b></span><select value={mode} onChange={(event) => setMode(event.target.value as "اختبار" | "إنتاج")} aria-label="بيئة تشغيل التكاملات"><option>اختبار</option><option>إنتاج</option></select></label>
      </div>

      <div className="integration-cards">
        {integrationCatalog.map((integration) => (
          <button className={`integration-card ${activeId === integration.id ? "selected" : ""}`} key={integration.id} onClick={() => setActiveId(integration.id)}>
            <span className={`integration-logo ${integration.color}`}>{integration.icon}</span>
            <span><small>{integration.provider}</small><b>{integration.name}</b><em>{integration.description}</em></span>
            <i className={`connection-state ${checked[integration.id] ? "checked" : ""}`}><span />{checked[integration.id] ? "مهيأ على الخادم" : "بانتظار الأسرار"}</i>
            <strong>إدارة الربط ←</strong>
          </button>
        ))}
      </div>

      <div className="integration-workspace">
        <form className="dashboard-card api-config-card" onSubmit={saveConfiguration}>
          <div className="api-config-head"><div><span className={`integration-logo ${activeIntegration.color}`}>{activeIntegration.icon}</span><span><small>{activeIntegration.provider}</small><h3>إعداد {activeIntegration.name}</h3><p>أدخل القيم للمراجعة البصرية، واضبط الأسرار فعليًا على الخادم ثم افحص الجاهزية.</p></span></div><span className="demo-config-badge">جاهز للربط</span></div>

          <div className="api-security-note"><i>⌾</i><span><b>حماية بيانات الاتصال</b><small>لا تعرض المفاتيح السرية في المتصفح. في التشغيل الفعلي تحفظ القيم المشفرة على الخادم أو مدير الأسرار.</small></span><button type="button" onClick={() => setShowSecrets((current) => !current)}>{showSecrets ? "إخفاء القيم" : "إظهار القيم"}</button></div>

          {activeId === "payment" && (
            <div className="api-form-grid">
              <label><span>مزود بوابة الدفع</span><select value={fields.paymentProvider} onChange={(event) => updateField("paymentProvider", event.target.value)}><option>بوابة مخصصة</option><option>Moyasar</option><option>HyperPay</option><option>Tap Payments</option><option>MyFatoorah</option></select><small>اختر المزود المتعاقد معه</small></label>
              <label><span>المفتاح العام</span><input value={fields.paymentPublicKey} onChange={(event) => updateField("paymentPublicKey", event.target.value)} placeholder="pk_test_••••••••" /><small>يستخدم لإنشاء جلسة الدفع</small></label>
              <label><span>المفتاح السري</span><input type={showSecrets ? "text" : "password"} value={fields.paymentSecretKey} onChange={(event) => updateField("paymentSecretKey", event.target.value)} placeholder="sk_test_••••••••" /><small>يُحفظ على الخادم فقط</small></label>
              <label><span>Webhook Secret</span><input type={showSecrets ? "text" : "password"} value={fields.paymentWebhookSecret} onChange={(event) => updateField("paymentWebhookSecret", event.target.value)} placeholder="whsec_••••••••" /><small>للتحقق من صحة إشعارات الدفع</small></label>
              <label><span>طريقة تأكيد العملية</span><select value={fields.captureMode} onChange={(event) => updateField("captureMode", event.target.value)}><option>تأكيد تلقائي</option><option>مراجعة يدوية</option></select><small>يمكن تعليق العملية للمراجعة</small></label>
              <label><span>رابط العودة بعد الدفع</span><input readOnly value="PAYMENT_CALLBACK_URL" /><small>يضبط كمتغير بيئة حسب النطاق النهائي</small></label>
            </div>
          )}

          {activeId === "whatsapp_api" && (
            <div className="api-form-grid">
              <label><span>WhatsApp Business Account ID</span><input value={fields.whatsappBusinessId} onChange={(event) => updateField("whatsappBusinessId", event.target.value)} placeholder="123456789012345" /><small>معرّف حساب النشاط في Meta</small></label>
              <label><span>Phone Number ID</span><input value={fields.whatsappPhoneId} onChange={(event) => updateField("whatsappPhoneId", event.target.value)} placeholder="987654321098765" /><small>معرّف رقم واتساب المرسل</small></label>
              <label><span>App ID / App Key</span><input value={fields.whatsappAppKey} onChange={(event) => updateField("whatsappAppKey", event.target.value)} placeholder="123456789012345" /><small>App ID من الإعدادات الأساسية لتطبيق Meta</small></label>
              <label><span>App Secret</span><input type={showSecrets ? "text" : "password"} value={fields.whatsappAppSecret} onChange={(event) => updateField("whatsappAppSecret", event.target.value)} placeholder="••••••••••••••••" /><small>يُحفظ مشفّرًا ويستخدم للتحقق من توقيع Webhook</small></label>
              <label><span>Access Token</span><input type={showSecrets ? "text" : "password"} value={fields.whatsappToken} onChange={(event) => updateField("whatsappToken", event.target.value)} placeholder="EAA••••••••" /><small>رمز وصول دائم لحساب النظام</small></label>
              <label><span>Webhook Verify Token</span><input type={showSecrets ? "text" : "password"} value={fields.whatsappVerifyToken} onChange={(event) => updateField("whatsappVerifyToken", event.target.value)} placeholder="قيمة تحقق خاصة بك" /><small>يستخدم أثناء تفعيل Webhook</small></label>
              <label><span>إصدار Graph API</span><select value={fields.whatsappVersion} onChange={(event) => updateField("whatsappVersion", event.target.value)}><option>v24.0</option><option>v23.0</option></select><small>راجع الإصدار المعتمد في حساب Meta</small></label>
              <label><span>Webhook URL</span><input readOnly value="/api/whatsapp/webhook" /><small>أضف الرابط الكامل للنطاق داخل إعدادات Meta</small></label>
            </div>
          )}

          {activeId === "openai" && (
            <div className="api-form-grid openai-form">
              <label><span>OpenAI API Key</span><input type={showSecrets ? "text" : "password"} value={fields.openaiKey} onChange={(event) => updateField("openaiKey", event.target.value)} placeholder="sk-proj-••••••••" /><small>مفتاح مشروع OpenAI — لا يُكشف للمتصفح</small></label>
              <label><span>Project ID</span><input value={fields.openaiProject} onChange={(event) => updateField("openaiProject", event.target.value)} placeholder="proj_••••••••" /><small>اختياري عند وجود أكثر من مشروع</small></label>
              <label><span>النموذج</span><select value={fields.openaiModel} onChange={(event) => updateField("openaiModel", event.target.value)}><option>يُضبط في OPENAI_MODEL</option><option>نموذج المشروع المعتمد</option></select><small>يحدده الفريق من النماذج المتاحة في مشروع OpenAI</small></label>
              <label><span>واجهة API</span><input readOnly value="Responses API" /><small>الواجهة الموصى بها للمشاريع الجديدة</small></label>
              <label><span>تخزين الاستجابات</span><select value={fields.openaiStore} onChange={(event) => updateField("openaiStore", event.target.value)}><option>معطل</option><option>مفعّل</option></select><small>الإعداد المقترح للديمو: store=false</small></label>
              <label className="api-instructions"><span>تعليمات المساعد</span><textarea value={fields.openaiInstructions} onChange={(event) => updateField("openaiInstructions", event.target.value)} /><small>تحدد نطاق الردود وقواعد التحويل للموظف</small></label>
            </div>
          )}

          <div className="api-webhook-events">
            <div><b>الأحداث المفعلة</b><small>حدد ما يستقبله النظام من هذا التكامل</small></div>
            {(activeId === "payment" ? ["payment.succeeded", "payment.failed", "refund.completed"] : activeId === "whatsapp_api" ? ["messages", "message_status", "template_status"] : ["response.completed", "response.failed", "rate_limit"]).map((eventName) => <label key={eventName}><input type="checkbox" defaultChecked /><i>✓</i><span>{eventName}</span></label>)}
          </div>

          <div className="api-form-actions"><button type="button" className="test-api" onClick={testConnection} disabled={testing === activeId}>{testing === activeId ? "جارٍ فحص الإعدادات..." : "◎ اختبار الاتصال"}</button><button type="submit" className="save-api">حفظ الإعدادات</button></div>
        </form>

        <aside className="integration-side">
          <article className="dashboard-card connection-health"><div className="card-heading"><div><h3>حالة الربط</h3><p>فحص المكونات المطلوبة</p></div></div>{[["بيانات المصادقة",checked[activeId] ? "تم الفحص" : "بانتظار الإعداد"],["عنوان Webhook","جاهز"],["توقيع الأحداث","مفعّل"],["إعادة المحاولة","3 محاولات"]].map(([label,value],index) => <div className="health-check" key={label}><i className={index > 0 || checked[activeId] ? "ok" : ""}>{index > 0 || checked[activeId] ? "✓" : "!"}</i><span><b>{label}</b><small>{value}</small></span></div>)}<div className="health-score"><span><b>{checked[activeId] ? "100%" : "75%"}</b><small>جاهزية الإعداد</small></span><div><i style={{ width: checked[activeId] ? "100%" : "75%" }} /></div></div></article>
          <article className="dashboard-card webhook-log"><div className="card-heading"><div><h3>آخر أحداث Webhook</h3><p>بيانات تجريبية</p></div><button>عرض الكل</button></div>{[["payment.succeeded","200 OK","منذ 4 دقائق"],["messages.received","200 OK","منذ 9 دقائق"],["response.completed","200 OK","منذ 12 دقيقة"]].map(([eventName,status,time]) => <div className="webhook-event" key={eventName}><i>↙</i><span><b>{eventName}</b><small>{time}</small></span><em>{status}</em></div>)}</article>
          <article className="dashboard-card launch-checklist"><b>قبل الانتقال للإنتاج</b>{["استخدام مفاتيح إنتاج منفصلة","تفعيل التحقق من توقيع Webhook","تحديد حدود الإنفاق والتنبيهات","اختبار الفشل وإعادة المحاولة"].map((item) => <span key={item}><i>□</i>{item}</span>)}</article>
        </aside>
      </div>
      {notice && <div className="integration-toast">✓ {notice}</div>}
    </>
  );
}

function downloadCsv(filename: string, rows: string[][]) {
  const escapeCell = (cell: string) => `"${cell.replace(/"/g, '""')}"`;
  const csv = `\uFEFF${rows.map((row) => row.map(escapeCell).join(",")).join("\n")}`;
  const url = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

function escapeHtml(value: string) {
  return value.replace(/[&<>'"]/g, (character) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "'": "&#039;", '"': "&quot;" })[character] ?? character);
}

async function downloadPdf(filename: string, report: ReportData) {
  const [{ default: html2canvas }, { jsPDF }] = await Promise.all([import("html2canvas"), import("jspdf")]);
  const generatedAt = new Intl.DateTimeFormat("ar-SA", { dateStyle: "long", timeStyle: "short" }).format(new Date());
  const reportRoot = document.createElement("section");
  reportRoot.className = "pdf-report-sheet";
  reportRoot.dir = "rtl";
  reportRoot.innerHTML = `
    <header class="pdf-report-header">
      <div class="pdf-report-brand"><span>◇</span><div><b>المعتمر</b><small>لوحة الإدارة</small></div></div>
      <div class="pdf-report-badge">تقرير إداري معتمد</div>
    </header>
    <main class="pdf-report-content">
      <div class="pdf-report-title"><div><small>التقارير / ${escapeHtml(report.title)}</small><h1>${escapeHtml(report.title)}</h1><p>${escapeHtml(report.description)}</p></div><span><small>تاريخ الإصدار</small><b>${escapeHtml(generatedAt)}</b></span></div>
      <div class="pdf-report-metrics">${report.metrics.map((metric) => `<article><small>${escapeHtml(metric.label)}</small><strong>${escapeHtml(metric.value)}</strong></article>`).join("")}</div>
      <section class="pdf-report-table-wrap"><div><h2>تفاصيل التقرير</h2><span>${report.rows.length} سجل</span></div><table><thead><tr>${report.headers.map((header) => `<th>${escapeHtml(header)}</th>`).join("")}</tr></thead><tbody>${report.rows.map((row) => `<tr>${row.map((cell) => `<td>${escapeHtml(cell)}</td>`).join("")}</tr>`).join("")}</tbody></table></section>
      <div class="pdf-report-note"><b>ملاحظة</b><span>هذا التقرير صادر من النسخة التجريبية لمنصة المعتمر، وتُحدّث بيانات النسخة التشغيلية من قاعدة البيانات مباشرة.</span></div>
    </main>
    <footer class="pdf-report-footer"><span>منصة المعتمر • تقرير سري للاستخدام الإداري</span><span>almoatamer.sa</span></footer>`;
  document.body.appendChild(reportRoot);
  try {
    await document.fonts.ready;
    const canvas = await html2canvas(reportRoot, { scale: 2, backgroundColor: "#f3f6f8", logging: false, useCORS: true });
    const pdf = new jsPDF({ orientation: "landscape", unit: "mm", format: "a4", compress: true });
    const pageWidth = 297;
    const pageHeight = 210;
    const margin = 9;
    const printableWidth = pageWidth - margin * 2;
    const printableHeight = pageHeight - margin * 2;
    const pagePixelHeight = Math.floor(canvas.width * (printableHeight / printableWidth));
    let offset = 0;
    let page = 0;
    while (offset < canvas.height) {
      const sliceHeight = Math.min(pagePixelHeight, canvas.height - offset);
      const pageCanvas = document.createElement("canvas");
      pageCanvas.width = canvas.width;
      pageCanvas.height = sliceHeight;
      pageCanvas.getContext("2d")?.drawImage(canvas, 0, offset, canvas.width, sliceHeight, 0, 0, canvas.width, sliceHeight);
      if (page > 0) pdf.addPage("a4", "landscape");
      const renderedHeight = sliceHeight * (printableWidth / canvas.width);
      pdf.addImage(pageCanvas.toDataURL("image/jpeg", 0.94), "JPEG", margin, margin, printableWidth, renderedHeight, undefined, "FAST");
      offset += sliceHeight;
      page += 1;
    }
    pdf.save(filename);
  } finally {
    reportRoot.remove();
  }
}

function ConversationTable() {
  return (
    <div className="table-wrap">
      <table>
        <thead><tr><th>العميل</th><th>موضوع المحادثة</th><th>الحالة</th><th>آخر نشاط</th><th /></tr></thead>
        <tbody>{conversations.map((item) => (
          <tr key={item.phone}>
            <td><span className="avatar">{item.name[0]}</span><span><b>{item.name}</b><small>{item.phone}</small></span></td>
            <td>{item.topic}</td>
            <td><span className={`table-status ${item.status === "محولة" ? "orange" : item.status === "أجاب المساعد" ? "blue" : "green"}`}>{item.status}</span></td>
            <td>{item.time}</td><td><button className="row-action">عرض</button></td>
          </tr>
        ))}</tbody>
      </table>
    </div>
  );
}

function CustomerServiceDepartment() {
  const queue = [
    { customer: "أحمد محمد", subject: "تعديل موعد تنفيذ العمرة", priority: "عاجلة", owner: "سارة", wait: "3 دقائق" },
    { customer: "عبدالله عمر", subject: "متابعة شهادة الإتمام", priority: "متوسطة", owner: "خالد", wait: "7 دقائق" },
    { customer: "محمود السيد", subject: "استفسار عن حالة الدفع", priority: "متوسطة", owner: "نورة", wait: "11 دقيقة" },
    { customer: "محمد علي", subject: "طلب التحدث مع موظف", priority: "عادية", owner: "غير مسند", wait: "14 دقيقة" },
  ];
  return (
    <>
      <div className="department-kpis">
        {[['المحادثات المفتوحة','18','6 تنتظر موظف','◌'],['متوسط زمن الرد','1:42','أقل من المستهدف','◷'],['رضا العملاء','94%','من 126 تقييمًا','★'],['تم الحل اليوم','87','بنسبة 91%','✓']].map(([label,value,note,icon]) => <article className="dept-kpi" key={label}><i>{icon}</i><span><small>{label}</small><strong>{value}</strong><em>{note}</em></span></article>)}
      </div>
      <div className="support-grid">
        <article className="dashboard-card support-queue">
          <div className="card-heading"><div><h3>قائمة انتظار خدمة العملاء</h3><p>مرتبة حسب الأولوية ووقت الانتظار</p></div><button className="solid-small">توزيع تلقائي</button></div>
          <div className="queue-list">{queue.map((item) => <div className="queue-item" key={item.customer}><span className="avatar">{item.customer[0]}</span><div><b>{item.customer}</b><small>{item.subject}</small></div><em className={`priority-pill ${item.priority === 'عاجلة' ? 'urgent' : item.priority === 'متوسطة' ? 'medium' : ''}`}>{item.priority}</em><span className="queue-owner"><small>الموظف</small>{item.owner}</span><span className="queue-wait"><small>الانتظار</small>{item.wait}</span><button>فتح</button></div>)}</div>
        </article>
        <article className="dashboard-card agent-roster">
          <div className="card-heading"><div><h3>فريق خدمة العملاء</h3><p>حالة الموظفين الآن</p></div></div>
          {[['سارة أحمد','متاحة','12','96%'],['خالد محمد','في محادثة','9','93%'],['نورة علي','في محادثة','11','95%'],['عمر حسن','استراحة','8','91%']].map(([name,status,handled,rating]) => <div className="agent-card" key={name}><span className="avatar">{name[0]}</span><div><b>{name}</b><small><i className={status === 'متاحة' ? 'online' : status === 'استراحة' ? 'away' : ''} />{status}</small></div><span><small>محادثات</small>{handled}</span><span><small>الرضا</small>{rating}</span></div>)}
          <div className="sla-box"><b>اتفاقية مستوى الخدمة</b><span>92% من المحادثات تم الرد عليها خلال أقل من دقيقتين</span><div><i /></div></div>
        </article>
      </div>
    </>
  );
}

function SalesDepartment() {
  const leads = [
    { name: "أحمد محمد", source: "إعلان Google", stage: "رابط الدفع", value: "300 ر.س", action: "متابعة الآن" },
    { name: "عبدالرحمن علي", source: "واتساب مباشر", stage: "اختار الموعد", value: "300 ر.س", action: "إرسال الرابط" },
    { name: "محمد عبدالله", source: "بحث عضوي", stage: "استفسار أولي", value: "300 ر.س", action: "بدء المحادثة" },
    { name: "محمود حسن", source: "إحالة عميل", stage: "دفع مكتمل", value: "300 ر.س", action: "عرض الطلب" },
  ];
  return (
    <>
      <div className="department-kpis sales-kpis">
        {[['المبيعات اليوم','10,800 ر.س','36 طلبًا مكتملًا','◈'],['فرص المبيعات','42','بقيمة 12,600 ر.س','◎'],['معدل التحويل','24.3%','+3.8% هذا الأسبوع','↗'],['طلبات لم تكمل الدفع','12','3 عالية الاحتمال','!']].map(([label,value,note,icon]) => <article className="dept-kpi" key={label}><i>{icon}</i><span><small>{label}</small><strong>{value}</strong><em>{note}</em></span></article>)}
      </div>
      <article className="dashboard-card sales-funnel-card">
        <div className="card-heading"><div><h3>مسار مبيعات عمرة البدل</h3><p>تحويل العميل من أول محادثة حتى الدفع</p></div><button>آخر 30 يومًا⌄</button></div>
        <div className="sales-funnel">{[['بدأ المحادثة','148','100%'],['استفسر عن الخدمة','96','65%'],['اختار موعدًا','61','41%'],['فتح رابط الدفع','48','32%'],['أكمل الدفع','36','24%']].map(([label,value,rate],index) => <div className="funnel-stage" key={label} style={{'--funnel-width':`${100-index*13}%`} as React.CSSProperties}><span><b>{label}</b><small>{rate}</small></span><strong>{value}</strong></div>)}</div>
      </article>
      <article className="dashboard-card lead-board">
        <div className="card-heading"><div><h3>العملاء المحتملون والمتابعات</h3><p>الأولوية للعملاء الأقرب لإتمام الدفع</p></div><button className="solid-small">+ إضافة فرصة</button></div>
        <div className="table-wrap"><table><thead><tr><th>العميل</th><th>المصدر</th><th>مرحلة البيع</th><th>القيمة المتوقعة</th><th>الإجراء التالي</th></tr></thead><tbody>{leads.map(item => <tr key={item.name}><td><span className="avatar">{item.name[0]}</span><span><b>{item.name}</b><small>آخر تواصل اليوم</small></span></td><td>{item.source}</td><td><span className="sales-stage">{item.stage}</span></td><td><b className="sales-amount">{item.value}</b></td><td><button className="row-action">{item.action}</button></td></tr>)}</tbody></table></div>
      </article>
    </>
  );
}

function AdminContent({ section, messages, setMessages, products, setProducts, onDownload }: { section: AdminSection; messages: Message[]; setMessages: React.Dispatch<React.SetStateAction<Message[]>>; products: Product[]; setProducts: React.Dispatch<React.SetStateAction<Product[]>>; onDownload: (format?: ReportFormat) => void }) {
  if (section === "overview") return <Overview />;
  if (section === "whatsapp") return <WhatsAppInbox messages={messages} setMessages={setMessages} />;
  if (section === "customer_service") return <CustomerServiceDepartment />;
  if (section === "sales") return <SalesDepartment />;
  if (section === "products") return <ProductManagement products={products} setProducts={setProducts} />;
  if (section === "conversations") return <article className="dashboard-card full-card"><div className="card-heading"><div><h3>كل المحادثات</h3><p>148 محادثة اليوم — 6 تحتاج متابعة</p></div><button onClick={() => onDownload("pdf")}>⇩ تحميل PDF</button></div><ConversationTable /></article>;
  if (section === "bookings") return (
    <article className="dashboard-card full-card">
      <div className="card-heading"><div><h3>الحجوزات والمواعيد</h3><p>الطاقة اليومية والحجوزات القادمة</p></div><button className="solid-small">+ إضافة موعد</button></div>
      <div className="booking-admin-grid">{dates.map((date, index) => <div className="admin-date" key={date.date}><span>{date.day}</span><strong>{date.date}</strong><div><b>{12 - index * 2} محجوز</b><em>{date.slots} متاح</em></div><button>إدارة اليوم</button></div>)}</div>
      <div className="capacity-note"><b>الطاقة الاستيعابية</b><span>يتم إغلاق اليوم تلقائيًا عند اكتمال العدد المحدد، مع منع الحجوزات المكررة.</span><i>مفعّل</i></div>
      <div className="order-lifecycle"><b>مسار الطلب المعتمد</b><span>اسم المعتمر عنه</span><i>←</i><span>اختيار اليوم</span><i>←</i><span>الدفع</span><i>←</i><span>تنفيذ العمرة</span><i>←</i><span>إرسال شهادة الإتمام</span></div>
    </article>
  );
  if (section === "team") return <TeamPermissions />;
  if (section === "integrations") return <IntegrationsHub />;
  if (section === "fatwas") return (
    <article className="dashboard-card full-card">
      <div className="card-heading"><div><h3>قاعدة الفتاوى المعتمدة</h3><p>المساعد لا يستخدم أي إجابة شرعية خارج هذه القاعدة</p></div><button className="solid-small">+ إضافة فتوى</button></div>
      <div className="fatwa-admin-card"><span className="verified-icon">✓</span><div><b>هل تجوز عمرة البدل؟</b><p>تجوز عن المتوفى أو العاجز عجزًا دائمًا وفق الضوابط الواردة في النص المعتمد.</p><small>المصدر: يحتاج إدخال المرجع الشرعي النهائي قبل الإطلاق</small></div><em>للمراجعة</em><button>تعديل</button></div>
      <div className="fatwa-admin-card"><span className="verified-icon">✓</span><div><b>هل يمكن أداء عمرة بدل عن شخص حي؟</b><p>يعتمد الرد فقط على حالة العجز الدائم والتفاصيل الواردة في الفتوى المعتمدة.</p><small>المصدر: يحتاج إدخال المرجع الشرعي النهائي قبل الإطلاق</small></div><em>مسودة</em><button>تعديل</button></div>
    </article>
  );
  return (
    <article className="dashboard-card full-card">
      <div className="card-heading"><div><h3>ضوابط المساعد</h3><p>إعدادات الأمان ونطاق المحادثة</p></div><button className="solid-small">حفظ التغييرات</button></div>
      <div className="settings-list">
        {[
          ["الالتزام بالفتاوى المعتمدة فقط", "منع المساعد من الاجتهاد أو توليد فتوى غير موجودة"],
          ["حظر السياسة والطائفية", "الاعتذار بلطف وإعادة العميل إلى خدمات عمرة البدل"],
          ["التحويل التلقائي للموظف", "عند عدم فهم السؤال أو طلب العميل التواصل البشري"],
          ["تسجيل المحادثات والتقارير", "حفظ الطلبات وقياس جودة الردود مع حماية الخصوصية"],
        ].map(([title, description]) => <label className="setting-row" key={title}><span><b>{title}</b><small>{description}</small></span><input type="checkbox" defaultChecked /><i /></label>)}
      </div>
    </article>
  );
}

export function AdminDashboard({ onBack, messages, setMessages, products, setProducts }: { onBack: () => void; messages: Message[]; setMessages: React.Dispatch<React.SetStateAction<Message[]>>; products: Product[]; setProducts: React.Dispatch<React.SetStateAction<Product[]>> }) {
  const [section, setSection] = useState<AdminSection>("overview");
  const [reportNotice, setReportNotice] = useState<ReportFormat | "">("");
  const [reportLoading, setReportLoading] = useState<ReportFormat | "">("");
  const [reportError, setReportError] = useState("");
  const sectionTitle = useMemo(() => ({ overview: "مركز العمليات", whatsapp: "صندوق واتساب", customer_service: "خدمة العملاء", sales: "المبيعات", products: "المنتجات والخدمات", conversations: "المحادثات", bookings: "الحجوزات", team: "الموظفون والصلاحيات", fatwas: "الفتاوى", integrations: "التكاملات و API", settings: "الإعدادات" })[section], [section]);
  const sidebar: { id: AdminSection; label: string; icon: string }[] = [
    { id: "overview", label: "مركز العمليات", icon: "▦" },
    { id: "whatsapp", label: "صندوق واتساب", icon: "◍" },
    { id: "customer_service", label: "خدمة العملاء", icon: "◉" },
    { id: "sales", label: "المبيعات", icon: "↗" },
    { id: "products", label: "المنتجات والخدمات", icon: "▤" },
    { id: "conversations", label: "المحادثات", icon: "◌" },
    { id: "bookings", label: "الحجوزات", icon: "□" },
    { id: "team", label: "الموظفون والصلاحيات", icon: "♙" },
    { id: "fatwas", label: "الفتاوى المعتمدة", icon: "✓" },
    { id: "integrations", label: "التكاملات و API", icon: "⌘" },
    { id: "settings", label: "الإعدادات والضوابط", icon: "⚙" },
  ];
  const getReportData = (): ReportData => {
    if (section === "overview") return { title: sectionTitle, description: "ملخص الأداء التشغيلي وتكاملات النظام", metrics: [{ label: "المحادثات اليوم", value: "148" }, { label: "الحجوزات المؤكدة", value: "36" }, { label: "الرد الآلي", value: "87%" }, { label: "التحويل لموظف", value: "13%" }], headers: ["الخدمة", "الحالة", "آخر تحديث"], rows: [["صندوق واتساب", "تجريبي وجاهز", "الآن"], ["بوابة الدفع", "متصل", "الآن"], ["محرك الشهادات", "متصل", "الآن"], ["WhatsApp Cloud API", "ينتظر بيانات Meta", "يتطلب إعداد"]] };
    if (section === "whatsapp") return { title: sectionTitle, description: "محادثات العملاء الواردة عبر قناة واتساب", metrics: [{ label: "محادثات اليوم", value: "148" }, { label: "غير مقروءة", value: "4" }, { label: "مسندة لي", value: "7" }, { label: "متوسط الرد", value: "1:42" }], headers: ["العميل", "رقم الاتصال", "الموضوع", "الحالة"], rows: conversations.map((item) => [item.name, item.phone, item.topic, item.status]) };
    if (section === "customer_service") return { title: sectionTitle, description: "أداء فريق خدمة العملاء وقائمة الانتظار", metrics: [{ label: "محادثات مفتوحة", value: "18" }, { label: "متوسط زمن الرد", value: "1:42" }, { label: "رضا العملاء", value: "94%" }, { label: "تم الحل اليوم", value: "87" }], headers: ["العميل", "سبب التواصل", "الأولوية", "الموظف", "الانتظار"], rows: [["أحمد محمد", "تعديل موعد تنفيذ العمرة", "عاجلة", "سارة", "3 دقائق"], ["عبدالله عمر", "متابعة شهادة الإتمام", "متوسطة", "خالد", "7 دقائق"], ["محمود السيد", "حالة الدفع", "متوسطة", "نورة", "11 دقيقة"], ["محمد علي", "طلب موظف", "عادية", "غير مسند", "14 دقيقة"]] };
    if (section === "sales") return { title: sectionTitle, description: "فرص المبيعات ومسار التحويل إلى الدفع", metrics: [{ label: "المبيعات اليوم", value: "10,800 ر.س" }, { label: "فرص المبيعات", value: "42" }, { label: "معدل التحويل", value: "24.3%" }, { label: "دفع غير مكتمل", value: "12" }], headers: ["العميل", "المصدر", "المرحلة", "القيمة"], rows: [["أحمد محمد", "إعلان Google", "رابط الدفع", "300 ر.س"], ["عبدالرحمن علي", "واتساب مباشر", "اختار الموعد", "300 ر.س"], ["محمد عبدالله", "بحث عضوي", "استفسار أولي", "300 ر.س"], ["محمود حسن", "إحالة عميل", "دفع مكتمل", "300 ر.س"]] };
    if (section === "products") return { title: sectionTitle, description: "كتالوج الخدمات والأسعار والطاقة التشغيلية", metrics: [{ label: "إجمالي الخدمات", value: String(products.length) }, { label: "خدمات منشورة", value: String(products.filter((product) => product.status === "نشط").length) }, { label: "إجمالي الطلبات", value: String(products.reduce((sum, product) => sum + product.orders, 0)) }, { label: "سعر عمرة البدل", value: `${products.find((product) => product.name === "عمرة البدل")?.price ?? 300} ر.س` }], headers: ["الخدمة", "الرمز", "الفئة", "السعر", "الطاقة اليومية", "الحالة", "الطلبات"], rows: products.map((product) => [product.name, product.code, product.category, `${product.price} ر.س`, String(product.capacity), product.status, String(product.orders)]) };
    if (section === "conversations") return { title: sectionTitle, description: "سجل المحادثات الأخيرة وحالات المعالجة", metrics: [{ label: "المحادثات اليوم", value: "148" }, { label: "تحتاج متابعة", value: "6" }, { label: "أجاب المساعد", value: "87%" }, { label: "محولة لموظف", value: "13%" }], headers: ["العميل", "الموضوع", "الحالة", "آخر نشاط"], rows: conversations.map((item) => [item.name, item.topic, item.status, item.time]) };
    if (section === "bookings") return { title: sectionTitle, description: "الحجوزات القادمة والطاقة اليومية المتاحة", metrics: [{ label: "حجوزات مؤكدة", value: "36" }, { label: "متاح قريبًا", value: "24" }, { label: "متوسط الإشغال", value: "67%" }, { label: "شهادات مرسلة", value: "31" }], headers: ["اليوم", "التاريخ", "محجوز", "متاح", "الحالة"], rows: dates.map((date, index) => [date.day, date.date, String(12 - index * 2), String(date.slots), "مفتوح للحجز"]) };
    if (section === "team") return { title: sectionTitle, description: "الموظفون والأدوار وحالة الوصول للنظام", metrics: [{ label: "موظفون نشطون", value: "4" }, { label: "أدوار تشغيلية", value: "4" }, { label: "حسابات موقوفة", value: "0" }, { label: "آخر دخول", value: "11:42 ص" }], headers: ["الموظف", "البريد", "الدور", "الحالة"], rows: [["حمود الدعجاني", "hamoud@almoatamer.sa", "الإدارة", "نشط"], ["سارة أحمد", "sara@almoatamer.sa", "خدمة العملاء", "نشط"], ["خالد محمد", "khaled@almoatamer.sa", "المبيعات", "نشط"], ["نورة علي", "noura@almoatamer.sa", "العمليات", "نشط"]] };
    if (section === "fatwas") return { title: sectionTitle, description: "حالة مراجعة واعتماد قاعدة الفتاوى", metrics: [{ label: "إجمالي الفتاوى", value: "2" }, { label: "معتمدة", value: "0" }, { label: "للمراجعة", value: "1" }, { label: "مسودات", value: "1" }], headers: ["السؤال", "الحالة", "المصدر"], rows: [["هل تجوز عمرة البدل؟", "للمراجعة", "يحتاج المرجع النهائي"], ["هل يمكن أداؤها عن شخص حي؟", "مسودة", "يحتاج المرجع النهائي"]] };
    if (section === "integrations") return { title: sectionTitle, description: "حالة بوابة الدفع وواتساب وOpenAI API", metrics: [{ label: "إجمالي التكاملات", value: "3" }, { label: "اتصالات حية", value: "0" }, { label: "جاهزة للإعداد", value: "3" }, { label: "أحداث Webhook", value: "3" }], headers: ["التكامل", "المزود", "البيئة", "الحالة"], rows: [["بوابة الدفع", "Payment API", "اختبار", "غير متصل"], ["WhatsApp Business", "Meta Cloud API", "اختبار", "غير متصل"], ["OpenAI / ChatGPT", "Responses API", "اختبار", "غير متصل"]] };
    return { title: sectionTitle, description: "إعدادات الأمان ونطاق عمل المساعد", metrics: [{ label: "ضوابط مفعلة", value: "4" }, { label: "ضوابط متوقفة", value: "0" }, { label: "آخر تعديل", value: "اليوم" }, { label: "حالة النظام", value: "آمن" }], headers: ["الضابط", "الحالة", "الوصف"], rows: [["الفتاوى المعتمدة فقط", "مفعّل", "منع الاجتهاد أو توليد فتوى"], ["حظر السياسة والطائفية", "مفعّل", "إعادة العميل لنطاق الخدمة"], ["التحويل التلقائي", "مفعّل", "عند عدم الفهم أو طلب موظف"], ["تسجيل المحادثات", "مفعّل", "حفظ الطلبات وقياس الجودة"]] };
  };

  const downloadReport = async (format: ReportFormat = "pdf") => {
    const report = getReportData();
    const date = new Date().toISOString().slice(0, 10);
    setReportLoading(format);
    setReportError("");
    try {
      if (format === "pdf") await downloadPdf(`almoatamer-${section}-${date}.pdf`, report);
      else downloadCsv(`almoatamer-${section}-${date}.csv`, [["التقرير", report.title], ["تاريخ التقرير", new Intl.DateTimeFormat("ar-SA", { dateStyle: "long" }).format(new Date())], [], report.headers, ...report.rows]);
      setReportNotice(format);
      window.setTimeout(() => setReportNotice(""), 2600);
    } catch (error) {
      setReportError(error instanceof Error ? error.message : "تعذر إنشاء التقرير، حاول مرة أخرى.");
      window.setTimeout(() => setReportError(""), 5000);
    } finally {
      setReportLoading("");
    }
  };
  return (
    <main className="admin-shell" dir="rtl">
      <aside className="admin-sidebar">
        <button className="admin-brand" onClick={onBack}><BrandMark small /><span><b>المعتمر</b><small>لوحة الإدارة</small></span></button>
        <nav>{sidebar.map((item) => <button key={item.id} className={section === item.id ? "active" : ""} onClick={() => setSection(item.id)}><i>{item.icon}</i>{item.label}{item.id === "whatsapp" && <em>4</em>}{item.id === "customer_service" && <em>6</em>}{item.id === "sales" && <em className="sales-badge">12</em>}</button>)}</nav>
        <div className="sidebar-status"><StatusDot label="النظام يعمل" /><small>آخر تحديث: الآن</small></div>
        <button className="back-site" onClick={onBack}>← العودة إلى الديمو</button>
      </aside>
      <section className="admin-main">
        <header className="admin-topbar"><div className="admin-title"><span>لوحة الإدارة / {sectionTitle}</span><h1>{sectionTitle}</h1><p>بيئة تشغيل موحدة لخدمة العملاء والمبيعات والطلبات</p></div><div className="admin-tools"><span className="cloud-status"><i /> WhatsApp • تجريبي</span><div className="report-downloads"><button className="download-pdf" onClick={() => downloadReport("pdf")} disabled={Boolean(reportLoading)}>{reportLoading === "pdf" ? "جارٍ إنشاء PDF..." : "⇩ تحميل PDF"}</button><button className="download-csv" onClick={() => downloadReport("csv")} disabled={Boolean(reportLoading)}>CSV</button></div><label className="admin-search">⌕<input placeholder="بحث..." /></label><button className="notification">♢<i>3</i></button><span className="admin-user"><i>ح</i><span><b>حمود الدعجاني</b><small>المدير العام</small></span></span></div></header>
        <div className="admin-content"><AdminContent section={section} messages={messages} setMessages={setMessages} products={products} setProducts={setProducts} onDownload={downloadReport} /></div>
        {reportNotice && <div className="report-toast">✓ تم تنزيل التقرير بصيغة {reportNotice.toUpperCase()}</div>}
        {reportError && <div className="report-toast report-error">تعذر إنشاء التقرير: {reportError}</div>}
      </section>
    </main>
  );
}

export default function Home() {
  const [messages, setMessages] = useState<Message[]>(initialMessages);
  const [mainServicePrice, setMainServicePrice] = useState(300);

  useEffect(() => {
    fetch("/api/products", { cache: "no-store" }).then((response) => response.ok ? response.json() : null).then((result: { products?: Array<{ id: string; priceHalalas: number }> } | null) => {
      const service = result?.products?.find((product) => product.id === "umrah-badal");
      if (service && Number.isFinite(service.priceHalalas)) setMainServicePrice(service.priceHalalas / 100);
    }).catch(() => undefined);
  }, []);

  const startChat = () => {
    document.getElementById("chat-demo")?.scrollIntoView({ behavior: "smooth", block: "center" });
    window.setTimeout(() => (document.querySelector(".chat-input input") as HTMLInputElement | null)?.focus(), 500);
  };

  return (
    <main className="site-shell" dir="rtl">
      <header className="site-header">
        <div className="header-inner">
          <button className="brand" aria-label="الرئيسية"><BrandMark /><span>المعتمر</span></button>
          <nav>{navItems.map((item, index) => <button className={index === 0 ? "active" : ""} key={item} onClick={index === 3 ? startChat : undefined}>{item}</button>)}<button onClick={() => window.location.assign("/admin")}>لوحة الإدارة</button><button onClick={startChat}>أسعار الخدمات</button></nav>
          <StatusDot />
        </div>
      </header>

      <section className="hero">
        <div className="hero-art hero-art-one" /><div className="hero-art hero-art-two" />
        <div className="hero-inner">
          <div className="hero-copy">
            <span className="eyebrow"><i>✦</i> مساعد ذكي مخصص لخدمات عمرة البدل</span>
            <h1>مساعدك الذكي<br />لإتمام عمرة البدل بثقة</h1>
            <p>إجابات شرعية من محتوى تراجعه الجهة المختصة، حجز واضح، ومتابعة كاملة لطلبك عبر واتساب — في تجربة واحدة آمنة.</p>
            <div className="hero-buttons">
              <button className="primary-cta" onClick={startChat}><span>◌</span> ابدأ المحادثة</button>
              <button className="secondary-cta" onClick={() => window.location.assign("/admin")}><span>▦</span> دخول لوحة الإدارة</button>
            </div>
            <div className="trust-row">
              <span><i>✓</i><b>محتوى منضبط</b><small>يُنشر بعد المراجعة</small></span>
              <span><i>ϟ</i><b>حجز فوري</b><small>سريع وسهل</small></span>
              <span><i>◉</i><b>متابعة كاملة</b><small>عبر واتساب</small></span>
              <span><i>▢</i><b>خصوصيتك</b><small>محفوظة</small></span>
            </div>
          </div>
          <ChatDemo messages={messages} setMessages={setMessages} servicePrice={mainServicePrice} />
        </div>
      </section>

      <section className="demo-summary">
        <div><span>تشغيل مراقب وآمن</span><h2>رحلة واضحة من الحجز حتى الشهادة</h2><p>المواعيد والأسعار تُقرأ من الخادم، ولا يُؤكد الدفع إلا بإشعار موثق من بوابة الدفع. المساعد يحوّل الأسئلة غير المعتمدة إلى الموظف.</p></div>
        <button onClick={() => window.location.assign("/admin")}>دخول فريق العمل ←</button>
      </section>
      <section className="customer-trust" aria-label="ضمانات تجربة العميل">
        <article><b>شفافية السعر</b><p>يُثبت السعر من المنتج المنشور على الخادم ولا يمكن تغييره من المتصفح.</p></article>
        <article><b>متابعة الطلب</b><p>رقم طلب ورابط متابعة خاص من الدفع وحتى إصدار شهادة الإتمام.</p></article>
        <article><b>دعم بشري</b><p>يمكن طلب موظف، ويتوقف المساعد الآلي عند استلام الموظف للمحادثة.</p></article>
        <article><b>خصوصية وتحكم</b><p>موافقة واضحة على رسائل واتساب وإمكانية إيقاف الرسائل التسويقية.</p></article>
      </section>
      <footer className="site-footer"><div><BrandMark small /><span><b>المعتمر</b><small>خدمة عمرة البدل والمتابعة</small></span></div><nav><a href="/privacy">الخصوصية</a><a href="/terms">الشروط</a><a href="/refund-policy">الإلغاء والاسترداد</a><a href="/support">الشكاوى والدعم</a></nav><small>البيانات الشرعية والقانونية النهائية تخضع لاعتماد الجهة المشغلة قبل الإطلاق العام.</small></footer>
    </main>
  );
}
