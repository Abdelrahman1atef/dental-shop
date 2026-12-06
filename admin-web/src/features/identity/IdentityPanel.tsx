import { useCallback, useEffect, useRef, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { api, ApiError } from "@/core/api/client";
import { identityApi } from "./identityApi";
import type { AdminSession, AuditEvent, Staff } from "./identityApi";

export function IdentityPanel() {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const [session, setSession] = useState<AdminSession | null>(null);
  const [mode, setMode] = useState<"login" | "activate" | "recover">("login");
  const [busy, setBusy] = useState(false);
  const [feedback, setFeedback] = useState<string>();
  const [provisioning, setProvisioning] = useState<string>();
  const [challenge, setChallenge] = useState<string>();
  const [secrets, setSecrets] = useState<string[]>([]);
  const [rows, setRows] = useState<Staff[]>([]);
  const [events, setEvents] = useState<AuditEvent[]>([]);
  const [staff, setStaff] = useState<{ row: Staff; etag: string }>();
  const epoch = useRef(0);
  const current = useRef<AbortController | null>(null);
  const pending = useRef(false);

  const clear = useCallback(() => {
    setProvisioning(undefined);
    setChallenge(undefined);
    setSecrets([]);
    setRows([]);
    setEvents([]);
    setStaff(undefined);
  }, []);

  const invalidate = useCallback(() => {
    epoch.current++;
    current.current?.abort();
  }, []);

  const refresh = useCallback(async () => {
    if (pending.current) return;
    current.current?.abort();
    const call = new AbortController();
    current.current = call;
    const expected = ++epoch.current;
    clear();
    setSession(null);
    try {
      const result = await identityApi.me(call.signal);
      if (epoch.current === expected) setSession(result.body.data);
    } catch {
      if (epoch.current === expected) setSession(null);
    }
  }, [clear]);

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
  }, [refresh, clear, invalidate]);

  type Effect = () => void;
  function run(operation: () => Promise<Effect | void>) {
    if (pending.current) return;
    pending.current = true;
    const expected = ++epoch.current;
    current.current?.abort();
    setBusy(true);
    setFeedback(undefined);
    setSecrets([]);
    void (async () => {
      try {
        const apply = await operation();
        if (epoch.current === expected) apply?.();
      } catch (error) {
        if (epoch.current !== expected) return;
        if (
          error instanceof ApiError &&
          [401, 403].includes(error.status ?? 0)
        ) {
          clear();
          setSession(null);
        }
        setFeedback(
          t(
            "Request failed. Check the details or refresh access before trying again.",
            "تعذّر إتمام الطلب. تحقّق من البيانات أو حدّث الوصول قبل المحاولة مجددًا.",
          ),
        );
      } finally {
        pending.current = false;
        setBusy(false);
      }
    })();
  }

  function form(
    event: FormEvent<HTMLFormElement>,
    action: (data: Record<string, string>) => Promise<Effect | void>,
  ) {
    event.preventDefault();
    const element = event.currentTarget;
    const data = Object.fromEntries(
      [...new FormData(element)].map(([key, value]) => [key, String(value)]),
    );
    element.reset();
    run(() => action(data));
  }

  const field = (
    name: string,
    label: string,
    kind = "text",
    autoComplete?: string,
  ) => (
    <label className="block">
      {label}
      <input
        className="ms-2 border rounded px-2 py-1"
        name={name}
        type={kind}
        required
        autoComplete={autoComplete}
      />
    </label>
  );
  const submit = (label: string) => (
    <button className="border rounded px-3 py-1" disabled={busy}>
      {label}
    </button>
  );
  const action = (label: string, perform: () => Promise<Effect | void>) => (
    <button
      type="button"
      className="border rounded px-3 py-1"
      disabled={busy}
      onClick={() => run(perform)}
    >
      {label}
    </button>
  );
  const panel = (child: ReactNode) => <div className="grid gap-3">{child}</div>;
  const password = t("Password", "كلمة المرور");
  const proof = t("Authenticator code", "رمز تطبيق المصادقة");

  return (
    <section
      className="mt-8 grid gap-5"
      aria-label={t("Admin identity", "هوية الإدارة")}
    >
      {feedback && <p role="alert">{feedback}</p>}
      <button
        type="button"
        className="justify-self-start border rounded px-3 py-1"
        disabled={busy}
        onClick={() => void refresh()}
      >
        {t("Refresh access", "تحديث الوصول")}
      </button>
      {secrets.length > 0 && (
        <div className="border rounded p-3">
          <p>
            {t(
              "Store or hand off these codes securely. They are displayed once.",
              "احفظ هذه الرموز أو سلّمها بأمان. تُعرض مرة واحدة.",
            )}
          </p>
          {secrets.map((secret) => (
            <p key={secret}>
              <code className="break-all">{secret}</code>
            </p>
          ))}
          <button type="button" onClick={() => setSecrets([])}>
            {t("Hide codes", "إخفاء الرموز")}
          </button>
        </div>
      )}
      {!session &&
        panel(
          <>
            <label>
              {t("Action", "الإجراء")}{" "}
              <select
                value={mode}
                onChange={(event) => setMode(event.target.value as typeof mode)}
                disabled={busy}
              >
                <option value="login">{t("Sign in", "تسجيل الدخول")}</option>
                <option value="activate">
                  {t("Activate staff account", "تفعيل حساب موظف")}
                </option>
                <option value="recover">
                  {t("Recover access", "استرداد الوصول")}
                </option>
              </select>
            </label>
            <form
              key={mode}
              className="grid gap-2"
              onSubmit={(e) =>
                form(e, async (data) => {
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
                })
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
                  </label>
                  {field("code", t("Recovery proof", "إثبات الاسترداد"))}
                </>
              )}
              {submit(t("Continue", "متابعة"))}
            </form>
          </>,
        )}
      {session && (
        <>
          <h2>{session.user.display_name}</h2>
          {action(t("Sign out", "تسجيل الخروج"), async () => {
            await identityApi.logout();
            return () => {
              clear();
              setSession(null);
            };
          })}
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
                    return () => setProvisioning(seed);
                  },
                )}
                {provisioning && (
                  <>
                    <p>
                      {t(
                        "Enter this setup key in your authenticator:",
                        "أدخل مفتاح الإعداد في تطبيق المصادقة:",
                      )}{" "}
                      <code>{provisioning}</code>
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
                            setSecrets(
                              [
                                body.data.recovery_code,
                                body.data.emergency_code,
                              ].filter(
                                (value): value is string => value !== null,
                              ),
                            );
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
                    return () => setChallenge(body.data.challenge_id);
                  },
                )}
                {challenge && (
                  <form
                    onSubmit={(e) =>
                      form(e, async (data) => {
                        await identityApi.verify(challenge, data.proof);
                        const { body } = await identityApi.me();
                        return () => {
                          clear();
                          setSession(body.data);
                        };
                      })
                    }
                  >
                    {field("proof", proof, "text", "one-time-code")}
                    {submit(t("Verify", "تحقّق"))}
                  </form>
                )}
              </>,
            )}
          {session.stage === "active" &&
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
                      form(e, async (data) => {
                        const { body } = await identityApi.rotate(
                          data.current_password,
                        );
                        return () =>
                          setSecrets(
                            [
                              body.data.recovery_code,
                              body.data.emergency_code,
                            ].filter(
                              (value): value is string => value !== null,
                            ),
                          );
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
          {session.owner_security_access.staff_onboarding &&
            panel(
              <>
                <form
                  onSubmit={(e) =>
                    form(e, async (data) => {
                      const { body } = await identityApi.create(data);
                      const list = await identityApi.list();
                      return () => {
                        setRows(list.body.data);
                        setSecrets(
                          body.data.activation_code
                            ? [body.data.activation_code]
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
                {action(t("List staff", "عرض الموظفين"), async () => {
                  const { body } = await identityApi.list();
                  return () => setRows(body.data);
                })}
                <ul>
                  {rows.map((row) => (
                    <li key={row.id}>
                      {action(row.display_name, async () => {
                        const result = await identityApi.detail(row.id);
                        if (!result.etag) throw new Error("Missing ETag");
                        const etag = result.etag;
                        return () => setStaff({ row: result.body.data, etag });
                      })}
                    </li>
                  ))}
                </ul>
              </>,
            )}
          {staff &&
            staff.row.status === "active" &&
            session.owner_security_access.staff_security_management &&
            panel(
              <>
                <h3>{staff.row.display_name}</h3>
                {staff.row.activation_pending && (
                  <>
                    {action(
                      t("Replace activation code", "إعادة إصدار رمز التفعيل"),
                      async () => {
                        const { body } = await identityApi.issueActivation(
                          staff.row.id,
                          staff.etag,
                        );
                        return () => {
                          setStaff(undefined);
                          setSecrets(
                            body.data.activation_code
                              ? [body.data.activation_code]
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
                {!staff.row.activation_pending &&
                  session.owner_security_access.staff_recovery && (
                    <>
                      <form
                        onSubmit={(e) =>
                          form(e, async () => {
                            const { body } = await identityApi.issueRecovery(
                              staff.row.id,
                              staff.etag,
                            );
                            return () => {
                              setStaff(undefined);
                              setSecrets(
                                body.data.recovery_code
                                  ? [body.data.recovery_code]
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
                        {submit(t("Authorize recovery", "التصريح بالاسترداد"))}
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
                    form(e, async (data) => {
                      await identityApi.disable(
                        staff.row.id,
                        staff.etag,
                        data.reason,
                      );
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
          {session.owner_security_access.staff_security_management &&
            panel(
              <>
                {action(
                  t("View identity audit", "عرض سجل تدقيق الهوية"),
                  async () => {
                    const { body } = await identityApi.audit();
                    return () => setEvents(body.data);
                  },
                )}
                <ul>
                  {events.map((event) => (
                    <li key={event.id}>
                      {event.occurred_at} {event.event_type} {event.outcome}
                    </li>
                  ))}
                </ul>
              </>,
            )}
        </>
      )}
    </section>
  );
}
