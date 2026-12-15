import type { Page } from "@playwright/test";

/**
 * Sign in the way the local stack allows.
 *
 * The launcher's one-click page is the only sign-in the local stack has, and it lands on "/" before any screen is
 * opened - so every capture signs in here first and then goes to the address it photographs. The failure message
 * carries the page's own sentence, because "the click did nothing" is not a report.
 */
export async function signIn(page: Page): Promise<void> {
  await page.goto("/api/v1/dev/login");
  await page
    .getByRole("button", {
      name: /Sign in to the admin|تسجيل الدخول إلى الإدارة/,
    })
    .click();
  await page
    .waitForURL((url) => url.pathname === "/", { timeout: 15_000 })
    .catch(async () => {
      const message = await page
        .locator("#message")
        .textContent()
        .catch(() => "");
      throw new Error(
        `the one-click page did not sign in: ${message ?? "no message"}`,
      );
    });
}
