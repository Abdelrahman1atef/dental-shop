import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { server } from "@/test/setup";
import App from "./App";
import { MemoryRouter, Route, Routes } from "react-router";
import { AppProviders } from "@/app/providers/AppProviders";

const firebase = vi.hoisted(() => ({
  auth: { currentUser: null as { uid: string } | null },
  signIn: vi.fn(),
  events: [] as string[],
}));

vi.mock("firebase/app", () => ({ initializeApp: vi.fn(() => ({})) }));
vi.mock("firebase/auth", () => ({
  connectAuthEmulator: vi.fn(),
  getAuth: vi.fn(() => firebase.auth),
  inMemoryPersistence: {},
  setPersistence: vi.fn(async () => undefined),
  createUserWithEmailAndPassword: vi.fn(),
  sendEmailVerification: vi.fn(),
  signInWithEmailAndPassword: firebase.signIn,
  signInWithPopup: vi.fn(),
  signOut: vi.fn(async () => {
    firebase.auth.currentUser = null;
  }),
  sendPasswordResetEmail: vi.fn(),
  verifyBeforeUpdateEmail: vi.fn(),
  linkWithCredential: vi.fn(),
  linkWithPopup: vi.fn(),
  GoogleAuthProvider: class {},
  EmailAuthProvider: { credential: vi.fn() },
}));

const customer = {
  id: "01J00000000000000000000000",
  mobile: "+201012345678",
  email: "verified-customer@example.test",
  display_name: "Synthetic Customer",
  locale: "en" as const,
  status: "active" as const,
  version: 1,
};

beforeEach(() => {
  firebase.auth.currentUser = null;
  firebase.events.length = 0;
  firebase.signIn.mockImplementation(async (auth: { currentUser: unknown }) => {
    expect(auth).toBe(firebase.auth);
    firebase.events.push("firebase-sign-in");
    const user = {
      uid: "synthetic-firebase-uid",
      email: customer.email,
      emailVerified: true,
      reload: vi.fn(async () => undefined),
      getIdToken: vi.fn(async () => {
        firebase.events.push("firebase-token");
        return "synthetic-firebase-id-token";
      }),
    };
    auth.currentUser = user;
    return { user };
  });
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
  document.cookie =
    "__Host-dental-customer-csrf=; Path=/; Max-Age=0; Secure; SameSite=Lax";
});

function renderCustomerApp() {
  render(
    <AppProviders>
      <MemoryRouter>
        <App />
      </MemoryRouter>
    </AppProviders>,
  );
}

function enterLoginCredentials() {
  fireEvent.change(screen.getByRole("combobox"), { target: { value: "en" } });
  fireEvent.change(screen.getByLabelText("Email"), {
    target: { value: customer.email },
  });
  fireEvent.change(screen.getByLabelText("Password (at least 12 characters)"), {
    target: { value: "synthetic-password-123" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Continue" }));
}

it("authenticates a verified Firebase customer through the real API transport and restores /me", async () => {
  const events: string[] = [];
  const requestEvidence: {
    body?: unknown;
    contentType?: string | null;
    authorization?: string | null;
    csrf?: string | null;
  } = {};
  let meCalls = 0;
  server.use(
    http.get("*/api/v1/me", () => {
      meCalls += 1;
      events.push("me");
      if (meCalls === 1) {
        return HttpResponse.json(
          {
            status: false,
            message: "Unauthenticated",
            code: "UNAUTHENTICATED",
            data: null,
          },
          { status: 401 },
        );
      }
      return HttpResponse.json({
        status: true,
        message: "Success",
        data: customer,
      });
    }),
    http.get("*/sanctum/customer/csrf-cookie", () => {
      firebase.events.push("csrf");
      events.push("csrf");
      document.cookie =
        "__Host-dental-customer-csrf=synthetic-csrf-proof; Path=/; Secure; SameSite=Lax";
      return new HttpResponse(null, { status: 204 });
    }),
    http.post("*/api/v1/auth/session", async ({ request }) => {
      events.push("session");
      requestEvidence.body = await request.json();
      requestEvidence.contentType = request.headers.get("content-type");
      requestEvidence.authorization = request.headers.get("authorization");
      requestEvidence.csrf = request.headers.get("x-customer-csrf");
      return HttpResponse.json({
        status: true,
        message: "Success",
        data: { user: customer },
      });
    }),
  );

  renderCustomerApp();
  enterLoginCredentials();

  await waitFor(() => expect(firebase.signIn).toHaveBeenCalled());
  expect(firebase.events).toEqual([
    "firebase-sign-in",
    "firebase-token",
    "csrf",
  ]);
  await waitFor(() => expect(events).toContain("session"));
  await waitFor(() =>
    expect(screen.getByLabelText("Customer account")).toBeTruthy(),
  );
  expect(screen.getByLabelText("Customer account").textContent).toContain(
    customer.email,
  );
  expect(screen.getByLabelText("Customer account").textContent).toContain(
    customer.mobile,
  );
  expect(requestEvidence.body).toEqual({});
  expect(requestEvidence.contentType).toMatch(/application\/json/i);
  expect(requestEvidence.authorization).toBe(
    "Bearer synthetic-firebase-id-token",
  );
  expect(requestEvidence.csrf).toBe("synthetic-csrf-proof");
  expect(meCalls).toBe(2);
});

it("does not expose customer data when Firebase session exchange fails", async () => {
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
      document.cookie =
        "__Host-dental-customer-csrf=synthetic-csrf-proof; Path=/; Secure; SameSite=Lax";
      return new HttpResponse(null, { status: 204 });
    }),
    http.post("*/api/v1/auth/session", () =>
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
  );

  renderCustomerApp();
  enterLoginCredentials();

  await waitFor(() =>
    expect(screen.getByRole("status").textContent).toContain(
      "request could not be completed",
    ),
  );
  expect(screen.queryByLabelText("Customer account")).toBeNull();
  expect(screen.queryByText(customer.email)).toBeNull();
  expect(screen.queryByText(customer.mobile)).toBeNull();
});

/** The endpoints a successful sign-in needs, as the API answers them. */
function successfulSignIn() {
  let meCalls = 0;
  server.use(
    http.get("*/api/v1/me", () => {
      meCalls += 1;
      if (meCalls === 1) {
        return HttpResponse.json(
          {
            status: false,
            message: "Unauthenticated",
            code: "UNAUTHENTICATED",
            data: null,
          },
          { status: 401 },
        );
      }
      return HttpResponse.json({
        status: true,
        message: "Success",
        data: customer,
      });
    }),
    http.get("*/sanctum/customer/csrf-cookie", () => {
      document.cookie =
        "__Host-dental-customer-csrf=synthetic-csrf-proof; Path=/; Secure; SameSite=Lax";
      return new HttpResponse(null, { status: 204 });
    }),
    http.post("*/api/v1/auth/session", () =>
      HttpResponse.json({
        status: true,
        message: "Success",
        data: { user: customer },
      }),
    ),
  );
}

function renderAccountWithReturn(entry: string) {
  render(
    <AppProviders>
      <MemoryRouter initialEntries={[entry]}>
        <Routes>
          <Route path="/account" element={<App />} />
          <Route path="/checkout" element={<p>the checkout screen</p>} />
        </Routes>
      </MemoryRouter>
    </AppProviders>,
  );
}

it("returns the buyer to checkout after signing in there", async () => {
  successfulSignIn();
  renderAccountWithReturn("/account?next=%2Fcheckout");

  enterLoginCredentials();

  expect(await screen.findByText("the checkout screen")).toBeTruthy();
});

it("refuses a return address that is not a page of this shop", async () => {
  successfulSignIn();
  renderAccountWithReturn("/account?next=%2F%2Fevil.example%2Fcheckout");

  enterLoginCredentials();

  // The buyer stays on the account page: a link does not get to choose where
  // the shop sends them after signing in.
  await waitFor(() =>
    expect(screen.getByLabelText("Customer account")).toBeTruthy(),
  );
  expect(screen.queryByText("the checkout screen")).toBeNull();
});
