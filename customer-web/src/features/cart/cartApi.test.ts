import { afterEach, expect, it, vi } from "vitest";
import { api } from "@/core/api/client";
import { cartApi } from "./cartApi";

afterEach(() => {
  vi.restoreAllMocks();
});

const V4 =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

it("opens a cart with an idempotency key, because the API refuses one without", async () => {
  // CartController::key() aborts 400 on a missing or malformed Idempotency-Key, so an
  // open that sends none is a cart no buyer can ever add to. The purchase e2e found
  // this on its third run; no unit test did, because every cart test spies on the
  // cart feature and never on the request it sends.
  const mutate = vi.spyOn(api, "mutate").mockResolvedValue({} as never);

  await cartApi.open();

  expect(mutate).toHaveBeenCalledTimes(1);
  const options = mutate.mock.calls[0]?.[3] as { idempotencyKey?: string };
  expect(options.idempotencyKey).toMatch(V4);
});
