import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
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

it("fences an old pending catalog create across IdentityPanel logout and different-principal login", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const session = (context: string, principal = "8801") => ({
    stage: "active",
    mfa_required: true,
    mfa_verified: true,
    session_context: context.repeat(64),
    expires_at: "2099-01-01T00:00:00Z",
    mfa_expires_at: "2098-12-31T00:00:00Z",
    fresh_mfa_expires_at: "2098-12-31T00:00:00Z",
    owner_security_access: {
      staff_onboarding: false,
      staff_recovery: false,
      staff_security_management: false,
    },
    catalog_draft_access: {
      read_operations: ["F02-API-007"],
      write_operations: ["F02-API-009"],
    },
    user: {
      id: principal,
      username: principal === "8801" ? "owner" : "other-owner",
      display_name: "Synthetic owner",
      status: "active",
      version: 1,
      role_codes: ["owner"],
    },
  });
  let meCount = 0;
  let postCount = 0;
  let releaseOld!: () => void;
  let oldStarted!: () => void;
  const oldGate = new Promise<void>((resolve) => (releaseOld = resolve));
  const started = new Promise<void>((resolve) => (oldStarted = resolve));
  const keys: string[] = [];
  const bodies: unknown[] = [];
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: session(meCount++ === 0 ? "a" : "b"),
      }),
    ),
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 0,
          has_more: false,
        },
      }),
    ),
    http.get(
      "*/sanctum/admin/csrf-cookie",
      () => new HttpResponse(null, { status: 204 }),
    ),
    http.post("*/api/v1/admin/auth/logout", () =>
      HttpResponse.json({ status: true, message: "", data: { revoked: true } }),
    ),
    http.post("*/api/v1/admin/auth/login", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: session("b", "8802"),
      }),
    ),
    http.post("*/api/v1/admin/categories", async ({ request }) => {
      postCount++;
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      bodies.push(await request.json());
      if (postCount === 1) {
        oldStarted();
        await oldGate;
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              id: "8801",
              parent_id: null,
              name_ar: "فئة",
              name_en: "Old pending",
              regulatory_class: null,
              active: false,
              version: 1,
            },
          },
          {
            status: 201,
            headers: {
              ETag: '"category-8801-v1"',
              Location: "/api/v1/admin/categories/8801",
            },
          },
        );
      }
      if (postCount === 2) return HttpResponse.error();
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "8802",
            parent_id: null,
            name_ar: "فئة",
            name_en: "New pending",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        {
          status: 201,
          headers: {
            ETag: '"category-8802-v1"',
            Location: "/api/v1/admin/categories/8802",
          },
        },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <IdentityPanel />
    </QueryClientProvider>,
  );
  fireEvent.change(await screen.findByLabelText("English name"), {
    target: { value: "Old pending" },
  });
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await started;
  fireEvent.click(screen.getByRole("button", { name: "Sign out" }));
  await screen.findByLabelText("Username");
  fireEvent.change(screen.getByLabelText("Username"), {
    target: { value: "owner" },
  });
  fireEvent.change(screen.getByLabelText("Password"), {
    target: { value: "synthetic-password" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Continue" }));
  await screen.findByLabelText("English name");
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "New pending" },
  });
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  expect(
    await screen.findByRole("button", { name: "Retry exact create" }),
  ).toBeTruthy();
  const currentKey = keys[1];
  releaseOld();
  await waitFor(() =>
    expect(
      screen.getByRole("button", { name: "Retry exact create" }),
    ).toBeTruthy(),
  );
  fireEvent.click(screen.getByRole("button", { name: "Retry exact create" }));
  await screen.findByText("Created.");
  expect(postCount).toBe(3);
  expect(keys[2]).toBe(currentKey);
  expect(keys[2]).not.toBe(keys[0]);
  expect(bodies[2]).toEqual(bodies[1]);
});
