import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import Login from "./Login";

describe("employee login", () => {
  it("renders secure employee fields and server errors", () => {
    render(<Login errors={{ email: ["بيانات الدخول غير صحيحة"] }} companyName="شركة سواعد" appVersion="1.4.6" />);
    expect(screen.getByLabelText("البريد الإلكتروني")).toHaveAttribute("type", "email");
    expect(screen.getByLabelText("كلمة المرور")).toHaveAttribute("type", "password");
    expect(screen.getByText("بيانات الدخول غير صحيحة")).toBeInTheDocument();
    expect(screen.getByText("WA2")).toBeInTheDocument();
    expect(screen.getByText(/مركز التواصل الذكي.*شركة سواعد.*v1\.4\.6/)).toBeInTheDocument();
  });
});
