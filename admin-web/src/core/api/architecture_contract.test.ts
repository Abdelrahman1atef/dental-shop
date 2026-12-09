import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { describe, expect, it } from "vitest";
import { apiFailureSchema } from "./client";

describe("ARCH-CONTRACT API failure golden", () => {
  const golden = JSON.parse(
    readFileSync(
      resolve(
        process.cwd(),
        "../docs/architecture/golden/api-error-envelope-v1.json",
      ),
      "utf8",
    ),
  ) as unknown;
  it("accepts the shared server envelope and rejects shape/type drift", () => {
    expect(apiFailureSchema.safeParse(golden).success).toBe(true);
    expect(
      apiFailureSchema.safeParse({ ...(golden as object), status: true })
        .success,
    ).toBe(false);
    expect(
      apiFailureSchema.safeParse({ ...(golden as object), data: {} }).success,
    ).toBe(false);
  });
});
