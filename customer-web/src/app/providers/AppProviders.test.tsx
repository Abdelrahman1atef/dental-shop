import {
  act,
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { useContext } from "react";
import { afterEach, expect, it } from "vitest";
import { AppProviders, setLogoutPending } from "./AppProviders";
import { AuthContext } from "./AuthContext";
import { server } from "@/test/setup";

function Probe() {
  const auth = useContext(AuthContext);
  return (
    <>
      <output data-testid="status">{auth?.state.status ?? "missing"}</output>
      <output data-testid="customer-email">
        {auth?.state.status === "authenticated"
          ? auth.state.customer.email
          : ""}
      </output>
      <button onClick={() => void auth?.signOut()}>logout</button>
      <button onClick={() => void auth?.refresh()}>refresh</button>
    </>
  );
}

const customer = {
  id: "01J00000000000000000000000",
  mobile: "+201012345678",
  email: "synthetic@example.test",
  display_name: null,
  locale: "en",
  status: "active",
  version: 1,
};

afterEach(() => {
  cleanup();
  setLogoutPending(false);
});

it("ignores a late logout completion after a newer customer session is restored", async () => {
  document.cookie =
    "__Host-dental-customer-csrf=synthetic-csrf-proof; Path=/; Secure; SameSite=Lax";
  setLogoutPending(false);
  let finishLogout!: () => void;
  const logoutPending = new Promise<void>((resolve) => {
    finishLogout = resolve;
  });
  server.use(
    http.get("*/api/v1/me", () =>
      HttpResponse.json(
        { status: true, message: "ok", data: customer },
        { headers: { ETag: '"v1-customer"' } },
      ),
    ),
    http.delete("*/api/v1/auth/session", async () => {
      await logoutPending;
      return HttpResponse.json({
        status: true,
        message: "ok",
        data: { revoked: true },
      });
    }),
  );
  render(
    <AppProviders>
      <Probe />
    </AppProviders>,
  );
  await waitFor(() =>
    expect(screen.getByTestId("status").textContent).toBe("authenticated"),
  );

  fireEvent.click(screen.getByRole("button", { name: "logout" }));
  await waitFor(() =>
    expect(screen.getByTestId("status").textContent).toBe("signed-out"),
  );
  setLogoutPending(false); // A newer Firebase exchange completed successfully.
  fireEvent.click(screen.getByRole("button", { name: "refresh" }));
  await waitFor(() =>
    expect(screen.getByTestId("status").textContent).toBe("authenticated"),
  );

  await act(async () => {
    finishLogout();
  });
  await waitFor(() =>
    expect(screen.getByTestId("status").textContent).toBe("authenticated"),
  );
});

it("restores the bound CSRF proof before retrying logout when its cookie is missing", async () => {
  document.cookie =
    "__Host-dental-customer-csrf=; Path=/; Max-Age=0; Secure; SameSite=Lax";
  setLogoutPending(false);
  let bootstrapCalls = 0;
  let logoutCsrf: string | null = null;
  server.use(
    http.get("*/api/v1/me", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Unauthenticated",
          code: "UNAUTHENTICATED",
          data: null,
        },
        { status: 401 },
      ),
    ),
    http.get("*/sanctum/customer/csrf-cookie", () => {
      bootstrapCalls += 1;
      document.cookie =
        "__Host-dental-customer-csrf=restored-bound-proof; Path=/; Secure; SameSite=Lax";
      return new HttpResponse(null, { status: 204 });
    }),
    http.delete("*/api/v1/auth/session", ({ request }) => {
      logoutCsrf = request.headers.get("X-Customer-CSRF");
      return HttpResponse.json({
        status: true,
        message: "ok",
        data: { revoked: true },
      });
    }),
  );

  render(
    <AppProviders>
      <Probe />
    </AppProviders>,
  );
  await waitFor(() =>
    expect(screen.getByTestId("status").textContent).toBe("signed-out"),
  );

  fireEvent.click(screen.getByRole("button", { name: "logout" }));
  await waitFor(() => expect(bootstrapCalls).toBe(1));
  await waitFor(() => expect(logoutCsrf).toBe("restored-bound-proof"));
  expect(document.cookie).not.toContain("dental_logout_pending=1");
  expect(screen.getByTestId("status").textContent).toBe("signed-out");
});

it("ignores a late /me response after a newer customer identity is restored", async () => {
  setLogoutPending(false);
  let releaseOldResponse!: () => void;
  const oldResponse = new Promise<void>((resolve) => {
    releaseOldResponse = resolve;
  });
  let requests = 0;
  const otherCustomer = {
    ...customer,
    id: "01J00000000000000000000001",
    email: "other@example.test",
  };
  server.use(
    http.get("*/api/v1/me", async () => {
      requests += 1;
      const current = requests;
      if (current === 2) await oldResponse;
      const body = current >= 3 ? otherCustomer : customer;
      return HttpResponse.json(
        { status: true, message: "ok", data: body },
        { headers: { ETag: `\"v1-${body.id}\"` } },
      );
    }),
  );
  render(
    <AppProviders>
      <Probe />
    </AppProviders>,
  );
  await waitFor(() =>
    expect(screen.getByTestId("customer-email").textContent).toBe(
      customer.email,
    ),
  );

  fireEvent.click(screen.getByRole("button", { name: "refresh" }));
  await waitFor(() => expect(requests).toBe(2));
  fireEvent.click(screen.getByRole("button", { name: "refresh" }));
  await waitFor(() =>
    expect(screen.getByTestId("customer-email").textContent).toBe(
      otherCustomer.email,
    ),
  );

  await act(async () => {
    releaseOldResponse();
  });
  await waitFor(() =>
    expect(screen.getByTestId("customer-email").textContent).toBe(
      otherCustomer.email,
    ),
  );
});
