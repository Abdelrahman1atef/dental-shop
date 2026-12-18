import { useCallback, useEffect, useRef, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { useAdminSession } from "@/app/providers/AdminSessionContext";
import type { ConsoleSection } from "@/app/routes";
import { api, ApiError } from "@/core/api/client";
import { identityApi } from "@/features/identity/identityApi";
import type {
  AdminRole,
  AdminSession,
  Staff,
} from "@/features/identity/identityApi";
import {
  clearDraftCatalogIntents,
  DraftCatalog,
} from "@/features/catalog/DraftCatalog";
import { clearCatalogEvidenceIntents } from "@/features/catalog/CatalogEvidencePanel";
import { DistributorPanel } from "@/features/purchasing/DistributorPanel";
import { DistributorQuotePanel } from "@/features/purchasing/DistributorQuotePanel";
import { PurchaseOrderPanel } from "@/features/purchasing/PurchaseOrderPanel";
import { ReceivingPanel } from "@/features/receiving/ReceivingPanel";
import { CountsPanel } from "@/features/counts/CountsPanel";
import { BundlesPanel } from "@/features/bundles/BundlesPanel";
import { StockPanel } from "@/features/stock/StockPanel";
import { availableBySku } from "@/features/stock/stockApi";
import { DeliveryCoveragePanel } from "@/features/settings/DeliveryCoveragePanel";
import { AuditEventsPanel } from "@/features/identity/AuditEventsPanel";
import { SecurityReviewPanel } from "@/features/identity/SecurityReviewPanel";
import { StorefrontContentPanel } from "@/features/settings/StorefrontContentPanel";
import { storefrontContentTransport } from "@/features/settings/storefrontContentTransport";
import { TaxSettingPanel } from "@/features/settings/TaxSettingPanel";
import { LandedCostsPanel } from "@/features/landedCosts/LandedCostsPanel";
import { OrdersPanel } from "@/features/orders/OrdersPanel";
import { PickingPanel } from "@/features/picking/PickingPanel";
import { ShipmentsPanel } from "@/features/shipments/ShipmentsPanel";
import { CodCollectionsPanel } from "@/features/codCollections/CodCollectionsPanel";
import { ShipmentCostsPanel } from "@/features/costs/ShipmentCostsPanel";
import { OperatingExpensesPanel } from "@/features/costs/OperatingExpensesPanel";
import { DispatchSeam } from "@/features/picking/DispatchSeam";
import { PickingSeam } from "@/features/picking/PickingSeam";

type DisplayCode = {
  kind: "recovery" | "emergency" | "activation" | "staff";
  value: string;
};
type PendingOutcome = {
  resolve?: () => Promise<unknown>;
  verify?: () => Promise<boolean>;
  rotationKey?: string;
  receiptState?: "unknown" | "absent" | "denied";
  principal?: string;
  reviewed: boolean;
};
type ExpiringValue = { value: string; expires: string };

export function IdentityPanel({ section }: { section: ConsoleSection }) {
  // The identity screen is the index route; every other route renders one panel and nothing of this one.
  const onIdentity = section.id === "identity-workspace";
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const { session, setSession, activeSession } = useAdminSession();
  const [mode, setMode] = useState<"login" | "activate" | "recover">("login");
  const [busy, setBusy] = useState(false);
  const [checkingAccess, setCheckingAccess] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const [feedback, setFeedback] = useState<string>();
  const [provisioning, setProvisioning] = useState<ExpiringValue>();
  const [challenge, setChallenge] = useState<ExpiringValue>();
  const [secrets, setSecrets] = useState<DisplayCode[]>([]);
  const [saved, setSaved] = useState(false);
  const [outcome, setOutcome] = useState<PendingOutcome>();
  const detachedCodes = useRef(false);
  const rotationIntent = useRef<{ key: string; principal: string } | null>(
    null,
  );
  const [roles, setRoles] = useState<AdminRole[] | undefined>();
  const [rows, setRows] = useState<Staff[]>([]);
  const [staff, setStaff] = useState<{ row: Staff; etag: string }>();
  const epoch = useRef(0);
  const current = useRef<AbortController | null>(null);
  const pending = useRef(false);
  const pendingOperation = useRef<number | null>(null);

  const clearProtected = useCallback(() => {
    if (!detachedCodes.current) {
      setSaved(false);
      setSecrets([]);
    }
    setRoles(undefined);
    setRows([]);
    setStaff(undefined);
  }, []);

  const clear = useCallback(() => {
    detachedCodes.current = false;
    setProvisioning(undefined);
    setChallenge(undefined);
    clearProtected();
  }, [clearProtected]);

  const invalidate = useCallback(() => {
    epoch.current++;
    current.current?.abort();
    if (pendingOperation.current !== null) {
      pendingOperation.current = null;
      pending.current = false;
      setBusy(false);
    }
  }, []);

  const refresh = useCallback(async () => {
    if (pending.current) return false;
    current.current?.abort();
    const call = new AbortController();
    current.current = call;
    const expected = ++epoch.current;
    try {
      const { body } = await identityApi.me(call.signal);
      if (epoch.current !== expected) return false;
      const previous = activeSession.current;
      const response = body.data;
      const now = Date.now();
      if (Date.parse(response.expires_at) <= now) {
        invalidate();
        clear();
        setSession(null);
        return false;
      }
      const mfaExpired =
        !!response.mfa_expires_at && Date.parse(response.mfa_expires_at) <= now;
      const freshMfaExpired =
        !!response.fresh_mfa_expires_at &&
        Date.parse(response.fresh_mfa_expires_at) <= now;
      const next: AdminSession =
        mfaExpired || freshMfaExpired
          ? {
              ...response,
              stage:
                mfaExpired && response.stage === "active"
                  ? "mfa_required"
                  : response.stage,
              mfa_verified: mfaExpired ? false : response.mfa_verified,
              owner_security_access: {
                staff_onboarding: false,
                staff_recovery: false,
                staff_security_management: false,
              },
              // Nothing is blanked here. An expired MFA rewrites the stage to mfa_required above and clears
              // mfa_verified, so no catalogue panel renders in that state; and a stale fresh proof is not a lost
              // grant, so the grants stay as the server returned them and the panels disable on the flag.
              catalog_draft_access: response.catalog_draft_access,
              purchasing_access: response.purchasing_access,
            }
          : response;
      if (mfaExpired || freshMfaExpired) clearProtected();
      if (
        previous?.session_context !== next.session_context ||
        previous.user.id !== next.user.id
      ) {
        clear();
      } else {
        const verificationStages = ["active", "mfa_required"];
        if (
          previous.stage !== next.stage &&
          !(
            verificationStages.includes(previous.stage) &&
            verificationStages.includes(next.stage)
          )
        ) {
          clear();
        } else if (
          (previous.mfa_verified && !next.mfa_verified) ||
          (previous.owner_security_access.staff_security_management &&
            !next.owner_security_access.staff_security_management) ||
          (previous.owner_security_access.role_list &&
            !next.owner_security_access.role_list) ||
          (previous.owner_security_access.staff_name_edit &&
            !next.owner_security_access.staff_name_edit) ||
          (previous.catalog_draft_access.read_operations.length > 0 &&
            next.catalog_draft_access.read_operations.length === 0)
        ) {
          clearProtected();
        }
      }
      setSession(next);
      return true;
    } catch (error) {
      if (epoch.current !== expected) return false;
      const anonymous = error instanceof ApiError && error.status === 401;
      if (activeSession.current && rotationIntent.current)
        setOutcome({
          rotationKey: rotationIntent.current.key,
          principal: rotationIntent.current.principal,
          reviewed: false,
        });
      if (activeSession.current || !anonymous || !detachedCodes.current)
        clear();
      setSession(null);
      return anonymous;
    }
  }, [activeSession, clear, clearProtected, invalidate, setSession]);

  const checkCurrentAccess = useCallback(async () => {
    setCheckingAccess(true);
    try {
      await refresh();
    } finally {
      setCheckingAccess(false);
    }
  }, [refresh]);

  useEffect(() => {
    if (!session) return;
    const deadlines = [
      session.expires_at,
      session.mfa_expires_at,
      session.fresh_mfa_expires_at,
    ]
      .filter((value): value is string => value != null)
      .map((value) => Date.parse(value))
      .filter((time) => time > Date.now());
    if (deadlines.length === 0) return;
    const timer = window.setTimeout(
      () => {
        if (activeSession.current !== session) return;
        const now = Date.now();
        // Invalidate every callback that began under the authorization window
        // which just ended, including MFA and fresh-MFA windows.
        invalidate();
        if (Date.parse(session.expires_at) <= now) {
          clear();
          if (rotationIntent.current)
            setOutcome({
              rotationKey: rotationIntent.current.key,
              principal: rotationIntent.current.principal,
              reviewed: false,
            });
          pending.current = false;
          setBusy(false);
          setSession(null);
        } else {
          const proofExpired =
            !!session.mfa_expires_at &&
            Date.parse(session.mfa_expires_at) <= now;
          clearProtected();
          setSession({
            ...session,
            stage:
              proofExpired && session.stage === "active"
                ? "mfa_required"
                : session.stage,
            mfa_verified: !proofExpired && session.mfa_verified,
            owner_security_access: {
              staff_onboarding: false,
              staff_recovery: false,
              staff_security_management: false,
            },
            catalog_draft_access: { read_operations: [], write_operations: [] },
            purchasing_access: { read_operations: [], write_operations: [] },
          });
        }
        void refresh();
      },
      Math.min(2_147_483_647, Math.min(...deadlines) - Date.now()),
    );
    return () => window.clearTimeout(timer);
  }, [
    activeSession,
    refresh,
    session,
    clear,
    clearProtected,
    invalidate,
    setSession,
  ]);

  useEffect(() => {
    if (!provisioning) return;
    const timer = window.setTimeout(
      () => setProvisioning(undefined),
      Math.max(0, Date.parse(provisioning.expires) - Date.now()),
    );
    return () => window.clearTimeout(timer);
  }, [provisioning]);

  useEffect(() => {
    if (!challenge) return;
    const timer = window.setTimeout(
      () => setChallenge(undefined),
      Math.max(0, Date.parse(challenge.expires) - Date.now()),
    );
    return () => window.clearTimeout(timer);
  }, [challenge]);

  useEffect(() => {
    void refresh();
    const visibility = () => {
      if (document.hidden) {
        invalidate();
        clear();
        setSession(null);
      } else {
        void refresh();
      }
    };
    const revalidate = () => void refresh();
    document.addEventListener("visibilitychange", visibility);
    window.addEventListener("online", revalidate);
    window.addEventListener("pageshow", revalidate);
    const timer = window.setInterval(revalidate, 60_000);
    return () => {
      invalidate();
      window.clearInterval(timer);
      document.removeEventListener("visibilitychange", visibility);
      window.removeEventListener("online", revalidate);
      window.removeEventListener("pageshow", revalidate);
    };
  }, [refresh, clear, invalidate, setSession]);

  type Effect = () => void;
  type Retain = (
    resolve: () => Promise<unknown>,
    readOnly?: boolean,
    safeRotationKey?: string,
  ) => void;
  type Operation = (retain: Retain) => Promise<Effect | void>;

  function run(operation: Operation, mutation = true) {
    if (pending.current || (outcome && mutation) || secrets.length > 0) return;
    pending.current = true;
    const expected = ++epoch.current;
    pendingOperation.current = expected;
    const principal = activeSession.current?.user.id;
    let recover: (() => Promise<unknown>) | undefined;
    let verify: (() => Promise<boolean>) | undefined;
    let rotationKey: string | undefined;
    current.current?.abort();
    setBusy(true);
    setFeedback(undefined);
    void (async () => {
      try {
        const apply = await operation((resolve, readOnly, safeKey) => {
          if (readOnly) verify = async () => (await resolve()) === true;
          else if (safeKey) {
            rotationKey = safeKey;
            if (principal) rotationIntent.current = { key: safeKey, principal };
          } else recover = resolve;
        });
        if (epoch.current === expected) {
          apply?.();
          if (rotationKey) rotationIntent.current = null;
        } else if (mutation && rotationKey && principal) {
          // Keep only the receipt locator when authorization expires. The
          // stale response may contain one-time secrets and must be discarded.
          setOutcome({ rotationKey, principal, reviewed: false });
        }
      } catch (error) {
        const uncertain =
          mutation &&
          error instanceof ApiError &&
          (["network", "timeout", "cancelled", "contract"].includes(
            error.kind,
          ) ||
            (error.status ?? 0) >= 500);
        if (epoch.current !== expected) {
          const intent = rotationIntent.current;
          if (uncertain && intent)
            setOutcome({
              rotationKey: intent.key,
              principal: intent.principal,
              reviewed: false,
            });
          return;
        }
        if (uncertain)
          setOutcome({
            resolve: recover,
            verify,
            rotationKey: rotationIntent.current?.key ?? rotationKey,
            principal,
            reviewed: false,
          });
        if (
          error instanceof ApiError &&
          [401, 403].includes(error.status ?? 0)
        ) {
          const intent = rotationIntent.current;
          if (mutation && intent)
            setOutcome({
              rotationKey: intent.key,
              principal: intent.principal,
              reviewed: false,
            });
          clear();
          setSession(null);
        }
        if (!uncertain) {
          setFeedback(
            t(
              "Request failed. Check the details or refresh access before trying again.",
              "تعذّر إتمام الطلب. تحقّق من البيانات أو حدّث الوصول قبل المحاولة مجددًا.",
            ),
          );
        }
      } finally {
        if (pendingOperation.current === expected) {
          pendingOperation.current = null;
          pending.current = false;
          setBusy(false);
        }
      }
    })();
  }

  async function recoverOutcome(currentPassword?: string) {
    if (!outcome || pending.current) return;
    if (!(await refresh())) return;
    if (outcome.rotationKey && !currentPassword) return;
    if (
      outcome.rotationKey &&
      (!activeSession.current?.mfa_verified ||
        !activeSession.current.fresh_mfa_expires_at ||
        Date.parse(activeSession.current.fresh_mfa_expires_at) <= Date.now())
    ) {
      setFeedback(
        t(
          "Complete MFA step-up, then check the receipt with your current password.",
          "أكمل التحقق الإضافي ثم افحص الإيصال بكلمة مرورك الحالية.",
        ),
      );
      return;
    }
    const check = outcome.rotationKey
      ? () => identityApi.rotate(currentPassword!, outcome.rotationKey!, true)
      : (outcome.resolve ?? outcome.verify);
    if (!check || activeSession.current?.user.id !== outcome.principal) {
      setOutcome({ ...outcome, reviewed: true });
      return;
    }
    if (pending.current) return;
    pending.current = true;
    setBusy(true);
    const expected = epoch.current;
    pendingOperation.current = expected;
    try {
      const result = await check();
      if (!outcome.resolve && !outcome.rotationKey && result !== true) {
        if (epoch.current === expected)
          setOutcome({ ...outcome, reviewed: true });
        return;
      }
      if (epoch.current === expected) {
        if (outcome.rotationKey) rotationIntent.current = null;
        setOutcome(undefined);
        setFeedback(
          t(
            "The original request resolved. If a code was lost, use the explicit replacement action.",
            "حُسم الطلب الأصلي. إذا ضاع الرمز، استخدم إجراء الاستبدال الصريح.",
          ),
        );
      }
    } catch (error) {
      if (epoch.current === expected) {
        const absent = error instanceof ApiError && error.status === 404;
        const denied =
          error instanceof ApiError && [401, 403].includes(error.status ?? 0);
        setOutcome({
          ...outcome,
          receiptState: absent ? "absent" : denied ? "denied" : "unknown",
          reviewed: absent || denied,
        });
        setFeedback(
          t(
            absent
              ? "No receipt exists for this request. You may explicitly start a replacement operation."
              : denied
                ? "Receipt access was denied. Refresh access and verify your current password before checking again."
                : "The original outcome is still unconfirmed because receipt lookup failed. Keep the intent and try again.",
            absent
              ? "لا يوجد إيصال لهذا الطلب. يمكنك بدء عملية بديلة صريحة."
              : denied
                ? "رُفض الوصول إلى الإيصال. حدّث الوصول وأدخل كلمة المرور الحالية للتحقق مجددًا."
                : "لا تزال نتيجة الطلب غير مؤكدة لتعذر قراءة الإيصال. احتفظ بالنية وحاول مجددًا.",
          ),
        );
      }
    } finally {
      if (pendingOperation.current === expected) {
        pendingOperation.current = null;
        pending.current = false;
        setBusy(false);
      }
    }
  }

  function presentCodes(
    data: { recovery_code: string | null; emergency_code: string | null },
    detached = false,
  ) {
    detachedCodes.current = detached;
    setSaved(false);
    setSecrets([
      ...(data.recovery_code
        ? [{ kind: "recovery" as const, value: data.recovery_code }]
        : []),
      ...(data.emergency_code
        ? [{ kind: "emergency" as const, value: data.emergency_code }]
        : []),
    ]);
  }

  function form(
    event: FormEvent<HTMLFormElement>,
    action: (
      data: Record<string, string>,
      retain: Parameters<Operation>[0],
    ) => Promise<Effect | void>,
    mutation = true,
  ) {
    event.preventDefault();
    if (pending.current || (outcome && mutation) || secrets.length > 0) return;
    const element = event.currentTarget;
    const data = Object.fromEntries(
      [...new FormData(element)].map(([key, value]) => [key, String(value)]),
    );
    element.reset();
    run((retain) => action(data, retain), mutation);
  }

  const field = (
    name: string,
    label: string,
    kind = "text",
    autoComplete?: string,
  ) => (
    <label
      className={`admin-field ${kind === "password" ? "admin-password-field" : ""}`.trim()}
    >
      {label}
      <span className="admin-password-control">
        <input
          className="admin-input"
          name={name}
          type={kind === "password" && showPassword ? "text" : kind}
          required
          autoComplete={autoComplete}
        />
        {kind === "password" && (
          <button
            type="button"
            className="admin-password-toggle"
            onClick={() => setShowPassword((visible) => !visible)}
            aria-label={
              showPassword
                ? t("Hide password", "إخفاء كلمة المرور")
                : t("Show password", "إظهار كلمة المرور")
            }
            aria-pressed={showPassword}
          >
            <svg
              viewBox="0 0 24 24"
              aria-hidden="true"
              focusable="false"
              className="admin-password-icon"
            >
              {showPassword ? (
                <>
                  <path d="M3 3l18 18" />
                  <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                  <path d="M9.9 4.3A11.7 11.7 0 0 1 12 4c5 0 8.7 4 10 8a12.4 12.4 0 0 1-3.1 4.9M6.2 6.2C4 7.7 2.6 10 2 12c1.3 4 5 8 10 8 1.3 0 2.5-.3 3.6-.8" />
                </>
              ) : (
                <>
                  <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                  <circle cx="12" cy="12" r="2.5" />
                </>
              )}
            </svg>
          </button>
        )}
      </span>
    </label>
  );
  const submit = (label: string) => (
    <button className="admin-button" disabled={busy}>
      {label}
    </button>
  );
  const action = (label: string, perform: Operation, mutation = true) => (
    <button
      type="button"
      className="admin-button"
      disabled={busy}
      onClick={() => run(perform, mutation)}
    >
      {label}
    </button>
  );
  const panel = (child: ReactNode, className = "") => (
    <div className={`admin-card grid gap-3 ${className}`.trim()}>{child}</div>
  );
  const password = t("Password", "كلمة المرور");
  const proof = t("Authenticator code", "رمز تطبيق المصادقة");
  // The shell owns the clock: a panel cannot read a session's expiry for itself, so the fact is computed once
  // here and passed down as one flag.
  const freshProof =
    !!session?.fresh_mfa_expires_at &&
    Date.parse(session.fresh_mfa_expires_at) > Date.now();

  return (
    <section
      className={`grid gap-5 ${onIdentity ? "admin-identity-screen" : ""}`.trim()}
      // The identity screen's own anchor, and only on the identity screen: every other route's panel carries the id
      // its own item points at, and two elements with one id is not a page anybody can link into.
      id={onIdentity ? "identity-workspace" : undefined}
      // Named only on the identity screen. Every other route used to announce itself inside a region called "Admin
      // identity", which is a lie a screen reader read on every page; naming the wrapper after the screen instead
      // would give two elements one name, because every panel already names itself.
      aria-label={onIdentity ? t("Admin identity", "هوية الإدارة") : undefined}
    >
      {feedback && (
        <p role="alert" className="admin-notice">
          {feedback}
        </p>
      )}
      {session && (
        <button
          type="button"
          className="admin-button-secondary justify-self-start"
          disabled={busy}
          onClick={() => void checkCurrentAccess()}
        >
          {t("Refresh access", "تحديث الوصول")}
        </button>
      )}
      {secrets.length > 0 && (
        <div className="admin-card">
          <p>
            {t(
              "Store or hand off these codes securely. They are displayed once.",
              "احفظ هذه الرموز أو سلّمها بأمان. تُعرض مرة واحدة.",
            )}
          </p>
          {secrets.map(({ kind, value }) => (
            <p key={kind}>
              {kind === "recovery"
                ? t("Ordinary recovery code", "رمز الاسترداد العادي")
                : kind === "emergency"
                  ? t("Owner emergency code", "رمز طوارئ المالك")
                  : kind === "activation"
                    ? t("Staff activation code", "رمز تفعيل الموظف")
                    : t(
                        "Staff recovery authorization",
                        "إذن استرداد الموظف",
                      )}{" "}
              <code className="break-all">{value}</code>
            </p>
          ))}
          <label>
            <input
              type="checkbox"
              checked={saved}
              onChange={(event) => setSaved(event.target.checked)}
            />{" "}
            {t(
              "I saved or handed off the codes securely.",
              "حفظت الرموز أو سلّمتها بأمان.",
            )}
          </label>{" "}
          <button
            className="admin-button-secondary"
            type="button"
            disabled={!saved}
            onClick={() => {
              setSecrets([]);
              detachedCodes.current = false;
              setSaved(false);
            }}
          >
            {t("Dismiss codes", "إغلاق عرض الرموز")}
          </button>
        </div>
      )}
      {outcome && (
        <div role="status" className="admin-notice">
          <p>
            {t(
              "The result is unknown. Check the original outcome before submitting a new command.",
              "نتيجة الطلب غير معروفة. تحقّق من الطلب الأصلي قبل إرسال عملية جديدة.",
            )}
          </p>
          {outcome.rotationKey ? (
            session ? (
              <form
                onSubmit={(event) => {
                  event.preventDefault();
                  const formElement = event.currentTarget;
                  const password = String(
                    new FormData(formElement).get("receipt_password") ?? "",
                  );
                  formElement.reset();
                  void recoverOutcome(password);
                }}
              >
                {field(
                  "receipt_password",
                  t(
                    "Current password for receipt check",
                    "كلمة المرور الحالية للتحقق من الإيصال",
                  ),
                  "password",
                  "current-password",
                )}
                <button className="admin-button" type="submit" disabled={busy}>
                  {t("Check rotation receipt", "التحقق من إيصال الاستبدال")}
                </button>
              </form>
            ) : (
              <p>
                {t(
                  "Sign in again to resolve this request. Its receipt key is retained; sensitive responses are discarded.",
                  "سجّل الدخول مجددًا لحسم هذا الطلب. احتُفظ بمفتاح إيصال العملية وتُهمل الاستجابات الحساسة.",
                )}
              </p>
            )
          ) : (
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy}
              onClick={() => void recoverOutcome()}
            >
              {outcome.resolve
                ? t("Resolve original request", "حسم الطلب الأصلي")
                : t("Check current access", "التحقق من الوصول الحالي")}
            </button>
          )}
          {outcome.rotationKey && outcome.receiptState === "absent" && (
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy}
              onClick={() => {
                rotationIntent.current = null;
                setOutcome(undefined);
                setFeedback(
                  t(
                    "No mutation was recorded. Submit a new replacement only when you choose to.",
                    "لم تُسجل عملية. أرسل استبدالًا جديدًا فقط عند اختيارك.",
                  ),
                );
              }}
            >
              {t("Start explicit replacement", "بدء استبدال صريح")}
            </button>
          )}
          {outcome.reviewed &&
            (!outcome.rotationKey || outcome.receiptState === "absent") && (
              <button
                className="admin-button-secondary"
                type="button"
                disabled={busy}
                onClick={() => {
                  setOutcome(undefined);
                  setFeedback(
                    t(
                      "Use an explicit replacement or a verified next action. A previous command may have succeeded.",
                      "استخدم إجراء الاستبدال الصريح أو الخطوة التالية بعد التحقق. ربما نجح الطلب السابق.",
                    ),
                  );
                }}
              >
                {t(
                  "Acknowledge outcome may be unknown",
                  "أقرّ بأن النتيجة قد تبقى غير معروفة",
                )}
              </button>
            )}
        </div>
      )}
      <fieldset
        disabled={busy || secrets.length > 0}
        className="grid gap-5 border-0 p-0"
      >
        {!session &&
          panel(
            <>
              <h1 className="admin-login-title">
                {t("KelanCare", "كيلان كير")}
              </h1>
              <p className="admin-login-description">
                {t(
                  "Manage your staff access securely.",
                  "أدر وصول الموظفين بأمان.",
                )}
              </p>
              <div className="admin-login-action-row">
                <button
                  type="button"
                  className="admin-button-secondary admin-login-check"
                  disabled={busy || checkingAccess}
                  onClick={() => void checkCurrentAccess()}
                  aria-busy={checkingAccess}
                >
                  {checkingAccess && (
                    <span className="admin-button-spinner" aria-hidden="true" />
                  )}
                  {checkingAccess
                    ? t(
                        "Checking current access…",
                        "جارٍ التحقق من الوصول الحالي…",
                      )
                    : t("Check current access", "التحقق من الوصول الحالي")}
                </button>
                <p className="admin-hint" id="identity-access-help">
                  {t(
                    "Check whether an existing admin session is available. This does not change your account or credentials.",
                    "تحقّق من وجود جلسة إدارة حالية. لا يغيّر هذا الإجراء حسابك أو بيانات الدخول.",
                  )}
                </p>
                <label htmlFor="identity-action">
                  {t("Action", "الإجراء")}{" "}
                  <span className="admin-select-wrap">
                    <select
                      id="identity-action"
                      name="action"
                      aria-describedby="identity-action-help"
                      value={mode}
                      onChange={(event) =>
                        setMode(event.target.value as typeof mode)
                      }
                      disabled={busy}
                    >
                      <option value="login">
                        {t("Sign in", "تسجيل الدخول")}
                      </option>
                      <option value="activate">
                        {t("Activate staff account", "تفعيل حساب موظف")}
                      </option>
                      <option value="recover">
                        {t("Recover access", "استرداد الوصول")}
                      </option>
                    </select>
                  </span>
                </label>
              </div>
              <p className="admin-hint" id="identity-action-help">
                {mode === "login"
                  ? t(
                      "Use your existing staff credentials.",
                      "استخدم بيانات دخول الموظف الحالية.",
                    )
                  : mode === "activate"
                    ? t(
                        "Use an issued activation code to activate a staff account.",
                        "استخدم رمز التفعيل المُصدر لتفعيل حساب موظف.",
                      )
                    : t(
                        "Use an approved recovery proof to restore access.",
                        "استخدم إثبات الاسترداد المعتمد لاستعادة الوصول.",
                      )}
              </p>
              <form
                key={mode}
                className="grid gap-2 admin-login-form"
                onSubmit={(e) =>
                  form(
                    e,
                    async (data) => {
                      await api.bootstrapCsrf();
                      if (mode === "activate") {
                        await identityApi.activate(data);
                        return () => {
                          setMode("login");
                          setFeedback(
                            t(
                              "Account activated. Sign in.",
                              "تم تفعيل الحساب. سجّل الدخول.",
                            ),
                          );
                        };
                      }
                      if (mode === "recover") await identityApi.recover(data);
                      const result =
                        mode === "recover"
                          ? await identityApi.me()
                          : await identityApi.login(data);
                      return () => setSession(result.body.data);
                    },
                    mode !== "login",
                  )
                }
              >
                {field(
                  "username",
                  t("Username", "اسم المستخدم"),
                  "text",
                  "username",
                )}
                {field(
                  "password",
                  password,
                  "password",
                  mode === "activate" ? "new-password" : "current-password",
                )}
                {mode === "activate" &&
                  field("activation_code", t("Activation code", "رمز التفعيل"))}
                {mode === "recover" && (
                  <>
                    <label>
                      {t("Recovery method", "طريقة الاسترداد")}{" "}
                      <span className="admin-select-wrap">
                        <select name="method">
                          <option value="recovery_code">
                            {t("Recovery code", "رمز الاسترداد")}
                          </option>
                          <option value="owner_emergency">
                            {t("Owner emergency code", "رمز طوارئ المالك")}
                          </option>
                          <option value="staff_recovery">
                            {t("Staff authorization", "إذن استرداد الموظف")}
                          </option>
                        </select>
                      </span>
                    </label>
                    {field("code", t("Recovery proof", "إثبات الاسترداد"))}
                  </>
                )}
                {submit(t("Continue", "متابعة"))}
              </form>
            </>,
            "admin-login-card",
          )}
        {onIdentity && session && (
          <>
            <h2>{session.user.display_name}</h2>
            {/* #286: logging out is not the screen's act, so it is a quiet link in this header rather than a filled
                button above the one that is. The owner picked this shape - "غير مكانه اصلا خليه فى الheader شكله وحش
                و هو فى الوش كدا" - and the variant is `admin-button-quiet`, which carries its own rule. */}
            <button
              type="button"
              className="admin-button-quiet"
              disabled={busy}
              onClick={() =>
                run(async () => {
                  await identityApi.logout();
                  clearDraftCatalogIntents(session.user.id);
                  clearCatalogEvidenceIntents(session.user.id);
                  return () => {
                    clear();
                    setSession(null);
                  };
                })
              }
            >
              {t("Sign out", "تسجيل الخروج")}
            </button>
            {["enrollment_required", "recovery_enrollment"].includes(
              session.stage,
            ) &&
              panel(
                <>
                  {action(
                    t("Set up authenticator", "إعداد تطبيق المصادقة"),
                    async () => {
                      const result = await identityApi.enrollment();
                      const seed = new URL(
                        result.body.data.provisioning_uri,
                      ).searchParams.get("secret");
                      if (!seed || !/^[A-Z2-7]+$/.test(seed))
                        throw new Error("Invalid provisioning secret");
                      return () =>
                        setProvisioning({
                          value: seed,
                          expires: result.body.data.expires_at,
                        });
                    },
                  )}
                  {provisioning && (
                    <>
                      <p>
                        {t(
                          "Enter this setup key in your authenticator:",
                          "أدخل مفتاح الإعداد في تطبيق المصادقة:",
                        )}{" "}
                        <code>{provisioning.value}</code>
                      </p>
                      <form
                        onSubmit={(e) =>
                          form(e, async (data) => {
                            const { body } = await identityApi.confirm(
                              data.proof,
                            );
                            return () => {
                              clear();
                              setSession(null);
                              presentCodes(body.data, true);
                              setMode("login");
                            };
                          })
                        }
                      >
                        {field("proof", proof, "text", "one-time-code")}
                        {submit(t("Confirm setup", "تأكيد الإعداد"))}
                      </form>
                    </>
                  )}
                </>,
              )}
            {["active", "mfa_required"].includes(session.stage) &&
              session.mfa_required &&
              panel(
                <>
                  {action(
                    t("Request MFA verification", "طلب التحقق الإضافي"),
                    async () => {
                      const { body } = await identityApi.challenge();
                      return () =>
                        setChallenge({
                          value: body.data.challenge_id,
                          expires: body.data.expires_at,
                        });
                    },
                    false,
                  )}
                  {challenge && (
                    <form
                      onSubmit={(e) =>
                        form(
                          e,
                          async (data) => {
                            await identityApi.verify(
                              challenge.value,
                              data.proof,
                            );
                            const { body } = await identityApi.me();
                            return () => {
                              clear();
                              setSession(body.data);
                            };
                          },
                          false,
                        )
                      }
                    >
                      {field("proof", proof, "text", "one-time-code")}
                      {submit(t("Verify", "تحقّق"))}
                    </form>
                  )}
                </>,
              )}
            {onIdentity &&
              session &&
              session.stage === "active" &&
              panel(
                <>
                  <form
                    onSubmit={(e) =>
                      form(e, async (data) => {
                        await identityApi.changePassword(data);
                        return () => {
                          clear();
                          setSession(null);
                          setMode("login");
                        };
                      })
                    }
                  >
                    {field(
                      "current_password",
                      t("Current password", "كلمة المرور الحالية"),
                      "password",
                      "current-password",
                    )}
                    {field(
                      "new_password",
                      t("New password", "كلمة المرور الجديدة"),
                      "password",
                      "new-password",
                    )}
                    {submit(t("Change password", "تغيير كلمة المرور"))}
                  </form>
                  {session.mfa_verified && (
                    <form
                      onSubmit={(e) =>
                        form(e, async (data, retain) => {
                          const key = crypto.randomUUID();
                          retain(() => Promise.resolve(), false, key);
                          const { body } = await identityApi.rotate(
                            data.current_password,
                            key,
                          );
                          return () => presentCodes(body.data);
                        })
                      }
                    >
                      {field(
                        "current_password",
                        t("Current password", "كلمة المرور الحالية"),
                        "password",
                        "current-password",
                      )}
                      {submit(
                        t("Replace recovery codes", "استبدال رموز الاسترداد"),
                      )}
                    </form>
                  )}
                </>,
              )}
            {onIdentity &&
              session &&
              session.owner_security_access.staff_onboarding &&
              panel(
                <>
                  <form
                    onSubmit={(e) =>
                      form(e, async (data, retain) => {
                        const key = crypto.randomUUID();
                        const input = {
                          username: data.username,
                          display_name: data.display_name,
                        };
                        const execute = () => identityApi.create(input, key);
                        retain(() => identityApi.create(input, key, true));
                        const { body } = await execute();
                        return () => {
                          setRows([]);
                          setSecrets(
                            body.data.activation_code
                              ? [
                                  {
                                    kind: "activation",
                                    value: body.data.activation_code,
                                  },
                                ]
                              : [],
                          );
                        };
                      })
                    }
                  >
                    {field("username", t("Staff username", "اسم دخول الموظف"))}
                    {field("display_name", t("Display name", "الاسم الظاهر"))}
                    {submit(t("Create staff account", "إنشاء حساب موظف"))}
                  </form>
                  {action(
                    t("List staff", "عرض الموظفين"),
                    async () => {
                      const { body } = await identityApi.list();
                      return () => setRows(body.data);
                    },
                    false,
                  )}
                  <ul>
                    {rows.map((row) => (
                      <li key={row.id}>
                        {action(
                          row.display_name,
                          async () => {
                            const result = await identityApi.detail(row.id);
                            if (!result.etag) throw new Error("Missing ETag");
                            const etag = result.etag;
                            return () =>
                              setStaff({ row: result.body.data, etag });
                          },
                          false,
                        )}
                      </li>
                    ))}
                  </ul>
                </>,
              )}
            {onIdentity &&
              session &&
              session.owner_security_access.role_list &&
              panel(
                <>
                  <h3>{t("Roles", "الأدوار")}</h3>
                  {action(
                    t("List roles", "عرض الأدوار"),
                    async () => {
                      const response = await identityApi.roles();
                      return () => setRoles(response.body.data);
                    },
                    false,
                  )}
                  {roles &&
                    (roles.length === 0 ? (
                      <p>{t("No roles found.", "لا توجد أدوار.")}</p>
                    ) : (
                      <ul>
                        {roles.map((role) => (
                          <li key={role.id}>
                            <strong>{role.name}</strong> <bdi>{role.code}</bdi>
                            <p>
                              {t("Permissions", "الصلاحيات")}:{" "}
                              {role.permission_codes.length === 0 ? (
                                t("None", "لا توجد")
                              ) : (
                                <bdi>{role.permission_codes.join(", ")}</bdi>
                              )}
                            </p>
                          </li>
                        ))}
                      </ul>
                    ))}
                </>,
              )}
            {onIdentity &&
              session &&
              staff &&
              session.owner_security_access.staff_name_edit &&
              panel(
                <form
                  key={`${staff.row.id}:${staff.etag}`}
                  onSubmit={(event) =>
                    form(event, async (data) => {
                      const result = await identityApi.renameStaff(
                        staff.row.id,
                        data.display_name,
                        staff.etag,
                      );
                      if (!result.etag) throw new Error("Missing ETag");
                      const tag = result.etag;
                      return () => {
                        setStaff({
                          row: { ...staff.row, ...result.body.data },
                          etag: tag,
                        });
                        setRows((current) =>
                          current.map((row) =>
                            row.id === staff.row.id
                              ? { ...row, ...result.body.data }
                              : row,
                          ),
                        );
                      };
                    })
                  }
                >
                  <label className="admin-field">
                    {t("Display name", "الاسم الظاهر")}
                    <input
                      className="mt-1 block w-full rounded border px-3 py-2"
                      name="display_name"
                      defaultValue={staff.row.display_name}
                      maxLength={150}
                      required
                    />
                  </label>
                  {submit(t("Save display name", "حفظ الاسم الظاهر"))}
                </form>,
              )}
            {onIdentity &&
              session &&
              staff &&
              staff.row.status === "active" &&
              session.owner_security_access.staff_security_management &&
              panel(
                <>
                  <h3>{staff.row.display_name}</h3>
                  {staff.row.activation_pending && (
                    <>
                      {action(
                        t("Replace activation code", "إعادة إصدار رمز التفعيل"),
                        async (retain) => {
                          const key = crypto.randomUUID();
                          const execute = () =>
                            identityApi.issueActivation(
                              staff.row.id,
                              staff.etag,
                              key,
                            );
                          retain(() =>
                            identityApi.issueActivation(
                              staff.row.id,
                              staff.etag,
                              key,
                              true,
                            ),
                          );
                          const { body } = await execute();
                          return () => {
                            setStaff(undefined);
                            setSecrets(
                              body.data.activation_code
                                ? [
                                    {
                                      kind: "activation",
                                      value: body.data.activation_code,
                                    },
                                  ]
                                : [],
                            );
                          };
                        },
                      )}
                      {action(
                        t("Cancel activation code", "إلغاء رمز التفعيل"),
                        async () => {
                          await identityApi.cancelActivation(
                            staff.row.id,
                            staff.etag,
                          );
                          return () => setStaff(undefined);
                        },
                      )}
                    </>
                  )}
                  {onIdentity &&
                    session &&
                    !staff.row.activation_pending &&
                    session.owner_security_access.staff_recovery && (
                      <>
                        <form
                          onSubmit={(e) =>
                            form(e, async (_data, retain) => {
                              const key = crypto.randomUUID();
                              const execute = () =>
                                identityApi.issueRecovery(
                                  staff.row.id,
                                  staff.etag,
                                  key,
                                );
                              retain(() =>
                                identityApi.issueRecovery(
                                  staff.row.id,
                                  staff.etag,
                                  key,
                                  true,
                                ),
                              );
                              const { body } = await execute();
                              return () => {
                                setStaff(undefined);
                                setSecrets(
                                  body.data.recovery_code
                                    ? [
                                        {
                                          kind: "staff",
                                          value: body.data.recovery_code,
                                        },
                                      ]
                                    : [],
                                );
                              };
                            })
                          }
                        >
                          <label>
                            <input type="checkbox" required />{" "}
                            {t(
                              "I verified the employee's identity.",
                              "تحققت من هوية الموظف.",
                            )}
                          </label>
                          {submit(
                            t("Authorize recovery", "التصريح بالاسترداد"),
                          )}
                        </form>
                        {action(
                          t(
                            "Revoke recovery authorization",
                            "إلغاء إذن الاسترداد",
                          ),
                          async () => {
                            await identityApi.cancelRecovery(
                              staff.row.id,
                              staff.etag,
                            );
                            return () => setStaff(undefined);
                          },
                        )}
                      </>
                    )}
                  <form
                    onSubmit={(e) =>
                      form(e, async (data, retain) => {
                        const key = crypto.randomUUID();
                        const reason = data.reason;
                        const execute = () =>
                          identityApi.disable(
                            staff.row.id,
                            staff.etag,
                            reason,
                            key,
                          );
                        retain(() =>
                          identityApi.disable(
                            staff.row.id,
                            staff.etag,
                            reason,
                            key,
                            true,
                          ),
                        );
                        await execute();
                        return () => {
                          setStaff(undefined);
                          setRows([]);
                        };
                      })
                    }
                  >
                    {field("reason", t("Reason for disabling", "سبب التعطيل"))}
                    {submit(t("Disable account", "تعطيل الحساب"))}
                  </form>
                </>,
              )}
          </>
        )}
        {session && (
          <>
            {section.id === "audit" &&
              session.owner_security_access.staff_security_management &&
              panel(<AuditEventsPanel onAuthorizationFailure={refresh} />)}
            {section.id === "security-review" &&
              session.owner_security_access.security_review &&
              panel(<SecurityReviewPanel onAuthorizationFailure={refresh} />)}
            {session.stage === "active" &&
              session.mfa_verified &&
              !freshProof &&
              panel(
                <section role="status" aria-label={t("Proof", "التحقق")}>
                  <p>
                    {t(
                      "Your verification has expired, so the catalogue is read-only: saving, uploading, pricing and publishing wait until you verify again.",
                      "انتهت صلاحية التحقق، فأصبح الكتالوج للقراءة فقط: الحفظ والرفع والتسعير والنشر تنتظر حتى تتحقق مرة أخرى.",
                    )}
                  </p>
                  {action(
                    t("Verify again", "تحقق مرة أخرى"),
                    async () => {
                      const { body } = await identityApi.challenge();
                      return () =>
                        setChallenge({
                          value: body.data.challenge_id,
                          expires: body.data.expires_at,
                        });
                    },
                    false,
                  )}
                </section>,
              )}
            {section.id === "catalog-drafts" &&
              session.stage === "active" &&
              session.mfa_verified && (
                <DraftCatalog
                  id="catalog-drafts"
                  access={session.catalog_draft_access}
                  freshProof={freshProof}
                  scope={`${session.user.id}:${session.session_context}`}
                  stockRead={
                    session.purchasing_access.receiving_access?.read_operations.includes(
                      "F06-API-025",
                    ) ?? false
                  }
                  loadAvailability={availableBySku}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "orders" &&
              session.stage === "active" &&
              session.mfa_verified && (
                <OrdersPanel
                  owner={session.user.role_codes.includes("owner")}
                  pickingSeam={({ order, etag, onStarted }) => (
                    <PickingSeam
                      order={order}
                      etag={etag}
                      access={session.purchasing_access}
                      onStarted={onStarted}
                      onAuthorizationFailure={refresh}
                    />
                  )}
                  dispatchSeam={({ order, etag, onDispatched }) => (
                    <DispatchSeam
                      order={order}
                      etag={etag}
                      access={session.purchasing_access}
                      onDispatched={onDispatched}
                      onAuthorizationFailure={refresh}
                    />
                  )}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "picking" &&
              session.stage === "active" &&
              session.mfa_verified && (
                <PickingPanel
                  access={session.purchasing_access}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "shipments" &&
              session.stage === "active" &&
              session.mfa_verified && (
                <ShipmentsPanel
                  access={session.purchasing_access}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "cod-collections" &&
              session.stage === "active" &&
              session.mfa_verified && (
                <CodCollectionsPanel
                  access={session.purchasing_access}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "shipment-costs" &&
              session.stage === "active" &&
              session.mfa_verified &&
              session.purchasing_access.reporting_access && (
                <ShipmentCostsPanel
                  access={session.purchasing_access.reporting_access}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "operating-expenses" &&
              session.stage === "active" &&
              session.mfa_verified &&
              session.purchasing_access.reporting_access && (
                <OperatingExpensesPanel
                  access={session.purchasing_access.reporting_access}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "distributors" && session.stage === "active" && (
              <DistributorPanel
                access={session.purchasing_access}
                scope={`${session.user.id}:${session.session_context}`}
                onAuthorizationFailure={refresh}
              />
            )}
            {section.id === "quotes" && session.stage === "active" && (
              <DistributorQuotePanel
                access={session.purchasing_access}
                scope={`${session.user.id}:${session.session_context}`}
                onAuthorizationFailure={refresh}
              />
            )}
            {section.id === "purchase-orders" && session.stage === "active" && (
              <PurchaseOrderPanel
                access={session.purchasing_access}
                scope={`${session.user.id}:${session.session_context}`}
                onAuthorizationFailure={refresh}
              />
            )}
            {section.id === "receiving" &&
              session.stage === "active" &&
              session.purchasing_access.receiving_access && (
                <ReceivingPanel
                  access={{
                    read_operations:
                      session.purchasing_access.receiving_access
                        .read_operations,
                    write_operations:
                      session.purchasing_access.receiving_access
                        .write_operations,
                    can_release:
                      session.purchasing_access.receiving_access.can_release,
                    procurement_evidence_types:
                      session.purchasing_access.procurement_evidence_types,
                  }}
                  scope={`${session.user.id}:${session.session_context}`}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "stock-levels" &&
              session.stage === "active" &&
              session.purchasing_access.receiving_access &&
              session.purchasing_access.receiving_access.read_operations.includes(
                "F06-API-025",
              ) && (
                <StockPanel
                  access={{
                    read_operations:
                      session.purchasing_access.receiving_access
                        .read_operations,
                  }}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "counts" &&
              session.stage === "active" &&
              session.purchasing_access.count_access &&
              (session.purchasing_access.count_access.read_operations.length >
                0 ||
                session.purchasing_access.count_access.write_operations.length >
                  0) && (
                <CountsPanel
                  access={{
                    read_operations:
                      session.purchasing_access.count_access.read_operations,
                    write_operations:
                      session.purchasing_access.count_access.write_operations,
                  }}
                  scope={`${session.user.id}:${session.session_context}`}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "landed-costs" &&
              session.stage === "active" &&
              session.purchasing_access.landed_cost_access &&
              (session.purchasing_access.landed_cost_access.read_operations
                .length > 0 ||
                session.purchasing_access.landed_cost_access.write_operations
                  .length > 0) && (
                <LandedCostsPanel
                  access={{
                    read_operations:
                      session.purchasing_access.landed_cost_access
                        .read_operations,
                    write_operations:
                      session.purchasing_access.landed_cost_access
                        .write_operations,
                  }}
                  onAuthorizationFailure={refresh}
                />
              )}
            {section.id === "bundles" &&
              session.stage === "active" &&
              session.purchasing_access.bundle_access &&
              (session.purchasing_access.bundle_access.read_operations.length >
                0 ||
                session.purchasing_access.bundle_access.write_operations
                  .length > 0) && (
                <BundlesPanel
                  access={{
                    read_operations:
                      session.purchasing_access.bundle_access.read_operations,
                    write_operations:
                      session.purchasing_access.bundle_access.write_operations,
                  }}
                  onAuthorizationFailure={refresh}
                />
              )}
            {/* The owner's own settings: the words the customer reads, the places he delivers to, and the tax he
                charges. Each is its own screen. */}
            {section.id === "storefront-text" && (
              <StorefrontContentPanel
                transport={storefrontContentTransport}
                onAuthorizationFailure={refresh}
              />
            )}
            {section.id === "delivery-coverage" && (
              <DeliveryCoveragePanel onAuthorizationFailure={refresh} />
            )}
            {section.id === "tax" && (
              <TaxSettingPanel onAuthorizationFailure={refresh} />
            )}
          </>
        )}
      </fieldset>
    </section>
  );
}
