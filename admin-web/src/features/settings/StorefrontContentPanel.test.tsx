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
  footer: { note: "Prices in Egyptian pounds" },
};

function transport(over: Partial<ContentTransport> = {}): ContentTransport {
  return {
    load: vi.fn(async () => ({ data: content, etag: '"content-1"' })),
    save: vi.fn(async () => ({ data: content, etag: '"content-2"' })),
    ...over,
  };
}

function renderPanel(over: Partial<ContentTransport> = {}) {
  const port = transport(over);
  render(<StorefrontContentPanel transport={port} />);
  return port;
}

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
