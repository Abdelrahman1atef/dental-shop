import { expect, it } from "vitest";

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
