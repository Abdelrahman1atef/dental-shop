import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import App from "./App";
import { AppProviders } from "@/app/providers/AppProviders";

afterEach(cleanup);

it("starts in Arabic and switches to English with LTR layout", async () => {
  render(
    <AppProviders>
      <App />
    </AppProviders>,
  );
  expect(screen.getByRole("heading").textContent).toBe(
    "إدارة متجر مستلزمات الأسنان",
  );
  expect(document.documentElement.dir).toBe("rtl");
  fireEvent.change(screen.getByRole("combobox"), { target: { value: "en" } });
  await waitFor(() => expect(document.documentElement.dir).toBe("ltr"));
  expect(screen.getByRole("heading").textContent).toBe(
    "Dental Shop Administration",
  );
});
