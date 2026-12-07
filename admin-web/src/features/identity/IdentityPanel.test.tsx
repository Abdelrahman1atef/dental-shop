import { render, screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { IdentityPanel } from "./IdentityPanel";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";

it("limits a recovery session to enrollment", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          stage: "recovery_enrollment",
          mfa_required: true,
          mfa_verified: false,
          session_context: "a".repeat(64),
          expires_at: "2099-01-01T00:00:00Z",
          mfa_expires_at: null,
          fresh_mfa_expires_at: null,
          owner_security_access: {
            staff_onboarding: false,
            staff_recovery: false,
            staff_security_management: false,
          },
          catalog_draft_access: { read_operations: [], write_operations: [] },
          user: {
            id: "1",
            username: "fixture",
            display_name: "Fixture Owner",
            status: "active",
            version: 1,
            role_codes: ["owner"],
          },
        },
      }),
    ),
  );

  render(<IdentityPanel />);
  expect(
    await screen.findByRole("button", { name: "Set up authenticator" }),
  ).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: "Create staff account" }),
  ).toBeNull();
  expect(screen.queryByRole("button", { name: "Change password" })).toBeNull();
  expect(
    screen.queryByRole("button", { name: "View identity audit" }),
  ).toBeNull();
});
