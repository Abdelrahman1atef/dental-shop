import { expect, test } from "@playwright/test";
import { signIn } from "./adminSignIn";
import { capture } from "./capture";

/**
 * Evidence for #286, and for the contract sentence.
 *
 * These frames are not a change: the branch they live on never merges, and each commit on it renders one of the two
 * shell candidates so the picture is of the app rendering it rather than of a mock-up. What the frame is a picture of
 * is stated in its name, because a frame that does not say which variant it shows is the ambiguity #278 is about.
 *
 * The receiving screen is the subject for the same reason #279 used it: it is the screen whose empty state the
 * existing pair photographs, so a new pair beside it is a comparison rather than a fresh start.
 */
test("the shell renders one of the two candidates", async ({ page }) => {
  await signIn(page);
  await page.goto("/receiving");

  await expect(
    page.getByRole("heading", {
      name: /^Receiving, QC & lots$|^الاستلام وفحص الجودة والدفعات$/,
    }),
  ).toBeVisible();
  // The same wait as the committed capture: the shutter fires after the sentences, not while the page is loading.
  await expect(
    page.getByText(/Nothing has been received yet|لم يُستلم شيء بعد/),
  ).toBeVisible();
  await expect(
    page.getByText(/No receipt has been recorded yet|لم يُسجّل أي إيصال بعد/),
  ).toBeVisible();

  await capture(page, process.env.SHELL_FRAME ?? "admin-receiving-shell");
});

/**
 * The contract sentence, rendered.
 *
 * The API is real and the session is real; one response is answered by this spec instead of the server, because a
 * contract rejection is what happens when a 200 carries a body the screen cannot read and no seeded read produces
 * one. The frame is therefore evidence of how the sentence renders, and it is not evidence of the server's behaviour:
 * the route below is where that line is drawn.
 */
test("the contract sentence renders when a read answers a body the screen cannot decode", async ({
  page,
}) => {
  await signIn(page);
  await page.route("**/admin/orders?*", async (route) => {
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        status: "success",
        message: "",
        data: [{ unknown_field: true }],
        pagination: { page: 1, per_page: 30, total: 1, has_more: false },
      }),
    });
  });
  await page.goto("/orders");

  await expect(
    page.getByText(
      /could not read what the server sent|تعذر على هذه الشاشة قراءة ما أرسله الخادم/,
    ),
  ).toBeVisible();

  await capture(page, "admin-orders-contract-sentence");
});
