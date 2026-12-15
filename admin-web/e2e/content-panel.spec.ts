import { expect, test } from "@playwright/test";
import { signIn } from "./adminSignIn";
import { capture } from "./capture";

/**
 * The owner's content screen, photographed.
 *
 * It is the screen he writes the shop's words in, and it had no picture at all: every
 * other surface had one, and the storefront's own captures immediately caught two
 * things nothing else could. This signs in the way the launcher's one-click page does
 * and captures the panel at both widths.
 *
 * The sign-in goes through the launcher's own one-click page, which signs in the seeded
 * owner, so the run needs `identity:bootstrap-owner --unattended` before it.
 */
test("the owner's content panel renders, at both widths", async ({ page }) => {
  await signIn(page);

  // Parked diagnostics, kept because they are the next thing anyone picking this up
  // needs: what the sign-in answered, which cookies the context holds afterwards, and
  // what the app's own session read returns. Without these the failure reads as "no
  // panel", which blames the screen instead of the session.
  const cookies = await page.context().cookies();
  console.log(
    `admin sign-in cookies: ${cookies.map((cookie) => `${cookie.name} secure=${cookie.secure} sameSite=${cookie.sameSite} path=${cookie.path}`).join(", ") || "none"}`,
  );
  // The admin app's session read is /api/v1/admin/me, which the first version of this listener did not match,
  // so the log showed cookies and no session line and could not say whether the session or the read was at fault.
  // The content read is logged with its status for the same reason: the panel renders nothing until it has a
  // draft, so "element not found" is the symptom and this line is the cause.
  page.on("response", (response) => {
    const url = response.url();
    if (/\/api\/v1\/(admin\/me|me|admin\/auth)/.test(url)) {
      console.log(`admin session read: ${response.status()} ${url}`);
    }
    if (url.includes("/api/v1/admin/settings/storefront-text")) {
      console.log(
        `storefront content read: ${response.status()} ${response.request().method()} ${url}`,
      );
    }
  });

  // The panel has its own address: the router builds one route per section, and the storefront content
  // screen is "storefront-text". "/" is the identity workspace, where this region does not exist - the
  // sign-in above lands on "/", which is why the wait for it stays there and the navigation comes after.
  await page.goto("/storefront-text");
  // The panel is the proof: it only renders once the session is active and the document has loaded, so
  // waiting for its own heading waits for the real screen. `StorefrontContentPanel` returns null while
  // `draft` is null, so a refused session or an empty shell leaves no region at all.
  const panel = page.getByRole("region", {
    name: /Storefront content|محتوى المتجر/,
  });
  await expect(panel).toBeVisible();
  // Enabled, not merely visible: the save button renders either way and is `disabled` until the read
  // returned an ETag, so a visible button is not proof the document loaded.
  await expect(
    panel.getByRole("button", { name: /Save the content|احفظ المحتوى/ }),
  ).toBeEnabled();

  await panel.scrollIntoViewIfNeeded();
  await capture(page, "admin-content");
});
