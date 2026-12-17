import { rememberLanguage } from "@/core/localization";
import { ThemeSwitch } from "@/core/theme/ThemeSwitch";
import { useEffect, useRef, useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router";
import { useTranslation } from "react-i18next";
import {
  createUserWithEmailAndPassword,
  EmailAuthProvider,
  GoogleAuthProvider,
  linkWithCredential,
  linkWithPopup,
  sendEmailVerification,
  sendPasswordResetEmail,
  signInWithEmailAndPassword,
  signInWithPopup,
  signOut as firebaseSignOut,
  verifyBeforeUpdateEmail,
} from "firebase/auth";
import {
  ApiError,
  api,
  exchangeIdentity,
  customerCsrfProof,
  readCustomerCsrfCookie,
  runCustomerCookieMutation,
  success,
} from "@/core/api/client";
import {
  configureFirebaseAuth,
  firebaseAuth,
  firebaseConfigured,
} from "@/features/identity/firebase";
import { useContext } from "react";
import { BRAND } from "@/core/brand";
import { BrandLogo } from "@/core/ui/BrandLogo";
import { AuthContext, type Customer } from "@/app/providers/AuthContext";
import { setLogoutPending } from "@/app/providers/AppProviders";
import { z } from "zod";

const customerSchema = z.object({
  id: z.string(),
  mobile: z.string(),
  email: z.string().email(),
  display_name: z.string().nullable(),
  locale: z.enum(["ar", "en"]).nullable(),
  status: z.enum(["active", "disabled"]),
  version: z.number(),
});
const sessionSchema = z.object({ user: customerSchema });
const emailActionSettings = {
  url: window.location.origin + "/",
  handleCodeInApp: false,
};

/** Only an internal path: anything else would let a link choose where to land. */
function safeNext(value: string | null) {
  if (value === null) return null;
  if (!value.startsWith("/") || value.startsWith("//")) return null;
  if (value.includes("://")) return null;
  return value;
}

export default function App() {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const [search] = useSearchParams();
  const next = safeNext(search.get("next"));
  const auth = useContext(AuthContext);

  // Sign-in at the moment of buying returns the buyer to where they were, which
  // is how the address they typed before signing in comes back into view.
  useEffect(() => {
    if (auth?.state.status === "authenticated" && next !== null) {
      navigate(next, { replace: true });
    }
  }, [auth?.state.status, next, navigate]);
  const [mode, setMode] = useState<"login" | "register" | "complete">("login");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [mobile, setMobile] = useState("");
  const [displayName, setDisplayName] = useState("");
  const [identityPassword, setIdentityPassword] = useState("");
  const [newEmail, setNewEmail] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const [pendingUser, setPendingUser] = useState<
    import("firebase/auth").User | null
  >(null);
  const authFlowEpoch = useRef(0);
  const firebaseTransitionTail = useRef<Promise<void>>(Promise.resolve());
  const registrationIntent = useRef<{ signature: string; key: string } | null>(
    null,
  );
  async function runFirebaseTransition<T>(
    epoch: number,
    expectedUid: string | null,
    operation: () => Promise<T>,
  ): Promise<T | undefined> {
    const previous = firebaseTransitionTail.current;
    let release!: () => void;
    firebaseTransitionTail.current = new Promise<void>((resolve) => {
      release = resolve;
    });
    await previous.catch(() => undefined);
    try {
      if (
        epoch !== authFlowEpoch.current ||
        (expectedUid !== null && firebaseAuth?.currentUser?.uid !== expectedUid)
      )
        return undefined;
      const result = await operation();
      return epoch === authFlowEpoch.current ? result : undefined;
    } finally {
      release();
    }
  }
  const language = i18n.resolvedLanguage ?? "ar";
  useEffect(() => {
    document.documentElement.lang = language;
    document.documentElement.dir = i18n.dir(language);
  }, [i18n, language]);
  const text =
    language === "ar"
      ? {
          signIn: "تسجيل الدخول",
          signUp: "إنشاء حساب",
          email: "البريد الإلكتروني",
          password: "كلمة المرور (12 حرفًا على الأقل)",
          mobile: "رقم الهاتف المصري",
          name: "الاسم (اختياري)",
          submit: "متابعة",
          google: "المتابعة باستخدام Google",
          reset: "إرسال رابط استعادة كلمة المرور",
          resend: "إعادة إرسال رسالة التحقق",
          complete: "إكمال الملف الشخصي",
          ready: "تم تسجيل الدخول",
          logout: "تسجيل الخروج",
          configured: "تهيئة Firebase غير متوفرة في هذه البيئة.",
          verification:
            "تحقق من بريدك عبر رابط Firebase ثم عد إلى هنا وسجّل الدخول.",
          generic: "تعذر إكمال الطلب. حاول مرة أخرى لاحقًا.",
          providerConflict:
            "قد يكون لهذا الحساب طريقة دخول أخرى. سجّل الدخول بالطريقة المرتبطة ثم أضف موفرًا من إعدادات الحساب.",
          back: "العودة لتسجيل الدخول",
          linkGoogle: "ربط حساب Google",
        }
      : {
          signIn: "Sign in",
          signUp: "Create account",
          email: "Email",
          password: "Password (at least 12 characters)",
          mobile: "Egyptian mobile",
          name: "Name (optional)",
          submit: "Continue",
          google: "Continue with Google",
          reset: "Send password reset link",
          resend: "Resend verification email",
          complete: "Complete profile",
          ready: "Signed in",
          logout: "Sign out",
          configured: "Firebase is not configured in this environment.",
          verification:
            "Verify your email using the Firebase link, then return and sign in.",
          generic:
            "The request could not be completed. Please try again later.",
          providerConflict:
            "This account may use another sign-in method. Sign in with the linked method, then add a provider in account settings.",
          back: "Back to sign in",
          linkGoogle: "Link Google account",
        };

  async function establish(user: import("firebase/auth").User, epoch: number) {
    await user.reload();
    if (
      epoch !== authFlowEpoch.current ||
      firebaseAuth?.currentUser?.uid !== user.uid
    )
      return;
    if (!user.emailVerified) {
      setPendingUser(user);
      setNotice(text.verification);
      return;
    }
    const token = await user.getIdToken(true);
    if (
      epoch !== authFlowEpoch.current ||
      firebaseAuth?.currentUser?.uid !== user.uid
    )
      return;
    try {
      // Serialize the entire cookie-setting sequence. A newer login queues
      // behind an in-flight older response, so its Set-Cookie wins last.
      const established = await runCustomerCookieMutation(
        () =>
          epoch === authFlowEpoch.current &&
          firebaseAuth?.currentUser?.uid === user.uid,
        async () => {
          const csrf = await customerCsrfProof();
          if (
            epoch !== authFlowEpoch.current ||
            firebaseAuth?.currentUser?.uid !== user.uid
          )
            return false;
          try {
            await exchangeIdentity(
              "/auth/session",
              success(sessionSchema),
              token,
              { customerCsrf: csrf },
            );
          } catch (error) {
            if (
              !(error instanceof ApiError) ||
              error.code !== "IDENTITY_SYNC_REQUIRED"
            ) {
              throw error;
            }
            if (
              epoch !== authFlowEpoch.current ||
              firebaseAuth?.currentUser?.uid !== user.uid
            )
              return false;
            await exchangeIdentity(
              "/auth/identity-sync",
              success(customerSchema),
              token,
              { customerCsrf: readCustomerCsrfCookie() },
            );
            if (
              epoch !== authFlowEpoch.current ||
              firebaseAuth?.currentUser?.uid !== user.uid
            )
              return false;
            await exchangeIdentity(
              "/auth/session",
              success(sessionSchema),
              token,
              { customerCsrf: csrf },
            );
          }
          return true;
        },
      );
      if (
        !established ||
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== user.uid
      )
        return;
      setLogoutPending(false);
      if (firebaseAuth?.currentUser?.uid === user.uid) {
        await runFirebaseTransition(epoch, user.uid, () =>
          firebaseSignOut(firebaseAuth!),
        );
      }
      if (epoch === authFlowEpoch.current) await auth?.refresh();
    } catch (error) {
      if (epoch !== authFlowEpoch.current) return;
      if (
        error instanceof ApiError &&
        error.status === 409 &&
        error.code === "PROFILE_REQUIRED"
      ) {
        setPendingUser(user);
        setMode("complete");
      } else throw error;
    }
  }

  function providerConflict(error: unknown) {
    const code = (error as { code?: unknown } | null)?.code;
    return (
      typeof code === "string" &&
      [
        "auth/account-exists-with-different-credential",
        "auth/credential-already-in-use",
        "auth/email-already-in-use",
      ].includes(code)
    );
  }

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const epoch = ++authFlowEpoch.current;
    setBusy(true);
    setNotice("");
    try {
      const instance = await configureFirebaseAuth();
      if (!instance) throw new Error("Firebase is not configured");
      if (mode === "complete") {
        if (!pendingUser) throw new Error("Email verification is required");
        await pendingUser.reload();
        if (
          epoch !== authFlowEpoch.current ||
          firebaseAuth?.currentUser?.uid !== pendingUser.uid ||
          !firebaseAuth.currentUser.emailVerified
        )
          throw new Error("Email verification is required");
        const token = await pendingUser.getIdToken(true);
        if (
          epoch !== authFlowEpoch.current ||
          firebaseAuth?.currentUser?.uid !== pendingUser.uid
        )
          return;
        const profile = {
          mobile,
          ...(displayName ? { display_name: displayName } : {}),
          locale: language,
        };
        const signature = `${pendingUser.uid}:${JSON.stringify(profile)}`;
        if (registrationIntent.current?.signature !== signature) {
          registrationIntent.current = { signature, key: crypto.randomUUID() };
        }
        const registered = await runCustomerCookieMutation(
          () =>
            epoch === authFlowEpoch.current &&
            firebaseAuth?.currentUser?.uid === pendingUser.uid,
          async () => {
            await api.bootstrapCsrf();
            if (
              epoch !== authFlowEpoch.current ||
              firebaseAuth?.currentUser?.uid !== pendingUser.uid
            )
              return false;
            await exchangeIdentity(
              "/auth/register",
              success(customerSchema),
              token,
              {
                customerCsrf: readCustomerCsrfCookie(),
                idempotencyKey: registrationIntent.current!.key,
                body: profile,
              },
            );
            return true;
          },
        );
        if (
          !registered ||
          epoch !== authFlowEpoch.current ||
          firebaseAuth?.currentUser?.uid !== pendingUser.uid
        )
          return;
        registrationIntent.current = null;
        await establish(pendingUser, epoch);
      } else {
        const credential = await runFirebaseTransition(epoch, null, () =>
          mode === "register"
            ? createUserWithEmailAndPassword(instance, email.trim(), password)
            : signInWithEmailAndPassword(instance, email.trim(), password),
        );
        if (!credential || epoch !== authFlowEpoch.current) return;
        if (firebaseAuth?.currentUser?.uid !== credential.user.uid) return;
        if (mode === "register") {
          if (epoch !== authFlowEpoch.current) return;
          await sendEmailVerification(credential.user, emailActionSettings);
          if (
            epoch === authFlowEpoch.current &&
            firebaseAuth?.currentUser?.uid === credential.user.uid
          ) {
            setPendingUser(credential.user);
            setNotice(text.verification);
          }
        } else await establish(credential.user, epoch);
      }
    } catch (error) {
      if (epoch === authFlowEpoch.current)
        setNotice(
          providerConflict(error) ? text.providerConflict : text.generic,
        );
    } finally {
      if (epoch === authFlowEpoch.current) setBusy(false);
    }
  }

  async function google() {
    const epoch = ++authFlowEpoch.current;
    setBusy(true);
    setNotice("");
    try {
      const instance = await configureFirebaseAuth();
      if (!instance) throw new Error();
      const credential = await runFirebaseTransition(epoch, null, () =>
        signInWithPopup(instance, new GoogleAuthProvider()),
      );
      if (!credential || epoch !== authFlowEpoch.current) return;
      await establish(credential.user, epoch);
    } catch (error) {
      if (epoch === authFlowEpoch.current)
        setNotice(
          providerConflict(error) ? text.providerConflict : text.generic,
        );
    } finally {
      if (epoch === authFlowEpoch.current) setBusy(false);
    }
  }
  async function resetPassword() {
    setBusy(true);
    try {
      const instance = await configureFirebaseAuth();
      if (!instance) throw new Error();
      await sendPasswordResetEmail(instance, email.trim(), emailActionSettings);
    } catch {
      /* Generic confirmation avoids provider/account enumeration. */
    } finally {
      setBusy(false);
      setNotice(
        language === "ar"
          ? "إذا كان الحساب مؤهلًا فسيصل رابط الاستعادة."
          : "If the account is eligible, a reset link will arrive.",
      );
    }
  }
  async function reauthenticateCustomer(
    customer: Customer,
    epoch = authFlowEpoch.current,
  ) {
    const instance = await configureFirebaseAuth();
    if (!instance || !auth || auth.state.status !== "authenticated")
      throw new Error("Customer session is unavailable");
    const credential = await runFirebaseTransition(epoch, null, () =>
      identityPassword
        ? signInWithEmailAndPassword(instance, customer.email, identityPassword)
        : signInWithPopup(instance, new GoogleAuthProvider()),
    );
    if (!credential || epoch !== authFlowEpoch.current) {
      throw new Error("Customer identity changed");
    }
    const user = credential.user;
    if (firebaseAuth?.currentUser?.uid !== user.uid) {
      throw new Error("Customer identity changed");
    }
    const token = await user.getIdToken(true);
    if (
      epoch !== authFlowEpoch.current ||
      firebaseAuth?.currentUser?.uid !== user.uid
    )
      throw new Error("Customer identity changed");
    const csrf = await runCustomerCookieMutation(
      () =>
        epoch === authFlowEpoch.current &&
        firebaseAuth?.currentUser?.uid === user.uid,
      async () => {
        if (!readCustomerCsrfCookie()) await api.bootstrapCsrf();
        if (
          epoch !== authFlowEpoch.current ||
          firebaseAuth?.currentUser?.uid !== user.uid
        )
          throw new Error("Customer identity changed");
        const proof = readCustomerCsrfCookie();
        if (!proof) throw new Error("Customer CSRF context is unavailable");
        // Bind the transient Firebase proof to the current cookie customer.
        await exchangeIdentity(
          "/auth/identity-sync",
          success(customerSchema),
          token,
          { customerCsrf: proof },
        );
        return proof;
      },
    );
    if (!csrf || epoch !== authFlowEpoch.current) {
      throw new Error("Customer identity changed");
    }
    return { instance, user, token, csrf, epoch };
  }
  async function linkGoogle() {
    const epoch = ++authFlowEpoch.current;
    let activeUid: string | null = null;
    try {
      const instance = await configureFirebaseAuth();
      const customer =
        auth?.state.status === "authenticated" ? auth.state.customer : null;
      if (!instance || !customer || !identityPassword) return;
      const credential = await runFirebaseTransition(epoch, null, () =>
        signInWithEmailAndPassword(instance, customer.email, identityPassword),
      );
      if (!credential || epoch !== authFlowEpoch.current) return;
      activeUid = credential.user.uid;
      const token = await credential.user.getIdToken(true);
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== activeUid
      )
        return;
      await runCustomerCookieMutation(
        () =>
          epoch === authFlowEpoch.current &&
          firebaseAuth?.currentUser?.uid === activeUid,
        async () => {
          if (!readCustomerCsrfCookie()) await api.bootstrapCsrf();
          if (
            epoch !== authFlowEpoch.current ||
            firebaseAuth?.currentUser?.uid !== activeUid
          )
            return;
          await exchangeIdentity(
            "/auth/identity-sync",
            success(customerSchema),
            token,
            { customerCsrf: readCustomerCsrfCookie() },
          );
        },
      );
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== activeUid
      )
        return;
      await runFirebaseTransition(epoch, activeUid, () =>
        linkWithPopup(credential.user, new GoogleAuthProvider()),
      );
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== activeUid
      )
        return;
      const linkedToken = await credential.user.getIdToken(true);
      await runCustomerCookieMutation(
        () =>
          epoch === authFlowEpoch.current &&
          firebaseAuth?.currentUser?.uid === activeUid,
        () =>
          exchangeIdentity(
            "/auth/identity-sync",
            success(customerSchema),
            linkedToken,
            { customerCsrf: readCustomerCsrfCookie() },
          ),
      );
      await runFirebaseTransition(epoch, activeUid, () =>
        firebaseSignOut(instance),
      );
      if (epoch !== authFlowEpoch.current) return;
      setIdentityPassword("");
      setNotice(
        language === "ar"
          ? "تم ربط موفر تسجيل الدخول."
          : "Sign-in provider linked.",
      );
    } catch (error) {
      if (
        activeUid &&
        epoch === authFlowEpoch.current &&
        firebaseAuth?.currentUser?.uid === activeUid
      )
        await runFirebaseTransition(epoch, activeUid, () =>
          firebaseSignOut(firebaseAuth!),
        ).catch(() => undefined);
      if (epoch === authFlowEpoch.current)
        setNotice(
          providerConflict(error) ? text.providerConflict : text.generic,
        );
    }
  }
  async function linkPassword() {
    const epoch = ++authFlowEpoch.current;
    let activeUid: string | null = null;
    try {
      const instance = await configureFirebaseAuth();
      const customer =
        auth?.state.status === "authenticated" ? auth.state.customer : null;
      if (!instance || !customer || identityPassword.length < 12) return;
      const credential = await runFirebaseTransition(epoch, null, () =>
        signInWithPopup(instance, new GoogleAuthProvider()),
      );
      if (!credential || epoch !== authFlowEpoch.current) return;
      activeUid = credential.user.uid;
      const token = await credential.user.getIdToken(true);
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== activeUid
      )
        return;
      await runCustomerCookieMutation(
        () =>
          epoch === authFlowEpoch.current &&
          firebaseAuth?.currentUser?.uid === activeUid,
        async () => {
          if (!readCustomerCsrfCookie()) await api.bootstrapCsrf();
          if (
            epoch !== authFlowEpoch.current ||
            firebaseAuth?.currentUser?.uid !== activeUid
          )
            return;
          await exchangeIdentity(
            "/auth/identity-sync",
            success(customerSchema),
            token,
            { customerCsrf: readCustomerCsrfCookie() },
          );
        },
      );
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== activeUid
      )
        return;
      await runFirebaseTransition(epoch, activeUid, () =>
        linkWithCredential(
          credential.user,
          EmailAuthProvider.credential(customer.email, identityPassword),
        ),
      );
      await runFirebaseTransition(epoch, activeUid, () =>
        firebaseSignOut(instance),
      );
      if (epoch !== authFlowEpoch.current) return;
      setIdentityPassword("");
      setNotice(
        language === "ar"
          ? "تمت إضافة تسجيل الدخول بالبريد."
          : "Email/password sign-in linked.",
      );
    } catch (error) {
      if (
        activeUid &&
        epoch === authFlowEpoch.current &&
        firebaseAuth?.currentUser?.uid === activeUid
      )
        await runFirebaseTransition(epoch, activeUid, () =>
          firebaseSignOut(firebaseAuth!),
        ).catch(() => undefined);
      if (epoch === authFlowEpoch.current)
        setNotice(
          providerConflict(error) ? text.providerConflict : text.generic,
        );
    }
  }
  async function requestEmailChange() {
    const epoch = ++authFlowEpoch.current;
    try {
      const customer =
        auth?.state.status === "authenticated" ? auth.state.customer : null;
      if (!customer || !newEmail) return;
      const { instance, user } = await reauthenticateCustomer(customer, epoch);
      await runFirebaseTransition(epoch, user.uid, () =>
        verifyBeforeUpdateEmail(user, newEmail.trim(), emailActionSettings),
      );
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== user.uid
      )
        return;
      setNotice(
        language === "ar"
          ? "افتح رابط التحقق لإتمام تغيير البريد، ثم سجّل الدخول مجددًا."
          : "Open the verification link to finish changing email, then sign in again.",
      );
      await runFirebaseTransition(epoch, user.uid, () =>
        firebaseSignOut(instance),
      );
    } catch {
      if (epoch === authFlowEpoch.current) setNotice(text.generic);
    }
  }
  async function updateMobile() {
    const epoch = ++authFlowEpoch.current;
    try {
      const instance = await configureFirebaseAuth();
      const current = auth?.state;
      const customer =
        current?.status === "authenticated" ? current.customer : null;
      const etag =
        current?.status === "authenticated" ? current.etag : undefined;
      if (!instance || !auth || !customer || !etag) return;
      const { token, csrf, user } = await reauthenticateCustomer(
        customer,
        epoch,
      );
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== user.uid
      )
        return;
      await api.mutate("PATCH", "/me", success(customerSchema), {
        body: { mobile },
        ifMatch: etag,
        customerCsrf: csrf,
        identityProof: token,
      });
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== user.uid
      )
        return;
      await runFirebaseTransition(epoch, user.uid, () =>
        firebaseSignOut(instance),
      );
      setIdentityPassword("");
      if (epoch === authFlowEpoch.current) await auth.refresh();
    } catch {
      if (epoch === authFlowEpoch.current) setNotice(text.generic);
    }
  }
  async function logout() {
    const epoch = ++authFlowEpoch.current;
    const confirmed = await auth?.signOut();
    if (epoch !== authFlowEpoch.current) return;
    if (!confirmed)
      setNotice(
        language === "ar"
          ? "تم إخفاء بيانات الحساب محليًا، لكن تعذر تأكيد إنهاء الجلسة على الخادم."
          : "Private data was hidden locally, but server logout was not confirmed.",
      );
  }
  return (
    <div className="customer-shell">
      <header className="customer-header">
        <div className="brand-lockup">
          {/* The same slot as the storefront's header, so the account pages carry the same mark
              and fall back to the same wordmark when the file is not there. */}
          <BrandLogo src={BRAND.logoFull} variant="full" />
        </div>
        <div className="shop-header-tools">
          <Link className="button-quiet" to="/">
            {language === "ar" ? "العودة إلى المتجر" : "Back to the shop"}
          </Link>
          <ThemeSwitch arabic={language === "ar"} />
          <label className="sr-only" htmlFor="customer-language">
            {t("language")}
          </label>
          <select
            id="customer-language"
            className="language-control"
            value={language}
            onChange={(event) => {
              rememberLanguage(event.target.value);
              void i18n.changeLanguage(event.target.value);
            }}
          >
            <option value="en">English</option>
            <option value="ar">العربية</option>
          </select>
        </div>
      </header>
      <main className="customer-main">
        <div className="customer-content">
          {auth?.state.status === "initializing" && (
            <section className="auth-card">
              <p role="status">
                {language === "ar"
                  ? "جارٍ التحقق من الجلسة…"
                  : "Checking session…"}
              </p>
            </section>
          )}
          {auth?.state.status === "authenticated" ? (
            <section aria-label="Customer account" className="account-card">
              <p className="page-eyebrow">{text.ready}</p>
              <h1 className="page-title">
                {language === "ar" ? "إعدادات الحساب" : "Account settings"}
              </h1>
              <div className="account-grid">
                <section className="account-section">
                  <h2>
                    {language === "ar" ? "بيانات الحساب" : "Account details"}
                  </h2>
                  <p className="identity-value">
                    {text.email}:{" "}
                    <bdi>{(auth.state.customer as Customer).email}</bdi>
                  </p>
                  <p className="identity-value">
                    {text.mobile}:{" "}
                    <bdi>{(auth.state.customer as Customer).mobile}</bdi>
                  </p>
                </section>
                <section className="account-section">
                  <h2>
                    {language === "ar"
                      ? "الأمان وطرق الدخول"
                      : "Security and sign-in methods"}
                  </h2>
                  <label className="field-label">
                    {text.password}
                    <input
                      type="password"
                      autoComplete="current-password"
                      value={identityPassword}
                      onChange={(event) =>
                        setIdentityPassword(event.target.value)
                      }
                      className="field-control"
                    />
                  </label>
                  <div className="button-row">
                    <button
                      className="button-secondary"
                      onClick={() => void linkGoogle()}
                    >
                      {text.linkGoogle}
                    </button>
                    <button
                      className="button-secondary"
                      onClick={() => void linkPassword()}
                    >
                      {language === "ar"
                        ? "إضافة كلمة مرور لحساب Google"
                        : "Add a password to a Google account"}
                    </button>
                  </div>
                </section>
                <section className="account-section">
                  <h2>
                    {language === "ar"
                      ? "تحديث بيانات الاتصال"
                      : "Update contact details"}
                  </h2>
                  <label className="field-label">
                    {language === "ar" ? "بريد جديد" : "New email"}
                    <input
                      type="email"
                      value={newEmail}
                      onChange={(event) => setNewEmail(event.target.value)}
                      className="field-control"
                    />
                  </label>
                  <button
                    className="button-secondary"
                    onClick={() => void requestEmailChange()}
                  >
                    {language === "ar"
                      ? "تغيير البريد عبر Firebase"
                      : "Change email through Firebase"}
                  </button>
                  <label className="field-label">
                    {text.mobile}
                    <input
                      inputMode="tel"
                      value={mobile}
                      onChange={(event) => setMobile(event.target.value)}
                      className="field-control"
                    />
                  </label>
                  <button
                    className="button-secondary"
                    onClick={() => void updateMobile()}
                  >
                    {language === "ar"
                      ? "تحديث الهاتف بعد إعادة المصادقة"
                      : "Update mobile after reauthentication"}
                  </button>
                </section>
                <button
                  className="button-primary"
                  onClick={() => void logout()}
                >
                  {text.logout}
                </button>
              </div>
              {notice && (
                <p role="status" className="notice">
                  {notice}
                </p>
              )}
            </section>
          ) : (
            <section className="auth-card">
              <p className="page-eyebrow">
                {language === "ar" ? "حساب العميل" : "CUSTOMER ACCOUNT"}
              </p>
              <p className="page-title" role="heading" aria-level={1}>
                {t("title")}
              </p>
              <p>
                {mode === "complete"
                  ? text.complete
                  : mode === "register"
                    ? text.signUp
                    : text.signIn}
              </p>
              <p className="page-description">
                {language === "ar"
                  ? "استخدم بريدك الإلكتروني الموثق لإدارة حسابك."
                  : "Use your verified email to access and manage your account."}
              </p>
              {!firebaseConfigured && (
                <p role="status" className="notice">
                  {text.configured}
                </p>
              )}
              {mode !== "complete" && (
                <div className="segmented-control">
                  <button
                    aria-pressed={mode === "login"}
                    onClick={() => setMode("login")}
                  >
                    {text.signIn}
                  </button>
                  <button
                    aria-pressed={mode === "register"}
                    onClick={() => setMode("register")}
                  >
                    {text.signUp}
                  </button>
                </div>
              )}
              <form
                className="form-stack"
                onSubmit={(event) => void submit(event)}
              >
                {mode !== "complete" && (
                  <label className="field-label">
                    {text.email}
                    <input
                      required
                      type="email"
                      autoComplete="email"
                      value={email}
                      onChange={(event) => setEmail(event.target.value)}
                      className="field-control"
                    />
                  </label>
                )}
                {mode !== "complete" && (
                  <label className="field-label">
                    {text.password}
                    <input
                      required
                      minLength={12}
                      type="password"
                      autoComplete={
                        mode === "register"
                          ? "new-password"
                          : "current-password"
                      }
                      value={password}
                      onChange={(event) => setPassword(event.target.value)}
                      className="field-control"
                    />
                  </label>
                )}
                {mode === "complete" && (
                  <>
                    <p className="identity-value">
                      {text.complete}: {pendingUser?.email}
                    </p>
                    <label className="field-label">
                      {text.mobile}
                      <input
                        required
                        inputMode="tel"
                        pattern="(?:\\+201[0125][0-9]{8}|01[0125][0-9]{8})"
                        value={mobile}
                        onChange={(event) => setMobile(event.target.value)}
                        className="field-control"
                      />
                    </label>
                    <label className="field-label">
                      {text.name}
                      <input
                        value={displayName}
                        onChange={(event) => setDisplayName(event.target.value)}
                        className="field-control"
                      />
                    </label>
                  </>
                )}
                <button
                  disabled={busy || !firebaseConfigured}
                  className="button-primary"
                >
                  {busy
                    ? "…"
                    : mode === "complete"
                      ? text.complete
                      : text.submit}
                </button>
              </form>
              {mode !== "complete" && (
                <div className="form-stack">
                  <div className="auth-divider">
                    {language === "ar" ? "أو" : "OR"}
                  </div>
                  <button
                    className="button-secondary"
                    disabled={busy || !firebaseConfigured}
                    onClick={() => void google()}
                  >
                    {text.google}
                  </button>
                  <button
                    className="button-quiet"
                    disabled={busy || !firebaseConfigured || !email}
                    onClick={() => void resetPassword()}
                  >
                    {text.reset}
                  </button>
                </div>
              )}
              {pendingUser && mode !== "complete" && (
                <button
                  className="button-secondary"
                  onClick={() =>
                    void sendEmailVerification(pendingUser, emailActionSettings)
                      .then(() => setNotice(text.verification))
                      .catch(() => setNotice(text.generic))
                  }
                >
                  {text.resend}
                </button>
              )}
              {mode === "complete" && (
                <button
                  onClick={() => {
                    setMode("login");
                    setPendingUser(null);
                  }}
                >
                  {text.back}
                </button>
              )}
              {notice && (
                <p role="status" className="notice">
                  {notice}
                </p>
              )}
              {auth?.state.status === "unavailable" && (
                <p role="status" className="notice">
                  {text.generic}
                </p>
              )}
              {auth?.state.status === "denied" && (
                <p role="alert">{text.generic}</p>
              )}
              {auth?.state.status === "logout-unconfirmed" && (
                <>
                  <p role="alert" className="notice">
                    {language === "ar"
                      ? "لم نتأكد من إنهاء جلسة الخادم؛ لن نستعيد بيانات العميل تلقائيًا."
                      : "Server logout is unconfirmed; customer data will not be restored automatically."}
                  </p>
                  <button onClick={() => void auth.signOut()}>
                    {language === "ar"
                      ? "إعادة محاولة تسجيل الخروج"
                      : "Retry server logout"}
                  </button>
                </>
              )}
            </section>
          )}
        </div>
      </main>
    </div>
  );
}
