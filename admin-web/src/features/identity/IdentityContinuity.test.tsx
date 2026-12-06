import {
  act,
  cleanup,
  fireEvent,
  render,
  screen,
} from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { IdentityPanel } from "./IdentityPanel";
import { identityApi, type AdminSession } from "./identityApi";

vi.mock("./identityApi", () => ({
  identityApi: {
    me: vi.fn(),
    enrollment: vi.fn(),
    confirm: vi.fn(),
    challenge: vi.fn(),
    create: vi.fn(),
  },
}));

const start = new Date("2026-12-06T10:00:00Z");
const end = "2026-12-06T10:09:00Z";
const noAccess = {
  staff_onboarding: false,
  staff_recovery: false,
  staff_security_management: false,
};
const session: AdminSession = {
  user: {
    id: "1",
    username: "fixture",
    display_name: "Fixture",
    status: "active",
    version: 1,
    role_codes: ["owner"],
  },
  stage: "recovery_enrollment",
  mfa_required: true,
  mfa_verified: false,
  session_context: "1".repeat(64),
  expires_at: end,
  mfa_expires_at: null,
  fresh_mfa_expires_at: null,
  owner_security_access: noAccess,
};
const envelope = <T,>(data: T) => ({
  status: 200,
  body: { status: true as const, message: "", data },
});
const button = (name: string) =>
  screen.getByRole("button", { name }) as HTMLButtonElement;

async function click(name: string) {
  await act(async () => {
    fireEvent.click(button(name));
  });
}

beforeEach(async () => {
  await localization.changeLanguage("en");
  vi.resetAllMocks();
  vi.useFakeTimers();
  vi.setSystemTime(start);
});

afterEach(() => {
  cleanup();
  vi.useRealTimers();
});

it("preserves enrollment on same-session polling and detached codes until acknowledged", async () => {
  vi.mocked(identityApi.me).mockResolvedValue(envelope(session));
  vi.mocked(identityApi.enrollment).mockResolvedValue(
    envelope({
      provisioning_uri: "otpauth://totp/fixture?secret=ABCDEFGHIJKLMNOP",
      expires_at: end,
    }),
  );
  vi.mocked(identityApi.confirm).mockImplementation(async () => {
    vi.mocked(identityApi.me).mockRejectedValue(
      new ApiError("http", "GET", 401),
    );
    return envelope({
      mfa_verified: false,
      recovery_code: "r".repeat(43),
      emergency_code: "e".repeat(43),
    });
  });
  await act(async () => {
    render(<IdentityPanel />);
  });
  await click("Set up authenticator");
  await act(async () => {
    await vi.advanceTimersByTimeAsync(60_000);
  });
  expect(screen.getByText("ABCDEFGHIJKLMNOP")).toBeTruthy();
  fireEvent.change(screen.getByLabelText("Authenticator code"), {
    target: { value: "012345" },
  });
  await click("Confirm setup");
  await act(async () => {
    await vi.advanceTimersByTimeAsync(60_000);
  });
  expect(screen.getByText(/Ordinary recovery code/)).toBeTruthy();
  expect(screen.getByText(/Owner emergency code/)).toBeTruthy();
  expect(button("Dismiss codes").disabled).toBe(true);
  expect(button("Continue").closest("fieldset")?.disabled).toBe(true);
  fireEvent.click(
    screen.getByLabelText("I saved or handed off the codes securely."),
  );
  await click("Dismiss codes");
  expect(screen.queryByText("r".repeat(43))).toBeNull();
  expect(screen.queryByText("e".repeat(43))).toBeNull();
});

it("keeps a challenge across polling but clears it at expiry and discards a stale enrollment callback", async () => {
  vi.mocked(identityApi.me).mockResolvedValue(
    envelope({ ...session, stage: "mfa_required" }),
  );
  vi.mocked(identityApi.challenge).mockResolvedValue(
    envelope({
      challenge_id: "5",
      method: "totp",
      expires_at: "2026-12-06T10:02:00Z",
    }),
  );
  await act(async () => {
    render(<IdentityPanel />);
  });
  await click("Request MFA verification");
  await act(async () => {
    await vi.advanceTimersByTimeAsync(60_000);
  });
  expect(screen.getByLabelText("Authenticator code")).toBeTruthy();
  await act(async () => {
    await vi.advanceTimersByTimeAsync(60_000);
  });
  expect(screen.queryByLabelText("Authenticator code")).toBeNull();

  vi.mocked(identityApi.me).mockResolvedValue(
    envelope({ ...session, session_context: "2".repeat(64) }),
  );
  await click("Refresh access");
  let resolveEnrollment!: (
    value: Awaited<ReturnType<typeof identityApi.enrollment>>,
  ) => void;
  vi.mocked(identityApi.enrollment).mockImplementation(
    () =>
      new Promise((resolve) => {
        resolveEnrollment = resolve;
      }),
  );
  await click("Set up authenticator");
  const hidden = vi.spyOn(document, "hidden", "get").mockReturnValue(true);
  try {
    await act(async () => {
      document.dispatchEvent(new Event("visibilitychange"));
      resolveEnrollment(
        envelope({
          provisioning_uri: "otpauth://totp/fixture?secret=ABCDEFGHIJKLMNOP",
          expires_at: end,
        }),
      );
    });
    expect(screen.queryByText("ABCDEFGHIJKLMNOP")).toBeNull();
  } finally {
    hidden.mockRestore();
  }
});

it.each(["network", "contract"] as const)(
  "recovers a %s outcome using the original intent only on request",
  async (kind) => {
    vi.mocked(identityApi.me).mockResolvedValue(
      envelope({
        ...session,
        stage: "active",
        mfa_verified: true,
        owner_security_access: { ...noAccess, staff_onboarding: true },
      }),
    );
    vi.mocked(identityApi.create)
      .mockRejectedValueOnce(new ApiError(kind, "POST"))
      .mockResolvedValueOnce(
        envelope({
          user: session.user,
          activation_code: "a".repeat(43),
          expires_at: end,
        }),
      );
    await act(async () => {
      render(<IdentityPanel />);
    });
    fireEvent.change(screen.getByLabelText("Staff username"), {
      target: { value: "staff-fixture" },
    });
    fireEvent.change(screen.getByLabelText("Display name"), {
      target: { value: "Staff Fixture" },
    });
    await click("Create staff account");
    fireEvent.submit(button("Create staff account").closest("form")!);
    await act(async () => {
      await vi.advanceTimersByTimeAsync(60_000);
    });
    expect(identityApi.create).toHaveBeenCalledTimes(1);
    const original = vi.mocked(identityApi.create).mock.calls[0];
    await click("Resolve original request");
    expect(identityApi.create).toHaveBeenCalledTimes(2);
    expect(vi.mocked(identityApi.create).mock.calls[1]).toEqual([
      ...original,
      true,
    ]);
    expect(screen.queryByText("a".repeat(43))).toBeNull();
  },
);
