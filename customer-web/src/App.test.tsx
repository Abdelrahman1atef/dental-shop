import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import { http, HttpResponse } from "msw";
import { server } from "@/test/setup";
import App from "./App";
import { AppProviders } from "@/app/providers/AppProviders";

afterEach(cleanup);

it("starts in Arabic and switches to English with LTR layout", async () => {
  server.use(http.get("*/api/v1/me", () => HttpResponse.json({ status: false, message: "Unauthorized", code: "UNAUTHENTICATED", data: null }, { status: 401 })));
  render(
    <AppProviders>
      <App />
    </AppProviders>,
  );
  expect(screen.getByRole("heading").textContent).toBe("متجر مستلزمات الأسنان");
  expect(document.documentElement.dir).toBe("rtl");
  fireEvent.change(screen.getByRole("combobox"), { target: { value: "en" } });
  await waitFor(() => expect(document.documentElement.dir).toBe("ltr"));
  expect(screen.getByRole("heading").textContent).toBe("Dental Shop Egypt");
});
