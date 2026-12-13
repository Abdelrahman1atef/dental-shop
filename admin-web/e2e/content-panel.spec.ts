import { expect, test } from "@playwright/test";
import { capture } from "./capture";

/**
 * The owner's content screen, photographed.
 *
 * It is the screen he writes the shop's words in, and it had no picture at all: every
 * other surface had one, and the storefront's own captures immediately caught two
 * things nothing else could. This signs in the way the launcher's one-click page does
 * and captures the panel at both widths.
 *
 * The sign-in posts from the app's own origin because the dev endpoint refuses an
 * origin it does not recognise, and it signs in the seeded owner, so the run needs
 * `identity:reset-owner --unattended` before it.
 */
test("the owner's content panel renders, at both widths", async ({
  page,
  baseURL,
}) => {
  const origin = new URL(baseURL ?? "http://127.0.0.1:5174").origin;
  const response = await page.request.post("/api/v1/admin/auth/dev-login", {
    headers: { Origin: origin, Accept: "application/json" },
  });
  expect(
    response.status(),
    "the admin dev sign-in must be available in this environment",
  ).toBe(200);

  await page.goto("/");
  // The panel is the proof: it only renders once the session is active and the
  // document has loaded, so waiting for its own heading waits for the real screen.
  const panel = page.getByRole("region", {
    name: /Storefront content|محتوى المتجر/,
  });
  await expect(panel).toBeVisible();
  await expect(
    panel.getByRole("button", { name: /Save the content|احفظ المحتوى/ }),
  ).toBeVisible();

  await panel.scrollIntoViewIfNeeded();
  await capture(page, "admin-content");
});
