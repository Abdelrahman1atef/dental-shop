import { readFileSync } from "node:fs";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { ThemeSwitch } from "./ThemeSwitch";

const key = "kelancare.customer.theme";
const html = readFileSync("index.html", "utf8");
const script = html
  .split("<script>")
  .map((part) => part.split("</script>")[0])
  .find((part) => part.includes(key));

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  localStorage.removeItem(key);
  delete document.documentElement.dataset.theme;
});

it.each(["dark", "light", "invalid"])(
  "applies %s before React and stores only the app preference",
  (choice) => {
    expect(script).toBeDefined();
    expect(html.indexOf(key)).toBeLessThan(html.indexOf('id="root"'));
    localStorage.setItem(key, choice);
    const run = new Function("window", "document", script!);
    run({ localStorage, matchMedia: () => ({ matches: true }) }, document);
    expect(document.documentElement.dataset.theme).toBe(
      choice === "light" ? "light" : "dark",
    );
    render(<ThemeSwitch arabic={false} />);
    fireEvent.click(screen.getByRole("button", { name: "Dark mode" }));
    expect(localStorage.getItem(key)).toBe(
      choice === "light" ? "dark" : "light",
    );
  },
);

it("keeps Arabic controls usable with blocked storage", () => {
  const run = new Function("window", "document", script!);
  run(
    {
      get localStorage() {
        throw new Error("blocked");
      },
    },
    document,
  );
  vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
    throw new Error("blocked");
  });
  render(<ThemeSwitch arabic />);
  const button = screen.getByRole("button", { name: "الوضع الداكن" });
  fireEvent.click(button);
  expect(button.getAttribute("aria-pressed")).toBe("true");
  expect(document.documentElement.dataset.theme).toBe("dark");
});
