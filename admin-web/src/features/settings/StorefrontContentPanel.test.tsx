import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import {
  StorefrontContentPanel,
  type ContentWrite,
  contentProblems,
  emptyContent,
  type ContentTransport,
  type StorefrontContent,
} from "./StorefrontContentPanel";
import type { PaymentOption } from "./settingsApi";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const content: StorefrontContent = {
  hero: {
    title: "Everything the clinic uses",
    subtitle: "Order by the code off the box",
    cta_label: "Browse",
  },
  trust: [
    { id: "a", title: "No minimum order", subtitle: "One box is enough" },
    { id: "b", title: "Delivery", subtitle: "2–4 working days" },
    { id: "c", title: "Exchange", subtitle: "14 days, sealed packs" },
  ],
  topbar: { phone: "01070834448", hours: "10:00–19:00", notice: "" },
  footer: { note: "Prices in Egyptian pounds", address: "" },
  refundPolicy: "Sealed packs within 14 days.",
  paymentOptions: [
    {
      code: "cash_on_delivery",
      name_ar: "الدفع عند الاستلام",
      name_en: "Cash on delivery",
      destination: null,
      instructions: null,
      is_enabled: true,
      sort_order: 1,
      requires_destination: false,
      version: 1,
      link: null,
      qr_evidence_id: null,
    },
  ],
  popular: { mode: "auto", skus: [] },
};

function transport(over: Partial<ContentTransport> = {}): ContentTransport {
  return {
    load: vi.fn(async () => ({ data: content, etag: '"content-1"' })),
    save: vi.fn(async () => ({ data: content, etag: '"content-2"' })),
    saveRefundPolicy: vi.fn(async () => ({
      data: content,
      etag: '"content-3"',
    })),
    savePaymentOption: vi.fn(async () => ({
      data: content,
      etag: '"content-4"',
    })),
    savePopular: vi.fn(async () => ({ data: content, etag: '"content-5"' })),
    findSku: vi.fn(async () => null),
    ...over,
  };
}

function renderPanel(over: Partial<ContentTransport> = {}) {
  const port = transport(over);
  render(<StorefrontContentPanel transport={port} />);
  return port;
}

it("carries the id the sidebar links to", async () => {
  await english();
  renderPanel();

  // The sidebar's "Storefront text" item is an anchor into this section. It had no id, so that click did nothing for
  // everyone, signed in or not.
  const section = await screen.findByRole("region", {
    name: "Storefront content",
  });
  expect(section.id).toBe("storefront-text");
});

it("shows the QR the read returned as the picture, and clears it through the save", async () => {
  await english();
  const withQr = {
    ...content,
    paymentOptions: [
      {
        ...content.paymentOptions[0],
        qr_evidence_id: "41",
        qr: { mime_type: "image/png", base64: "iVBORw0KGgo=" },
      },
    ],
  };
  const port = renderPanel({
    load: vi.fn(async () => ({ data: withQr, etag: '"content-1"' })),
  });

  // The image, not a filename: what he checks before saving is what the buyer will scan.
  const picture = await screen.findByRole("img", { name: /current QR/i });
  expect(picture.getAttribute("src")).toBe(
    "data:image/png;base64,iVBORw0KGgo=",
  );

  fireEvent.click(screen.getByRole("button", { name: /remove the QR/i }));
  fireEvent.click(screen.getByRole("button", { name: /save option/i }));

  // An explicit null is what clears it: an absent key would keep the stored picture.
  await waitFor(() =>
    expect(port.savePaymentOption).toHaveBeenCalledWith(
      expect.objectContaining({ qr_evidence_id: null }),
      expect.anything(),
    ),
  );
});

it("shows the trust strip in the order the read returned", async () => {
  await english();
  renderPanel();

  const titles = (await screen.findAllByLabelText("Title")).map(
    (input) => (input as HTMLInputElement).value,
  );
  // The hero title comes first, then the three strip items.
  expect(titles.slice(1)).toEqual(["No minimum order", "Delivery", "Exchange"]);
});

it("moves an item and saves the new order", async () => {
  await english();
  const port = renderPanel();

  await screen.findAllByLabelText("Title");
  fireEvent.click(screen.getByLabelText("Move item 1 down"));
  fireEvent.click(screen.getByRole("button", { name: "Save the content" }));

  await waitFor(() => expect(port.save).toHaveBeenCalled());
  const [body] = (
    port.save as unknown as { mock: { calls: [ContentWrite, string][] } }
  ).mock.calls[0];
  expect(body.content.trust?.map((item) => item.title)).toEqual([
    "Delivery",
    "No minimum order",
    "Exchange",
  ]);
});

it("removes an item and will not add a seventh", async () => {
  await english();
  const port = renderPanel({
    load: vi.fn(async () => ({
      data: {
        ...content,
        trust: [
          ...content.trust,
          { id: "d", title: "Fourth", subtitle: "Four" },
          { id: "e", title: "Fifth", subtitle: "Five" },
          { id: "f", title: "Sixth", subtitle: "Six" },
        ],
      },
      etag: '"content-1"',
    })),
  });

  await screen.findAllByLabelText("Title");
  // Six is the ceiling the strip is designed for, so the button is shut rather
  // than letting the owner write a seventh item the shop cannot lay out.
  const add = screen.getByRole("button", {
    name: "Add an item",
  }) as HTMLButtonElement;
  expect(add.disabled).toBe(true);

  fireEvent.click(screen.getByLabelText("Remove item 2"));
  expect(
    (screen.getByRole("button", { name: "Add an item" }) as HTMLButtonElement)
      .disabled,
  ).toBe(false);

  fireEvent.click(screen.getByRole("button", { name: "Save the content" }));
  await waitFor(() => expect(port.save).toHaveBeenCalled());
});

it("refuses to save without the tag the read returned", async () => {
  await english();
  const port = renderPanel({
    load: vi.fn(async () => ({ data: content, etag: "" })),
  });

  const save = await screen.findByRole("button", { name: "Save the content" });
  expect((save as HTMLButtonElement).disabled).toBe(true);
  expect(port.save).not.toHaveBeenCalled();
});

it("says the content changed elsewhere when the write comes back 412", async () => {
  await english();
  renderPanel({
    save: vi.fn(async () => {
      throw new ApiError(
        "http",
        "PUT",
        412,
        undefined,
        undefined,
        "PRECONDITION_FAILED",
      );
    }),
  });

  await screen.findAllByLabelText("Title");
  fireEvent.click(screen.getByRole("button", { name: "Save the content" }));

  expect((await screen.findByRole("alert")).textContent).toMatch(
    /Someone else changed the storefront content/,
  );
});

it("names the field it refuses instead of saying invalid", () => {
  const problems = contentProblems(
    { ...emptyContent, hero: { title: "", subtitle: "", cta_label: "" } },
    false,
  );

  // A blank hero is not refused: it clears back to the shop's default. Markup is,
  // and the message names the characters rather than saying "invalid".
  expect(problems).toEqual([]);
  const markup = contentProblems(
    { ...content, hero: { ...content.hero, title: "Our <b>shop</b>" } },
    false,
  );
  expect(markup).toEqual([
    "The hero title contains < or >, which the shop refuses.",
  ]);
});

it("refuses a trust row the server would refuse before it writes anything", async () => {
  await english();
  const port = renderPanel({
    load: vi.fn(async () => ({
      data: {
        ...content,
        trust: [
          { id: "a", title: "No minimum order", subtitle: "" },
          ...content.trust.slice(1),
        ],
      },
      etag: '"content-1"',
    })),
  });

  await screen.findAllByLabelText("Title");
  const save = screen.getByRole("button", {
    name: "Save the content",
  }) as HTMLButtonElement;
  // A row missing its subtitle is a 422 at the server, so the panel stops it here
  // and names the row rather than sending a write that can only be refused.
  expect(save.disabled).toBe(true);
  expect(screen.getByRole("alert").textContent).toContain(
    "Trust item 1 needs a subtitle.",
  );
  expect(port.save).not.toHaveBeenCalled();
});

it("saves the hero without writing our trust strip as his", async () => {
  await english();
  const port = renderPanel();

  await screen.findAllByLabelText("Title");
  const heroTitle = screen.getAllByLabelText("Title")[0];
  fireEvent.change(heroTitle, { target: { value: "His own hero" } });
  fireEvent.click(screen.getByRole("button", { name: "Save the content" }));

  await waitFor(() => expect(port.save).toHaveBeenCalled());
  const [body] = (
    port.save as unknown as { mock: { calls: [ContentWrite, string][] } }
  ).mock.calls[0];
  // Absent, not the three rows we showed him: sending them would turn the shop's
  // built-in strip into stored content the first time he saves anything else.
  expect("trust" in body.content).toBe(false);
  expect(body.content.hero.title).toBe("His own hero");
});

it("sends the trust list once he edits it", async () => {
  await english();
  const port = renderPanel();

  await screen.findAllByLabelText("Title");
  fireEvent.change(screen.getAllByLabelText("Subtitle")[1], {
    target: { value: "Next working day" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save the content" }));

  await waitFor(() => expect(port.save).toHaveBeenCalled());
  const [body] = (
    port.save as unknown as { mock: { calls: [ContentWrite, string][] } }
  ).mock.calls[0];
  // The first Subtitle input is the hero's; the strip starts at the second.
  expect(body.content.trust?.map((row) => row.subtitle)).toEqual([
    "Next working day",
    "2–4 working days",
    "14 days, sealed packs",
  ]);
});

it("saves the refund policy under the ETag the read returned", async () => {
  await english();
  const port = renderPanel();

  const field = await screen.findByLabelText(/refund policy/i);
  fireEvent.change(field, {
    target: { value: "الاسترداد خلال 14 يومًا" },
  });
  fireEvent.click(screen.getByRole("button", { name: /save refund policy/i }));

  await waitFor(() =>
    expect(port.saveRefundPolicy).toHaveBeenCalledWith(
      "الاسترداد خلال 14 يومًا",
      '"content-1"',
    ),
  );
});

it("saves one payment option at a time under the same ETag", async () => {
  await english();
  const port = renderPanel();

  const destination = await screen.findByLabelText(/destination/i);
  fireEvent.change(destination, { target: { value: "01000000000" } });
  fireEvent.click(screen.getByRole("button", { name: /save option/i }));

  await waitFor(() => expect(port.savePaymentOption).toHaveBeenCalled());
  const [option, etag] = (port.savePaymentOption as ReturnType<typeof vi.fn>)
    .mock.calls[0] as [PaymentOption, string];
  expect(option.code).toBe("cash_on_delivery");
  expect(option.destination).toBe("01000000000");
  expect(etag).toBe('"content-1"');
});

it("cannot enable an option that needs a destination it does not have", async () => {
  await english();
  const option = (
    code: string,
    requires: boolean,
    enabled: boolean,
  ): PaymentOption => ({
    code,
    name_ar: code,
    name_en: code,
    destination: null,
    instructions: null,
    requires_destination: requires,
    is_enabled: enabled,
    sort_order: 1,
    version: 1,
    link: null,
    qr_evidence_id: null,
  });
  const port = renderPanel({
    load: vi.fn(async () => ({
      data: {
        ...content,
        paymentOptions: [
          option("instapay", true, false),
          option("cash_on_delivery", false, true),
        ],
      },
      etag: '"content-1"',
    })),
  });
  void port;

  const boxes = await screen.findAllByRole("checkbox", {
    name: /shown to the customer/i,
  });
  // InstaPay requires a destination and has none: the server refuses the write, so
  // the switch is off-limits rather than merely unwise.
  expect((boxes[0] as HTMLInputElement).disabled).toBe(true);
  expect((boxes[1] as HTMLInputElement).disabled).toBe(false);
  expect(
    screen.getByText(/cannot be shown until it has a destination/i),
  ).toBeTruthy();
});

it("tells him a stale version needs a reload rather than a retry", async () => {
  await english();
  renderPanel({
    saveRefundPolicy: vi.fn(async () => {
      throw new ApiError(
        "http",
        "PATCH",
        412,
        undefined,
        undefined,
        "VERSION_CONFLICT",
      );
    }),
  });

  const field = await screen.findByLabelText(/refund policy/i, {
    selector: "textarea",
  });
  fireEvent.change(field, { target: { value: "نص" } });
  fireEvent.click(screen.getByRole("button", { name: /save refund policy/i }));

  expect(
    await screen.findByText(/reload the page before saving again/i),
  ).toBeTruthy();
});

it("carries the ETag forward, so a second save needs no re-read", async () => {
  await english();
  const port = renderPanel();

  const field = await screen.findByLabelText(/refund policy/i, {
    selector: "textarea",
  });
  fireEvent.change(field, { target: { value: "نص" } });
  fireEvent.click(screen.getByRole("button", { name: /save refund policy/i }));

  // The refund save answers the whole document with a new tag; the option save that
  // follows has to use that tag, not the one from the original read, or the server
  // refuses it as stale even though nothing else changed.
  await waitFor(() => expect(port.saveRefundPolicy).toHaveBeenCalled());
  fireEvent.click(screen.getByRole("button", { name: /save option/i }));

  await waitFor(() =>
    expect(port.savePaymentOption).toHaveBeenCalledWith(
      expect.objectContaining({ code: "cash_on_delivery" }),
      '"content-3"',
    ),
  );
});

it("saves the picked mode and order under the tag it read, then under the tag it got back", async () => {
  await english();
  const picked = {
    mode: "manual" as const,
    skus: [
      {
        sku_public_id: "01JSKUA",
        sku_code: "GLV-100",
        name_ar: "جوانتي",
        name_en: "Gloves",
        state: "available" as const,
      },
    ],
  };
  const port = renderPanel({
    load: vi.fn(async () => ({
      data: { ...content, popular: picked },
      etag: '"content-1"',
    })),
  });

  await screen.findByText("GLV-100");
  fireEvent.click(screen.getByLabelText("Automatic"));

  await waitFor(() => expect(port.savePopular).toHaveBeenCalled());
  const calls = (
    port.savePopular as unknown as {
      mock: { calls: [{ mode: string; skus: unknown[] }, string][] };
    }
  ).mock.calls;
  // The write is the whole block, and it carries the tag the read answered.
  expect(calls[0][0].mode).toBe("auto");
  // The whole block goes, not only the mode: the list is the state he is saving.
  expect(
    calls[0][0].skus.map(
      (sku) => (sku as { sku_public_id: string }).sku_public_id,
    ),
  ).toEqual(["01JSKUA"]);
  expect(calls[0][1]).toBe('"content-1"');
});

it("shows a deleted SKU in the row it was picked for, and keeps it when the order changes", async () => {
  await english();
  const gone = {
    mode: "manual" as const,
    skus: [
      {
        sku_public_id: null,
        sku_code: "OLD-42",
        name_ar: "",
        name_en: "",
        state: "missing" as const,
      },
      {
        sku_public_id: "01JLIVE",
        sku_code: "GLV-100",
        name_ar: "جوانتي",
        name_en: "Gloves",
        state: "available" as const,
      },
    ],
  };
  const port = renderPanel({
    load: vi.fn(async () => ({
      data: { ...content, popular: gone },
      etag: '"content-1"',
    })),
  });

  // The entry he made is still on the screen, with its code and its state, rather
  // than vanishing because the SKU behind it was deleted.
  expect(await screen.findByText("OLD-42")).toBeTruthy();
  expect(screen.getByText("deleted")).toBeTruthy();

  fireEvent.click(screen.getByLabelText("Move picked item 2 up"));
  await waitFor(() => expect(port.savePopular).toHaveBeenCalled());
  const [body] = (
    port.savePopular as unknown as {
      mock: {
        calls: [{ mode: string; skus: { sku_code: string }[] }, string][];
      };
    }
  ).mock.calls[0];
  expect(body.skus.map((sku) => sku.sku_code)).toEqual(["GLV-100", "OLD-42"]);
});

it("adds an item by the code on the box, switching the row to the order he picks", async () => {
  await english();
  const port = renderPanel({
    findSku: vi.fn(async () => ({
      sku_public_id: "01JNEW",
      sku_code: "MSK-50",
      name_ar: "كمامة",
      name_en: "Masks",
      state: "available" as const,
    })),
  });

  await screen.findAllByLabelText("Title");
  fireEvent.change(screen.getByLabelText("Add by the code on the box"), {
    target: { value: "msk-50" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Add to the row" }));

  await waitFor(() => expect(port.savePopular).toHaveBeenCalled());
  const [body] = (
    port.savePopular as unknown as {
      mock: {
        calls: [{ mode: string; skus: { sku_code: string }[] }, string][];
      };
    }
  ).mock.calls[0];
  // Picking an item by hand is the manual mode; there is no other reading of it.
  expect(body.mode).toBe("manual");
  expect(body.skus.map((sku) => sku.sku_code)).toEqual(["MSK-50"]);
});
