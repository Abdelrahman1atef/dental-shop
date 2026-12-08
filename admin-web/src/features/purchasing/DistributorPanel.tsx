import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { distributorApi, type Distributor } from "./distributorApi";

type Access = { read_operations: string[]; write_operations: string[] };

export function DistributorPanel({
  access,
  scope,
}: {
  access: Access;
  scope: string;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const canList = access.read_operations.includes("F07-API-001");
  const canCreate = access.write_operations.includes("F07-API-003");
  const canEdit = access.write_operations.includes("F07-API-004");
  const [rows, setRows] = useState<Distributor[]>([]);
  const [selected, setSelected] = useState<{
    value: Distributor;
    etag: string;
  }>();
  const [feedback, setFeedback] = useState("");
  const [busy, setBusy] = useState(false);
  const createIntent = useRef<
    | {
        key: string;
        body: { legal_name: string; contact_details: string | null };
      }
    | undefined
  >(undefined);
  const [intentPending, setIntentPending] = useState(false);
  const epoch = useRef(0);
  const current = useRef<AbortController | null>(null);
  const scopeRef = useRef(scope);
  scopeRef.current = scope;

  async function load() {
    if (!canList) return;
    current.current?.abort();
    const call = new AbortController();
    current.current = call;
    const expected = ++epoch.current;
    setBusy(true);
    setFeedback("");
    try {
      const result = await distributorApi.list(call.signal);
      if (epoch.current !== expected) return;
      setRows(result.body.data);
    } catch {
      if (epoch.current === expected) {
        setFeedback(
          t(
            "Could not load distributor records.",
            "تعذر تحميل سجلات الموزعين.",
          ),
        );
      }
    } finally {
      if (epoch.current === expected) setBusy(false);
    }
  }

  useEffect(() => {
    epoch.current += 1;
    current.current?.abort();
    current.current = null;
    setRows([]);
    setSelected(undefined);
    createIntent.current = undefined;
    setIntentPending(false);
    setBusy(false);
    if (canList) void load();
    return () => {
      epoch.current += 1;
      current.current?.abort();
      current.current = null;
    };
    // Access changes follow the freshly validated /admin/me session.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [canList, access.read_operations.join(","), scope]);

  async function detail(id: string) {
    current.current?.abort();
    const call = new AbortController();
    current.current = call;
    const expected = ++epoch.current;
    setBusy(true);
    setFeedback("");
    try {
      const result = await distributorApi.detail(id, call.signal);
      if (epoch.current !== expected) return;
      if (!result.etag) throw new Error("Missing ETag");
      setSelected({ value: result.body.data, etag: result.etag });
    } catch (error) {
      if (epoch.current !== expected) return;
      setFeedback(
        error instanceof ApiError && error.status === 412
          ? t(
              "This record changed. Refresh the list.",
              "تغير السجل. حدّث القائمة.",
            )
          : t("Could not open this record.", "تعذر فتح هذا السجل."),
      );
    } finally {
      if (epoch.current === expected) setBusy(false);
    }
  }

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy) return;
    const form = event.currentTarget;
    const values = new FormData(form);
    const legal_name = String(values.get("legal_name") ?? "");
    const rawContact = String(values.get("contact_details") ?? "");
    const contact_details = rawContact === "" ? null : rawContact;
    const body = { legal_name, contact_details };
    const requestScope = scopeRef.current;
    if (
      createIntent.current &&
      JSON.stringify(createIntent.current.body) !== JSON.stringify(body)
    ) {
      setFeedback(
        t(
          "Retry the pending request unchanged first.",
          "أعد محاولة الطلب المعلّق دون تغيير البيانات أولًا.",
        ),
      );
      return;
    }
    setBusy(true);
    setFeedback("");
    try {
      if (selected && canEdit) {
        const result = await distributorApi.update(
          selected.value.id,
          selected.etag,
          { legal_name, contact_details },
        );
        if (scopeRef.current !== requestScope) return;
        const refreshed = await distributorApi.detail(result.body.data.id);
        if (scopeRef.current !== requestScope) return;
        if (!refreshed.etag) throw new Error("Missing ETag");
        setSelected({ value: refreshed.body.data, etag: refreshed.etag });
      } else if (!selected && canCreate) {
        const intent = createIntent.current ?? {
          key: crypto.randomUUID(),
          body,
        };
        createIntent.current = intent;
        await distributorApi.create(intent.body, intent.key);
        if (scopeRef.current !== requestScope) return;
        createIntent.current = undefined;
        setIntentPending(false);
        form.reset();
        setFeedback(t("Distributor record created.", "تم إنشاء سجل الموزع."));
      }
      await load();
    } catch (error) {
      if (scopeRef.current !== requestScope) return;
      const uncertain =
        error instanceof ApiError &&
        (["network", "timeout", "cancelled"].includes(error.kind) ||
          (error.status ?? 0) >= 500);
      if (createIntent.current && uncertain) {
        setIntentPending(true);
      } else if (createIntent.current) {
        createIntent.current = undefined;
        setIntentPending(false);
      }
      setFeedback(
        error instanceof ApiError && error.status === 412
          ? t(
              "This record changed. Reopen it before editing.",
              "تغير السجل. أعد فتحه قبل التعديل.",
            )
          : uncertain
            ? t(
                "The result is unknown. Retry the unchanged request to resolve its original receipt.",
                "نتيجة الطلب غير معروفة. أعد المحاولة بالبيانات نفسها للتحقق من الإيصال الأصلي.",
              )
            : t(
                "The request did not complete. Your entered values are preserved.",
                "لم يكتمل الطلب. بقيت القيم المدخلة محفوظة.",
              ),
      );
    } finally {
      setBusy(false);
    }
  }

  if (!canList && !canCreate && !canEdit) return null;
  return (
    <section
      id="distributors"
      className="admin-card mt-6"
      aria-labelledby="distributors-title"
    >
      <h2 id="distributors-title" className="text-xl font-semibold">
        {t("Distributor records", "سجلات الموزعين")}
      </h2>
      <nav aria-label={t("Purchasing navigation", "تنقل المشتريات")}>
        <a href="#distributors">{t("Distributor records", "سجلات الموزعين")}</a>
      </nav>
      {feedback && (
        <p role="status" className="admin-notice">
          {feedback}
        </p>
      )}
      {canList && (
        <>
          <button
            type="button"
            className="admin-button-secondary"
            disabled={busy || intentPending}
            onClick={() => void load()}
          >
            {t("Refresh list", "تحديث القائمة")}
          </button>
          {rows.length === 0 ? (
            <p>
              {busy
                ? t("Loading…", "جارٍ التحميل…")
                : t("No distributor records yet.", "لا توجد سجلات موزعين بعد.")}
            </p>
          ) : (
            <ul aria-label={t("Distributors", "الموزعون")}>
              {rows.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    className="admin-button-secondary"
                    disabled={busy || intentPending}
                    onClick={() => void detail(row.id)}
                  >
                    {row.legal_name} — {row.status}
                  </button>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
      {(canCreate || (canEdit && selected)) && (
        <form
          key={selected?.value.id ?? "new-distributor"}
          className="mt-4 grid gap-4"
          onSubmit={(event) => void submit(event)}
        >
          <label className="admin-field">
            {t("Legal name", "الاسم القانوني")}
            <input
              name="legal_name"
              required
              maxLength={255}
              readOnly={intentPending}
              defaultValue={selected?.value.legal_name ?? ""}
              className="mt-1 block w-full rounded border border-slate-400 bg-white px-3 py-2"
            />
          </label>
          <label className="admin-field">
            {t("Contact details", "بيانات التواصل")}
            <textarea
              name="contact_details"
              maxLength={255}
              readOnly={intentPending}
              defaultValue={selected?.value.contact_details ?? ""}
              className="mt-1 block w-full rounded border border-slate-400 bg-white px-3 py-2"
            />
          </label>
          <button className="admin-button" disabled={busy}>
            {intentPending
              ? t("Retry original request", "إعادة الطلب الأصلي")
              : selected
                ? t("Save facts", "حفظ البيانات")
                : t("Create pending record", "إنشاء سجل قيد المراجعة")}
          </button>
        </form>
      )}
    </section>
  );
}
