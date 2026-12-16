import { expect, it } from "vitest";
import { server } from "@/test/setup";

/**
 * The default preview handler is registered, not merely written.
 *
 * Without it, a case whose fixture carries an image leaves that preview unhandled, and MSW prints an error on every
 * run of the file - the noise #296 is about. This asks for a preview the way the panel does and fails if the handler
 * stops being part of the server's initial set, which is the one thing that would bring the noise back.
 */
it("answers a preview no case asked about with one pixel of PNG", async () => {
  const response = await fetch(
    "http://localhost/api/v1/admin/skus/01JQZ8N4R2AAAA0000000000AA/media/1/preview",
  );

  expect(response.status).toBe(200);
  expect(response.headers.get("content-type")).toBe("image/png");
  expect((await response.arrayBuffer()).byteLength).toBeGreaterThan(0);
});

/** A case that is about the picture overrides the default, and the default comes back after it. */
it("lets a case override the default and restores it afterwards", async () => {
  const { http, HttpResponse } = await import("msw");
  server.use(
    http.get("*/api/v1/admin/skus/:sku/media/:position/preview", () =>
      HttpResponse.text("not the default", { status: 415 }),
    ),
  );

  const overridden = await fetch(
    "http://localhost/api/v1/admin/skus/01JQZ8N4R2AAAA0000000000AA/media/1/preview",
  );
  expect(overridden.status).toBe(415);

  // `resetHandlers()` runs in the afterEach this file inherits, so the next case sees the default again - which is
  // what makes the override safe rather than sticky.
  server.resetHandlers();
  const restored = await fetch(
    "http://localhost/api/v1/admin/skus/01JQZ8N4R2AAAA0000000000AA/media/1/preview",
  );
  expect(restored.status).toBe(200);
});
