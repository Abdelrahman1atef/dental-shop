import { useEffect, useRef, useState } from "react";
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
  readCustomerCsrfCookie,
  success,
} from "@/core/api/client";
import {
  configureFirebaseAuth,
  firebaseAuth,
  firebaseConfigured,
} from "@/features/identity/firebase";
import { useContext } from "react";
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

export default function App() {
  const { t, i18n } = useTranslation();
  const auth = useContext(AuthContext);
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
  const registrationIntent = useRef<{ signature: string; key: string } | null>(
    null,
  );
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
    // Always let the server restore a valid session-bound CSRF proof or clear
    // an expired/revoked local session cookie before exchanging a fresh ID token.
    await api.bootstrapCsrf();
    try {
      await exchangeIdentity("/auth/session", success(sessionSchema), token, {
        customerCsrf: readCustomerCsrfCookie(),
      });
      if (
        epoch !== authFlowEpoch.current ||
        firebaseAuth?.currentUser?.uid !== user.uid
      )
        return;
      setLogoutPending(false);
      if (firebaseAuth) await firebaseSignOut(firebaseAuth);
      await auth?.refresh();
    } catch (error) {
      if (
        error instanceof ApiError &&
        error.status === 409 &&
        error.code === "PROFILE_REQUIRED"
      ) {
        setPendingUser(user);
        setMode("complete");
      } else if (
        error instanceof ApiError &&
        error.code === "IDENTITY_SYNC_REQUIRED"
      ) {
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
          return;
        await exchangeIdentity("/auth/session", success(sessionSchema), token, {
          customerCsrf: readCustomerCsrfCookie(),
        });
        if (
          epoch !== authFlowEpoch.current ||
          firebaseAuth?.currentUser?.uid !== user.uid
        )
          return;
        setLogoutPending(false);
        if (firebaseAuth) await firebaseSignOut(firebaseAuth);
        await auth?.refresh();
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
        const profile = {
          mobile,
          ...(displayName ? { display_name: displayName } : {}),
          locale: language,
        };
        const signature = `${pendingUser.uid}:${JSON.stringify(profile)}`;
        if (registrationIntent.current?.signature !== signature) {
          registrationIntent.current = { signature, key: crypto.randomUUID() };
        }
        await api.bootstrapCsrf();
        await exchangeIdentity(
          "/auth/register",
          success(customerSchema),
          await firebaseAuth.currentUser.getIdToken(true),
          {
            customerCsrf: readCustomerCsrfCookie(),
            idempotencyKey: registrationIntent.current.key,
            body: profile,
          },
        );
        if (
          epoch !== authFlowEpoch.current ||
          firebaseAuth?.currentUser?.uid !== pendingUser.uid
        )
          return;
        registrationIntent.current = null;
        await establish(pendingUser, epoch);
      } else {
        const credential =
          mode === "register"
            ? await createUserWithEmailAndPassword(
                instance,
                email.trim(),
                password,
              )
            : await signInWithEmailAndPassword(
                instance,
                email.trim(),
                password,
              );
        if (mode === "register") {
          await sendEmailVerification(credential.user, emailActionSettings);
          setPendingUser(credential.user);
          if (epoch === authFlowEpoch.current) setNotice(text.verification);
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
      await establish(
        (await signInWithPopup(instance, new GoogleAuthProvider())).user,
        epoch,
      );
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
  async function reauthenticateCustomer(customer: Customer) {
    const instance = await configureFirebaseAuth();
    if (!instance || !auth || auth.state.status !== "authenticated")
      throw new Error("Customer session is unavailable");
    const user = identityPassword
      ? (
          await signInWithEmailAndPassword(
            instance,
            customer.email,
            identityPassword,
          )
        ).user
      : (await signInWithPopup(instance, new GoogleAuthProvider())).user;
    const token = await user.getIdToken(true);
    const csrf =
      readCustomerCsrfCookie() ||
      (await api.bootstrapCsrf(), readCustomerCsrfCookie());
    if (!csrf) throw new Error("Customer CSRF context is unavailable");
    // Bind the transient Firebase proof to the already authenticated local customer.
    await exchangeIdentity(
      "/auth/identity-sync",
      success(customerSchema),
      token,
      { customerCsrf: csrf },
    );
    return { instance, user, token, csrf };
  }
  async function linkGoogle() {
    try {
      const instance = await configureFirebaseAuth();
      const customer =
        auth?.state.status === "authenticated" ? auth.state.customer : null;
      if (!instance || !customer || !identityPassword) return;
      if (!readCustomerCsrfCookie()) await api.bootstrapCsrf();
      const credential = await signInWithEmailAndPassword(
        instance,
        customer.email,
        identityPassword,
      );
      const token = await credential.user.getIdToken(true);
      await exchangeIdentity(
        "/auth/identity-sync",
        success(customerSchema),
        token,
        { customerCsrf: readCustomerCsrfCookie() },
      );
      await linkWithPopup(credential.user, new GoogleAuthProvider());
      await exchangeIdentity(
        "/auth/identity-sync",
        success(customerSchema),
        await credential.user.getIdToken(true),
        { customerCsrf: readCustomerCsrfCookie() },
      );
      await firebaseSignOut(instance);
      setIdentityPassword("");
      setNotice(
        language === "ar"
          ? "تم ربط موفر تسجيل الدخول."
          : "Sign-in provider linked.",
      );
    } catch (error) {
      if (firebaseAuth)
        await firebaseSignOut(firebaseAuth).catch(() => undefined);
      setNotice(providerConflict(error) ? text.providerConflict : text.generic);
    }
  }
  async function linkPassword() {
    try {
      const instance = await configureFirebaseAuth();
      const customer =
        auth?.state.status === "authenticated" ? auth.state.customer : null;
      if (!instance || !customer || identityPassword.length < 12) return;
      if (!readCustomerCsrfCookie()) await api.bootstrapCsrf();
      const credential = await signInWithPopup(
        instance,
        new GoogleAuthProvider(),
      );
      const token = await credential.user.getIdToken(true);
      await exchangeIdentity(
        "/auth/identity-sync",
        success(customerSchema),
        token,
        { customerCsrf: readCustomerCsrfCookie() },
      );
      await linkWithCredential(
        credential.user,
        EmailAuthProvider.credential(customer.email, identityPassword),
      );
      await firebaseSignOut(instance);
      setIdentityPassword("");
      setNotice(
        language === "ar"
          ? "تمت إضافة تسجيل الدخول بالبريد."
          : "Email/password sign-in linked.",
      );
    } catch (error) {
      if (firebaseAuth)
        await firebaseSignOut(firebaseAuth).catch(() => undefined);
      setNotice(providerConflict(error) ? text.providerConflict : text.generic);
    }
  }
  async function requestEmailChange() {
    try {
      const customer =
        auth?.state.status === "authenticated" ? auth.state.customer : null;
      if (!customer || !newEmail) return;
      const { instance, user } = await reauthenticateCustomer(customer);
      await verifyBeforeUpdateEmail(user, newEmail.trim(), emailActionSettings);
      setNotice(
        language === "ar"
          ? "افتح رابط التحقق لإتمام تغيير البريد، ثم سجّل الدخول مجددًا."
          : "Open the verification link to finish changing email, then sign in again.",
      );
      await firebaseSignOut(instance);
    } catch {
      setNotice(text.generic);
    }
  }
  async function updateMobile() {
    try {
      const instance = await configureFirebaseAuth();
      const current = auth?.state;
      const customer =
        current?.status === "authenticated" ? current.customer : null;
      const etag =
        current?.status === "authenticated" ? current.etag : undefined;
      if (!instance || !auth || !customer || !etag) return;
      const { token, csrf } = await reauthenticateCustomer(customer);
      await api.mutate("PATCH", "/me", success(customerSchema), {
        body: { mobile },
        ifMatch: etag,
        customerCsrf: csrf,
        identityProof: token,
      });
      await firebaseSignOut(instance);
      setIdentityPassword("");
      await auth.refresh();
    } catch {
      if (firebaseAuth)
        await firebaseSignOut(firebaseAuth).catch(() => undefined);
      setNotice(text.generic);
    }
  }
  async function logout() {
    authFlowEpoch.current++;
    const confirmed = await auth?.signOut();
    if (!confirmed)
      setNotice(
        language === "ar"
          ? "تم إخفاء بيانات الحساب محليًا، لكن تعذر تأكيد إنهاء الجلسة على الخادم."
          : "Private data was hidden locally, but server logout was not confirmed.",
      );
  }
  return (
    <main className="mx-auto max-w-3xl p-8 text-foreground bg-background">
      <h1 className="text-2xl font-semibold">{t("title")}</h1>
      <label className="mt-4 block">
        {t("language")}{" "}
        <select
          value={language}
          onChange={(event) => void i18n.changeLanguage(event.target.value)}
        >
          <option value="en">English</option>
          <option value="ar">العربية</option>
        </select>
      </label>
      {auth?.state.status === "initializing" && (
        <p role="status">
          {language === "ar" ? "جارٍ التحقق من الجلسة…" : "Checking session…"}
        </p>
      )}
      {auth?.state.status === "authenticated" ? (
        <section aria-label="Customer account" className="mt-8 space-y-3">
          <p>
            {text.ready}: {(auth.state.customer as Customer).email}
          </p>
          <p>{(auth.state.customer as Customer).mobile}</p>
          <label className="block">
            {text.password}
            <input
              type="password"
              autoComplete="current-password"
              value={identityPassword}
              onChange={(event) => setIdentityPassword(event.target.value)}
              className="block w-full border p-2"
            />
          </label>
          <button onClick={() => void linkGoogle()}>{text.linkGoogle}</button>
          <button onClick={() => void linkPassword()}>
            {language === "ar"
              ? "إضافة كلمة مرور لحساب Google"
              : "Add a password to a Google account"}
          </button>
          <label className="block">
            {language === "ar" ? "بريد جديد" : "New email"}
            <input
              type="email"
              value={newEmail}
              onChange={(event) => setNewEmail(event.target.value)}
              className="block w-full border p-2"
            />
          </label>
          <button onClick={() => void requestEmailChange()}>
            {language === "ar"
              ? "تغيير البريد عبر Firebase"
              : "Change email through Firebase"}
          </button>
          <label className="block">
            {text.mobile}
            <input
              inputMode="tel"
              value={mobile}
              onChange={(event) => setMobile(event.target.value)}
              className="block w-full border p-2"
            />
          </label>
          <button onClick={() => void updateMobile()}>
            {language === "ar"
              ? "تحديث الهاتف بعد إعادة المصادقة"
              : "Update mobile after reauthentication"}
          </button>
          <button onClick={() => void logout()}>{text.logout}</button>
        </section>
      ) : (
        <section className="mt-8 max-w-md space-y-4">
          {!firebaseConfigured && <p role="status">{text.configured}</p>}
          {mode !== "complete" && (
            <div className="flex gap-3">
              <button onClick={() => setMode("login")}>{text.signIn}</button>
              <button onClick={() => setMode("register")}>{text.signUp}</button>
            </div>
          )}
          <form className="space-y-3" onSubmit={(event) => void submit(event)}>
            {mode !== "complete" && (
              <label className="block">
                {text.email}
                <input
                  required
                  type="email"
                  autoComplete="email"
                  value={email}
                  onChange={(event) => setEmail(event.target.value)}
                  className="block w-full border p-2"
                />
              </label>
            )}
            {mode !== "complete" && (
              <label className="block">
                {text.password}
                <input
                  required
                  minLength={12}
                  type="password"
                  autoComplete={
                    mode === "register" ? "new-password" : "current-password"
                  }
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  className="block w-full border p-2"
                />
              </label>
            )}
            {mode === "complete" && (
              <>
                <p>
                  {text.complete}: {pendingUser?.email}
                </p>
                <label className="block">
                  {text.mobile}
                  <input
                    required
                    inputMode="tel"
                    pattern="(?:\\+201[0125][0-9]{8}|01[0125][0-9]{8})"
                    value={mobile}
                    onChange={(event) => setMobile(event.target.value)}
                    className="block w-full border p-2"
                  />
                </label>
                <label className="block">
                  {text.name}
                  <input
                    value={displayName}
                    onChange={(event) => setDisplayName(event.target.value)}
                    className="block w-full border p-2"
                  />
                </label>
              </>
            )}
            <button
              disabled={busy || !firebaseConfigured}
              className="rounded bg-slate-900 px-4 py-2 text-white"
            >
              {busy ? "…" : mode === "complete" ? text.complete : text.submit}
            </button>
          </form>
          {mode !== "complete" && (
            <>
              <button
                disabled={busy || !firebaseConfigured}
                onClick={() => void google()}
              >
                {text.google}
              </button>
              <button
                disabled={busy || !firebaseConfigured || !email}
                onClick={() => void resetPassword()}
              >
                {text.reset}
              </button>
            </>
          )}
          {pendingUser && mode !== "complete" && (
            <button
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
          {notice && <p role="status">{notice}</p>}
          {auth?.state.status === "unavailable" && (
            <p role="status">{text.generic}</p>
          )}
          {auth?.state.status === "denied" && (
            <p role="alert">{text.generic}</p>
          )}
          {auth?.state.status === "logout-unconfirmed" && (
            <>
              <p role="alert">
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
    </main>
  );
}
