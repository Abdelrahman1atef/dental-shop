import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import { http, HttpResponse } from "msw";
import App from "./App";
import { AppProviders } from "@/app/providers/AppProviders";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";

afterEach(cleanup);

/** No session: the identity panel answers with its sign-in form. */
function signedOut() {
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Unauthenticated",
          code: "UNAUTHENTICATED",
          data: null,
        },
        { status: 401 },
      ),
    ),
  );
}

it("starts in Arabic and switches to English with LTR layout", async () => {
  // The app starts in Arabic, so the test asks for that state instead of inheriting whatever language the file before
  // this one left the singleton in.
  await localization.changeLanguage("ar");
  signedOut();
  render(
    <AppProviders>
      <App />
    </AppProviders>,
  );
  expect(screen.getByRole("heading", { level: 1 }).textContent).toBe(
    "كيلان كير",
  );
  expect(document.documentElement.dir).toBe("rtl");
  fireEvent.change(document.getElementById("admin-language") as Element, {
    target: { value: "en" },
  });
  await waitFor(() => expect(document.documentElement.dir).toBe("ltr"));
  expect(screen.getByRole("heading", { level: 1 }).textContent).toBe(
    "KelanCare",
  );
});

it("offers only sidebar destinations this session can actually reach", async () => {
  signedOut();
  render(
    <AppProviders>
      <App />
    </AppProviders>,
  );

  // Every item is an anchor into a section of the page. A signed-out session renders one of those sections, so the
  // sidebar must offer one item: five dead links read as a broken console, and clicking one did nothing at all.
  const links = screen.getAllByRole("link");
  expect(links.map((link) => link.getAttribute("href"))).toEqual([
    "#identity-workspace",
  ]);
  for (const link of links) {
    const target = link.getAttribute("href")?.slice(1) ?? "";
    expect(document.getElementById(target)).not.toBeNull();
  }
});

it("renders the workspace without the build-time flag, and only asks a visitor to sign in", async () => {
  signedOut();
  render(
    <AppProviders>
      <App />
    </AppProviders>,
  );

  fireEvent.change(document.getElementById("admin-language") as Element, {
    target: { value: "en" },
  });

  // The workspace is on screen: the old gate is gone, so no "not enabled" line.
  expect(
    await screen.findByRole("region", { name: /admin identity/i }),
  ).toBeTruthy();
  expect(screen.queryByText(/not enabled in this environment/i)).toBeNull();
  expect(screen.getByRole("region", { name: /admin identity/i })).toBeTruthy();
  expect(screen.getByRole("option", { name: /sign in/i })).toBeTruthy();

  // Nothing behind the session is shown to someone who has not signed in. The
  // draft catalog names its region, so that one is asked for by name; the orders
  // panel does not, so it is asked for by the heading it renders. Both can fail.
  expect(screen.queryByRole("region", { name: /draft catalog/i })).toBeNull();
  expect(screen.queryByRole("heading", { name: /^orders$/i })).toBeNull();
});
