import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { MemoryRouter } from "react-router";
import { AuthContext } from "@/app/providers/AuthContext";
import App from "./App";

const mocks = vi.hoisted(() => ({
  createUser: vi.fn(),
  sendVerification: vi.fn(),
  bootstrapCsrf: vi.fn(),
  exchange: vi.fn(),
  runCookieMutation: vi.fn(
    async (current: () => boolean, operation: () => Promise<unknown>) =>
      current() ? operation() : undefined,
  ),
}));

vi.mock("@/features/identity/firebase", () => ({
  configureFirebaseAuth: vi.fn(async () => ({})),
  firebaseAuth: {},
  firebaseConfigured: true,
}));

vi.mock("firebase/auth", () => ({
  createUserWithEmailAndPassword: mocks.createUser,
  sendEmailVerification: mocks.sendVerification,
  signInWithEmailAndPassword: vi.fn(),
  signInWithPopup: vi.fn(),
  signOut: vi.fn(),
  sendPasswordResetEmail: vi.fn(),
  verifyBeforeUpdateEmail: vi.fn(),
  linkWithCredential: vi.fn(),
  linkWithPopup: vi.fn(),
  GoogleAuthProvider: class {},
  EmailAuthProvider: { credential: vi.fn() },
}));

vi.mock("@/core/api/client", () => ({
  ApiError: class extends Error {},
  api: { bootstrapCsrf: mocks.bootstrapCsrf },
  exchangeIdentity: mocks.exchange,
  runCustomerCookieMutation: mocks.runCookieMutation,
  readCustomerCsrfCookie: vi.fn(() => undefined),
  success: (schema: unknown) => schema,
}));

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
  localStorage.clear();
});

it("creates an email/password identity in Firebase and requires native verification before profile completion", async () => {
  const user = {
    email: "customer@example.test",
    emailVerified: false,
    reload: vi.fn(),
    getIdToken: vi.fn(),
  };
  mocks.createUser.mockResolvedValue({ user });
  mocks.sendVerification.mockResolvedValue(undefined);

  render(
    <AuthContext.Provider
      value={{
        state: { status: "signed-out" },
        refresh: vi.fn(),
        signOut: vi.fn(),
      }}
    >
      <MemoryRouter>
        <App />
      </MemoryRouter>
    </AuthContext.Provider>,
  );

  fireEvent.change(screen.getByRole("combobox"), {
    target: { value: "en" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Create account" }));
  fireEvent.change(screen.getByLabelText("Email"), {
    target: { value: "customer@example.test" },
  });
  fireEvent.change(screen.getByLabelText("Password (at least 12 characters)"), {
    target: { value: "synthetic-password-123" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Continue" }));

  await waitFor(() => expect(mocks.sendVerification).toHaveBeenCalledOnce());
  expect(mocks.createUser).toHaveBeenCalledWith(
    {},
    "customer@example.test",
    "synthetic-password-123",
  );
  expect(mocks.sendVerification).toHaveBeenCalledWith(
    user,
    expect.objectContaining({ url: window.location.origin + "/" }),
  );
  expect(mocks.exchange).not.toHaveBeenCalled();
  expect(mocks.bootstrapCsrf).not.toHaveBeenCalled();
  expect(Object.entries(localStorage)).toEqual([
    ["kelancare.customer.language", "en"],
  ]);
  expect(screen.getByRole("status").textContent).toContain("Verify your email");
});
