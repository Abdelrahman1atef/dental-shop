import {
  render,
  screen,
  fireEvent,
  cleanup,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { catalog, product } from "./features/catalog/api";
import { SupplierError } from "./core/api/client";
import { App } from "./App";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});
const key = "a".repeat(64);
const item = {
  name_ar: "مرآة",
  name_en: "Mirror",
  brand: "Synthetic",
  sku_code: "DM-5",
  pack_variant: "Single",
};
const history = {
  status: true as const,
  message: "",
  data: [],
  pagination: {
    current_page: 1,
    per_page: 20,
    total: 0,
    last_page: 1,
    has_more: false,
  },
};
function login() {
  render(<App />);
  expect(screen.getByText("دخول المورد")).toBeTruthy();
  fireEvent.click(screen.getByText("English"));
  fireEvent.change(screen.getByLabelText("Access key"), {
    target: { value: key },
  });
  fireEvent.click(screen.getByText("Sign in"));
}
it("does not expose the editor with a revoked key", async () => {
  vi.spyOn(catalog, "history").mockRejectedValue(new SupplierError(401));
  login();
  expect(await screen.findByRole("alert")).toBeTruthy();
  expect(screen.queryByText("Add product")).toBeNull();
});
it("validates, retains one intent across a timeout and clears private data at logout", async () => {
  vi.spyOn(catalog, "history").mockResolvedValue(history);
  const send = vi
    .spyOn(catalog, "submit")
    .mockRejectedValueOnce(new SupplierError(0))
    .mockResolvedValue({
      status: true,
      message: "",
      data: { ...item, status: "pending", id: "1" },
    });
  login();
  fireEvent.click(await screen.findByText("Add product"));
  fireEvent.click(screen.getByText("Send for review"));
  expect((await screen.findAllByRole("alert")).length).toBe(5);
  expect(send).not.toHaveBeenCalled();
  for (const [name, value] of Object.entries(item))
    fireEvent.change(document.querySelector('input[name="' + name + '"]')!, {
      target: { value },
    });
  fireEvent.click(screen.getByText("Send for review"));
  fireEvent.click(await screen.findByText("Retry submission"));
  await screen.findByText("Sent for review.");
  expect(send.mock.calls[0]).toEqual(send.mock.calls[1]);
  expect(send.mock.calls[0][1]).toEqual(item);
  fireEvent.click(screen.getByText("Sign out"));
  expect((screen.getByLabelText("Access key") as HTMLInputElement).value).toBe(
    "",
  );
  expect(localStorage.length).toBe(0);
});
it("shows the supplier decision in both directions", async () => {
  vi.spyOn(catalog, "history").mockResolvedValue({
    ...history,
    data: [{ ...item, status: "accepted", id: "1" }],
  });
  login();
  await screen.findByText("Accepted as draft");
  fireEvent.click(screen.getByText("العربية"));
  await waitFor(() => expect(document.documentElement.dir).toBe("rtl"));
  expect(screen.getByText("تم القبول كمسودة")).toBeTruthy();
});
it("rejects attempts to set stock or publication", () => {
  expect(
    product.safeParse({ ...item, publication_status: "published", stock: 1 })
      .success,
  ).toBe(false);
});

it("keeps the same KelanCare tokens and components across independent builds", async () => {
  const { readFileSync } = await import("node:fs");
  for (const name of ["base", "tokens", "components"]) {
    const local = readFileSync("src/core/theme/" + name + ".css", "utf8");
    expect(local.replaceAll("\r\n", "\n")).toBe(
      readFileSync("../shared/design/" + name + ".css", "utf8").replaceAll(
        "\r\n",
        "\n",
      ),
    );
  }
});
