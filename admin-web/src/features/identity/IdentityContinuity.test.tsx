import {
  act,
  cleanup,
  fireEvent,
  render as renderBase,
  screen,
} from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { ApiError, api } from "@/core/api/client";
import { localization } from "@/core/localization";
import { IdentityPanel } from "@/app/IdentityPanel";
import { AdminSessionProvider } from "@/app/providers/AdminSessionProvider";
import { SECTIONS } from "@/app/routes";
import {
  identityApi,
  type AdminSession,
} from "@/features/identity/identityApi";

const IDENTITY = SECTIONS[0];

vi.mock("@/features/identity/identityApi", () => ({
  identityApi: {
    me: vi.fn(),
    login: vi.fn(),
    enrollment: vi.fn(),
    confirm: vi.fn(),
    challenge: vi.fn(),
    verify: vi.fn(),
    create: vi.fn(),
    rotate: vi.fn(),
  },
}));

const start = new Date("2026-12-06T10:00:00Z");
const end = "2026-12-06T10:09:00Z";
const noAccess = {
  staff_onboarding: false,
  staff_recovery: false,
  staff_security_management: false,
};
const noCatalogAccess = {
  read_operations: [] as string[],
  write_operations: [] as string[],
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
  catalog_draft_access: noCatalogAccess,
  purchasing_access: { read_operations: [], write_operations: [] },
};
const envelope = <T,>(data: T) => ({
  status: 200,
  body: { status: true as const, message: "", data },
});
const button = (name: string) =>
  screen.getByRole("button", { name }) as HTMLButtonElement;

const render = (ui: ReactNode) =>
  renderBase(
    <QueryClientProvider client={new QueryClient()}>{ui}</QueryClientProvider>,
  );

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
  vi.restoreAllMocks();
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
    render(
      <AdminSessionProvider>
        <IdentityPanel section={IDENTITY} />
      </AdminSessionProvider>,
    );
  });
  expect(identityApi.me).toHaveBeenCalled();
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
    render(
      <AdminSessionProvider>
        <IdentityPanel section={IDENTITY} />
      </AdminSessionProvider>,
    );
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
      render(
        <AdminSessionProvider>
          <IdentityPanel section={IDENTITY} />
        </AdminSessionProvider>,
      );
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

it.each(["mfa_expires_at", "fresh_mfa_expires_at"] as const)(
  "discards a delayed protected response crossing %s",
  async (deadline) => {
    const active: AdminSession = {
      ...session,
      stage: "active",
      mfa_verified: true,
      mfa_expires_at: "2026-12-06T10:01:00Z",
      fresh_mfa_expires_at: "2026-12-06T10:00:30Z",
      owner_security_access: { ...noAccess, staff_onboarding: true },
    };
    vi.mocked(identityApi.me).mockResolvedValue(envelope(active));
    let resolveCreate!: (
      value: Awaited<ReturnType<typeof identityApi.create>>,
    ) => void;
    vi.mocked(identityApi.create).mockImplementation(
      () =>
        new Promise((resolve) => {
          resolveCreate = resolve;
        }),
    );
    await act(async () => {
      render(
        <AdminSessionProvider>
          <IdentityPanel section={IDENTITY} />
        </AdminSessionProvider>,
      );
    });
    fireEvent.change(screen.getByLabelText("Staff username"), {
      target: { value: "staff-fixture" },
    });
    fireEvent.change(screen.getByLabelText("Display name"), {
      target: { value: "Staff Fixture" },
    });
    fireEvent.submit(button("Create staff account").closest("form")!);
    await act(async () => {
      await Promise.resolve();
    });
    const expiresAt = deadline === "mfa_expires_at" ? 60_000 : 30_000;
    await act(async () => {
      await vi.advanceTimersByTimeAsync(expiresAt);
    });
    resolveCreate(
      envelope({
        user: active.user,
        activation_code: "a".repeat(43),
        expires_at: end,
      }),
    );
    await act(async () => {
      await Promise.resolve();
    });
    expect(screen.queryByText("a".repeat(43))).toBeNull();
  },
);

it.each(["mfa expiry", "fresh MFA expiry", "page hiding"] as const)(
  "releases invalidated busy state after %s without allowing an old response to clear a newer operation",
  async (reason) => {
    const active: AdminSession = {
      ...session,
      stage: "active",
      mfa_verified: true,
      mfa_expires_at: "2026-12-06T10:01:00Z",
      fresh_mfa_expires_at: "2026-12-06T10:01:00Z",
      owner_security_access: { ...noAccess, staff_onboarding: true },
    };
    const needsMfa: AdminSession = {
      ...active,
      stage: "mfa_required",
      mfa_verified: false,
      mfa_expires_at: "2026-12-06T10:05:00Z",
      fresh_mfa_expires_at: "2026-12-06T10:01:00Z",
      owner_security_access: noAccess,
    };
    vi.mocked(identityApi.me)
      .mockResolvedValueOnce(envelope(active))
      .mockResolvedValue(envelope(needsMfa));
    let resolveCreate!: (
      value: Awaited<ReturnType<typeof identityApi.create>>,
    ) => void;
    vi.mocked(identityApi.create).mockImplementation(
      () =>
        new Promise((resolve) => {
          resolveCreate = resolve;
        }),
    );
    let resolveChallenge!: (
      value: Awaited<ReturnType<typeof identityApi.challenge>>,
    ) => void;
    vi.mocked(identityApi.challenge).mockImplementation(
      () =>
        new Promise((resolve) => {
          resolveChallenge = resolve;
        }),
    );

    await act(async () => {
      render(
        <AdminSessionProvider>
          <IdentityPanel section={IDENTITY} />
        </AdminSessionProvider>,
      );
    });
    fireEvent.change(screen.getByLabelText("Staff username"), {
      target: { value: "staff-fixture" },
    });
    fireEvent.change(screen.getByLabelText("Display name"), {
      target: { value: "Staff Fixture" },
    });
    fireEvent.submit(button("Create staff account").closest("form")!);
    await act(async () => {
      await Promise.resolve();
    });
    expect(button("Create staff account").disabled).toBe(true);

    if (reason === "page hiding") {
      let isHidden = true;
      const hidden = vi
        .spyOn(document, "hidden", "get")
        .mockImplementation(() => isHidden);
      await act(async () => {
        document.dispatchEvent(new Event("visibilitychange"));
      });
      isHidden = false;
      await act(async () => {
        document.dispatchEvent(new Event("visibilitychange"));
        await Promise.resolve();
      });
      hidden.mockRestore();
      await act(async () => {
        await Promise.resolve();
      });
    } else {
      await act(async () => {
        await vi.advanceTimersByTimeAsync(60_000);
      });
    }
    expect(button("Request MFA verification").disabled).toBe(false);

    await click("Request MFA verification");
    expect(button("Request MFA verification").disabled).toBe(true);
    resolveCreate(
      envelope({
        user: active.user,
        activation_code: "stale-activation-code",
        expires_at: end,
      }),
    );
    await act(async () => {
      await Promise.resolve();
      await Promise.resolve();
    });
    expect(screen.queryByText("stale-activation-code")).toBeNull();
    expect(button("Request MFA verification").disabled).toBe(true);

    resolveChallenge(
      envelope({ challenge_id: "fixture", method: "totp", expires_at: end }),
    );
    await act(async () => {
      await Promise.resolve();
      await Promise.resolve();
    });
    expect(button("Request MFA verification").disabled).toBe(false);
    expect(screen.getByLabelText("Authenticator code")).toBeTruthy();
  },
);

it("keeps a newer operation busy when an invalidated older operation fails", async () => {
  const active: AdminSession = {
    ...session,
    stage: "active",
    mfa_verified: true,
    mfa_expires_at: "2026-12-06T10:01:00Z",
    fresh_mfa_expires_at: "2026-12-06T10:01:00Z",
    owner_security_access: { ...noAccess, staff_onboarding: true },
  };
  const needsMfa: AdminSession = {
    ...active,
    stage: "mfa_required",
    mfa_verified: false,
    owner_security_access: noAccess,
  };
  vi.mocked(identityApi.me)
    .mockResolvedValueOnce(envelope(active))
    .mockResolvedValue(envelope(needsMfa));
  let rejectCreate!: (error: Error) => void;
  vi.mocked(identityApi.create).mockImplementation(
    () =>
      new Promise((_, reject) => {
        rejectCreate = reject;
      }),
  );
  let resolveChallenge!: (
    value: Awaited<ReturnType<typeof identityApi.challenge>>,
  ) => void;
  vi.mocked(identityApi.challenge).mockImplementation(
    () =>
      new Promise((resolve) => {
        resolveChallenge = resolve;
      }),
  );
  await act(async () => {
    render(
      <AdminSessionProvider>
        <IdentityPanel section={IDENTITY} />
      </AdminSessionProvider>,
    );
  });
  fireEvent.change(screen.getByLabelText("Staff username"), {
    target: { value: "staff-fixture" },
  });
  fireEvent.change(screen.getByLabelText("Display name"), {
    target: { value: "Staff Fixture" },
  });
  fireEvent.submit(button("Create staff account").closest("form")!);
  await act(async () => {
    await Promise.resolve();
  });
  await act(async () => {
    await vi.advanceTimersByTimeAsync(60_000);
  });
  await click("Request MFA verification");
  rejectCreate(new ApiError("network", "POST"));
  await act(async () => {
    await Promise.resolve();
    await Promise.resolve();
  });
  expect(button("Request MFA verification").disabled).toBe(true);
  resolveChallenge(
    envelope({ challenge_id: "fixture", method: "totp", expires_at: end }),
  );
  await act(async () => {
    await Promise.resolve();
    await Promise.resolve();
  });
  expect(button("Request MFA verification").disabled).toBe(false);
});

it("recovers an unknown rotation using only its original key and a newly entered password", async () => {
  const active: AdminSession = {
    ...session,
    stage: "active",
    mfa_verified: true,
    fresh_mfa_expires_at: end,
  };
  vi.mocked(identityApi.me).mockResolvedValue(envelope(active));
  vi.mocked(identityApi.rotate)
    .mockRejectedValueOnce(new ApiError("network", "POST"))
    .mockResolvedValueOnce(
      envelope({ recovery_code: null, emergency_code: null }),
    );
  await act(async () => {
    render(
      <AdminSessionProvider>
        <IdentityPanel section={IDENTITY} />
      </AdminSessionProvider>,
    );
  });
  fireEvent.change(screen.getAllByLabelText("Current password")[1], {
    target: { value: "original-secret" },
  });
  fireEvent.submit(button("Replace recovery codes").closest("form")!);
  await act(async () => {
    await Promise.resolve();
  });
  expect(screen.getByRole("status")).toBeTruthy();
  expect(screen.queryByText("original-secret")).toBeNull();
  fireEvent.change(
    screen.getByLabelText("Current password for receipt check"),
    { target: { value: "reentered-secret" } },
  );
  fireEvent.submit(
    screen
      .getByLabelText("Current password for receipt check")
      .closest("form")!,
  );
  await act(async () => {
    await Promise.resolve();
    await Promise.resolve();
  });
  const calls = vi.mocked(identityApi.rotate).mock.calls;
  expect(calls).toHaveLength(2);
  expect(calls[1][0]).toBe("reentered-secret");
  expect(calls[1][1]).toBe(calls[0][1]);
  expect(calls[1][2]).toBe(true);
  expect(screen.queryByRole("status")).toBeNull();
});

it.each(["cancelled", "late-success"] as const)(
  "requires reauthentication after full expiry and retains only the rotation receipt intent after %s",
  async (ending) => {
    const active: AdminSession = {
      ...session,
      stage: "active",
      mfa_verified: true,
      mfa_expires_at: "2026-12-06T10:30:00Z",
      fresh_mfa_expires_at: "2026-12-06T10:30:00Z",
    };
    const reauthenticated = { ...active, expires_at: "2026-12-06T10:30:00Z" };
    vi.mocked(identityApi.me)
      .mockResolvedValueOnce(envelope(active))
      .mockRejectedValueOnce(new ApiError("http", "GET", 401))
      .mockResolvedValue(envelope(reauthenticated));
    let finishLogin!: (
      value: Awaited<ReturnType<typeof identityApi.login>>,
    ) => void;
    vi.mocked(identityApi.login).mockImplementation(
      () =>
        new Promise((resolve) => {
          finishLogin = resolve;
        }),
    );
    vi.spyOn(api, "bootstrapCsrf").mockResolvedValue({} as never);

    let finishRotation!: (
      value: Awaited<ReturnType<typeof identityApi.rotate>>,
    ) => void;
    let failRotation!: (error: Error) => void;
    vi.mocked(identityApi.rotate).mockImplementation(
      () =>
        new Promise((resolve, reject) => {
          finishRotation = resolve;
          failRotation = reject;
        }),
    );

    await act(async () => {
      render(
        <AdminSessionProvider>
          <IdentityPanel section={IDENTITY} />
        </AdminSessionProvider>,
      );
    });
    fireEvent.change(screen.getAllByLabelText("Current password")[1], {
      target: { value: "submitted-secret" },
    });
    fireEvent.submit(button("Replace recovery codes").closest("form")!);
    await act(async () => {
      await Promise.resolve();
    });
    const originalKey = vi.mocked(identityApi.rotate).mock.calls[0][1];

    await act(async () => {
      await vi.advanceTimersByTimeAsync(9 * 60_000);
    });
    expect(screen.getByLabelText("Username")).toBeTruthy();
    expect(
      screen.getByText(/Sign in again to resolve this request/),
    ).toBeTruthy();
    expect(
      screen.queryByLabelText("Current password for receipt check"),
    ).toBeNull();

    fireEvent.change(screen.getByLabelText("Username"), {
      target: { value: "fixture" },
    });
    fireEvent.change(screen.getAllByLabelText("Password")[0], {
      target: { value: "newly-entered-password" },
    });
    await click("Continue");
    expect(button("Continue").disabled).toBe(true);

    if (ending === "cancelled") {
      failRotation(new ApiError("cancelled", "POST"));
    } else {
      finishRotation(
        envelope({
          recovery_code: "sensitive-recovery-code",
          emergency_code: null,
        }),
      );
    }
    await act(async () => {
      await Promise.resolve();
      await Promise.resolve();
    });
    expect(screen.queryByText("sensitive-recovery-code")).toBeNull();
    expect(screen.getByText(/The result is unknown/)).toBeTruthy();
    expect(button("Continue").disabled).toBe(true);
    finishLogin(envelope(reauthenticated));
    await act(async () => {
      await Promise.resolve();
      await Promise.resolve();
    });
    expect(
      screen.getByLabelText("Current password for receipt check"),
    ).toBeTruthy();

    vi.mocked(identityApi.rotate).mockResolvedValueOnce(
      envelope({ recovery_code: null, emergency_code: null }),
    );
    fireEvent.change(
      screen.getByLabelText("Current password for receipt check"),
      { target: { value: "receipt-password" } },
    );
    await click("Check rotation receipt");
    await act(async () => {
      await Promise.resolve();
      await Promise.resolve();
    });
    const calls = vi.mocked(identityApi.rotate).mock.calls;
    expect(calls).toHaveLength(2);
    expect(calls[1][0]).toBe("receipt-password");
    expect(calls[1][0]).not.toBe("submitted-secret");
    expect(calls[1][1]).toBe(originalKey);
    expect(calls[1][2]).toBe(true);
  },
);

it("keeps an unknown rotation intent through MFA step-up without resubmitting it", async () => {
  const active: AdminSession = {
    ...session,
    stage: "active",
    mfa_verified: true,
    fresh_mfa_expires_at: end,
  };
  const needsMfa: AdminSession = {
    ...active,
    stage: "mfa_required",
    mfa_verified: false,
    fresh_mfa_expires_at: null,
  };
  vi.mocked(identityApi.me)
    .mockResolvedValueOnce(envelope(active))
    .mockResolvedValueOnce(envelope(needsMfa))
    .mockResolvedValueOnce(envelope(active))
    .mockResolvedValue(envelope(active));
  vi.mocked(identityApi.challenge).mockResolvedValue(
    envelope({ challenge_id: "5", method: "totp", expires_at: end }),
  );
  vi.mocked(identityApi.verify).mockResolvedValue(
    envelope({ mfa_verified: true }),
  );
  vi.mocked(identityApi.rotate)
    .mockRejectedValueOnce(new ApiError("network", "POST"))
    .mockResolvedValueOnce(
      envelope({ recovery_code: null, emergency_code: null }),
    );
  await act(async () => {
    render(
      <AdminSessionProvider>
        <IdentityPanel section={IDENTITY} />
      </AdminSessionProvider>,
    );
  });
  fireEvent.change(screen.getAllByLabelText("Current password")[1], {
    target: { value: "secret" },
  });
  fireEvent.submit(button("Replace recovery codes").closest("form")!);
  await act(async () => {
    await Promise.resolve();
  });
  fireEvent.click(button("Check rotation receipt"));
  fireEvent.change(
    screen.getByLabelText("Current password for receipt check"),
    { target: { value: "reentered" } },
  );
  fireEvent.submit(
    screen
      .getByLabelText("Current password for receipt check")
      .closest("form")!,
  );
  await act(async () => {
    await Promise.resolve();
    await Promise.resolve();
  });
  expect(identityApi.rotate).toHaveBeenCalledTimes(1);
  expect(button("Request MFA verification")).toBeTruthy();
  await click("Request MFA verification");
  fireEvent.change(screen.getByLabelText("Authenticator code"), {
    target: { value: "012345" },
  });
  fireEvent.submit(
    screen.getByLabelText("Authenticator code").closest("form")!,
  );
  await act(async () => {
    await Promise.resolve();
    await Promise.resolve();
  });
  fireEvent.change(
    screen.getByLabelText("Current password for receipt check"),
    { target: { value: "reentered" } },
  );
  fireEvent.submit(
    screen
      .getByLabelText("Current password for receipt check")
      .closest("form")!,
  );
  await act(async () => {
    await Promise.resolve();
    await Promise.resolve();
  });
  expect(identityApi.rotate).toHaveBeenCalledTimes(2);
  expect(vi.mocked(identityApi.rotate).mock.calls[1][2]).toBe(true);
});

it.each([
  [404, "Start explicit replacement"],
  [403, "Check rotation receipt"],
] as const)(
  "keeps rotation receipt resolution actionable after HTTP %i",
  async (status, expected) => {
    const active: AdminSession = {
      ...session,
      stage: "active",
      mfa_verified: true,
      fresh_mfa_expires_at: end,
    };
    vi.mocked(identityApi.me).mockResolvedValue(envelope(active));
    vi.mocked(identityApi.rotate)
      .mockRejectedValueOnce(new ApiError("network", "POST"))
      .mockRejectedValueOnce(new ApiError("http", "POST", status));
    await act(async () => {
      render(
        <AdminSessionProvider>
          <IdentityPanel section={IDENTITY} />
        </AdminSessionProvider>,
      );
    });
    fireEvent.change(screen.getAllByLabelText("Current password")[1], {
      target: { value: "secret" },
    });
    fireEvent.submit(button("Replace recovery codes").closest("form")!);
    await act(async () => {
      await Promise.resolve();
    });
    fireEvent.change(
      screen.getByLabelText("Current password for receipt check"),
      { target: { value: "again" } },
    );
    fireEvent.submit(
      screen
        .getByLabelText("Current password for receipt check")
        .closest("form")!,
    );
    await act(async () => {
      await Promise.resolve();
      await Promise.resolve();
    });
    expect(button(expected)).toBeTruthy();
    if (status === 403)
      expect(
        screen.queryByRole("button", {
          name: "Acknowledge outcome may be unknown",
        }),
      ).toBeNull();
  },
);
