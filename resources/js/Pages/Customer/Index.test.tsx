import { fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import CustomerApp from "./Index";

function json(body: Record<string, unknown>) {
  return Promise.resolve(new Response(JSON.stringify(body), { status: 200, headers: { "Content-Type": "application/json" } }));
}

describe("customer booking journey", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("opens the monthly calendar after identity and service consent", async () => {
    vi.stubGlobal("fetch", vi.fn((input: RequestInfo | URL) => {
      const url = String(input);
      if (url.includes("/api/availability")) return json({ ok: true, days: [] });
      return json({ ok: true, products: [{ id: "umrah-badal", code: "umrah-badal", name: "عمرة البدل", priceHalalas: 30000, dailyCapacity: 35, status: "active" }] });
    }));
    render(<CustomerApp />);
    const chat = screen.getByRole("region", { name: "ديمو محادثة مساعد المعتمر" });

    fireEvent.click(within(chat).getByRole("button", { name: "حجز موعد" }));
    fireEvent.change(within(chat).getByLabelText("اسم طالب الخدمة"), { target: { value: "أحمد محمد" } });
    fireEvent.change(within(chat).getByLabelText("رقم واتساب"), { target: { value: "966500000001" } });
    fireEvent.change(within(chat).getByLabelText("اسم المعتمر عنه"), { target: { value: "محمد أحمد" } });
    fireEvent.click(within(chat).getByRole("checkbox", { name: /أوافق على استخدام رقم واتساب/ }));
    fireEvent.click(within(chat).getByRole("button", { name: "التالي: اختيار اليوم" }));

    expect(await within(chat).findByText("اختر يوم تنفيذ العمرة")).toBeInTheDocument();
    expect(within(chat).getByRole("button", { name: "الشهر السابق" })).toBeInTheDocument();
    expect(within(chat).getByRole("button", { name: "الشهر التالي" })).toBeInTheDocument();
  });
});
