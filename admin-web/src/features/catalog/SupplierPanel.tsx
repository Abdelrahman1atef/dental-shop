import { failureSentence } from "@/core/api/failureSentence";
import { useEffect, useState, useRef } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ApiError } from "@/core/api/client";
import { supplierApi, type Submission } from "./supplierApi";

export function SupplierPanel({
  scope,
  ar,
  fresh,
  review,
  denied,
}: {
  scope: string;
  ar: boolean;
  fresh: boolean;
  review: (row: Submission) => void;
  denied: (error: ApiError) => void;
}) {
  const tr = (en: string, arabic: string) => (ar ? arabic : en);
  const [mode, setMode] = useState<"inbox" | "accounts">("inbox");
  const [page, setPage] = useState(1);
  const [secret, setSecret] = useState("");
  const pending = useRef<{ key: string; name: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  const [confirmId, setConfirmId] = useState("");
  const client = useQueryClient();
  const prefix = ["catalog", scope, "suppliers"];
  const inbox = useQuery({
    queryKey: [...prefix, "inbox", page],
    queryFn: ({ signal }) => supplierApi.inbox(page, signal),
    enabled: mode === "inbox",
    retry: false,
    gcTime: 0,
  });
  const accounts = useQuery({
    queryKey: [...prefix, "accounts", page],
    queryFn: ({ signal }) => supplierApi.accounts(page, signal),
    enabled: mode === "accounts",
    retry: false,
    gcTime: 0,
  });
  const current = mode === "accounts" ? accounts : inbox;
  useEffect(() => {
    const failure = current.error;
    if (
      failure instanceof ApiError &&
      [401, 403].includes(failure.status ?? 0)
    ) {
      setSecret("");
      denied(failure);
    }
  }, [current.error, denied]);
  const pages = current.data?.body.pagination;
  async function run(action: () => Promise<unknown>) {
    if (busy || !fresh) return;
    setBusy(true);
    setError(false);
    try {
      await action();
      setConfirmId("");
      await client.invalidateQueries({ queryKey: prefix });
    } catch (e) {
      setError(true);
      if (e instanceof ApiError && [401, 403].includes(e.status ?? 0)) {
        setSecret("");
        denied(e);
      }
    } finally {
      setBusy(false);
    }
  }
  return (
    <section
      className="admin-card space-y-4"
      aria-label={tr("Suppliers", "الموردون")}
    >
      <div className="admin-actions">
        {(["inbox", "accounts"] as const).map((item) => (
          <button
            key={item}
            className="admin-button-secondary aria-pressed:underline"
            aria-pressed={item === mode}
            disabled={busy}
            onClick={() => {
              setPage(1);
              setConfirmId("");
              setMode(item);
              setSecret("");
              setError(false);
            }}
          >
            {item === "accounts"
              ? tr("Supplier accounts", "حسابات الموردين")
              : tr("Product submissions", "طلبات المنتجات")}
          </button>
        ))}
      </div>
      {!fresh && (
        <p>
          {tr(
            "Verify your identity to make changes.",
            "أكّد هويتك لإجراء تغييرات.",
          )}
        </p>
      )}
      {mode === "accounts" && (
        <form
          className="admin-actions"
          onSubmit={(e) => {
            e.preventDefault();
            const form = e.currentTarget;
            const name = String(new FormData(form).get("name")).trim();
            if (!name) return;
            void run(async () => {
              if (pending.current?.name !== name)
                pending.current = { name, key: supplierApi.generate() };
              const key = pending.current.key;
              await supplierApi.issue(name, key);
              pending.current = null;
              setSecret(key);
              form.reset();
              setPage(1);
            });
          }}
        >
          <label>
            {tr("Supplier name", "اسم المورد")}
            <input required name="name" maxLength={120} readOnly={busy} />
          </label>
          <button
            disabled={busy || !fresh || !!secret}
            className="admin-button"
          >
            {tr("Create account", "إنشاء حساب")}
          </button>
        </form>
      )}
      {secret && fresh && (
        <div className="admin-notice" role="status">
          <p>
            {tr(
              "Share this key privately with the supplier. It is shown only once.",
              "شارك هذا المفتاح مع المورد بشكل آمن. يظهر مرة واحدة فقط.",
            )}
          </p>
          <code className="break-all" dir="ltr">
            {secret}
          </code>
          <button
            className="admin-button-secondary"
            onClick={() => setSecret("")}
          >
            {tr("Hide key", "إخفاء المفتاح")}
          </button>
        </div>
      )}
      {error && (
        <p role="alert">
          {tr(
            "Could not confirm the change. Check the list before retrying.",
            "تعذر تأكيد التغيير. راجع القائمة قبل المحاولة مجددًا.",
          )}
        </p>
      )}
      {current.isError ? (
        <button
          className="admin-button-secondary"
          onClick={() => void current.refetch()}
        >
          {failureSentence(
            current.error,
            tr,
            "Could not load. Retry",
            "تعذر التحميل. إعادة المحاولة",
          )}
        </button>
      ) : current.isPending ? (
        <p role="status">{tr("Loading…", "جارٍ التحميل…")}</p>
      ) : (
        <>
          {!current.data.body.data.length && (
            <p>
              {mode === "inbox"
                ? tr(
                    "No products awaiting review.",
                    "لا توجد منتجات بانتظار المراجعة.",
                  )
                : tr(
                    "Create the first supplier account above.",
                    "أنشئ أول حساب مورد من الأعلى.",
                  )}
            </p>
          )}
          {current.data.body.data.map((row) => {
            const product = "supplier" in row;
            return (
              <article
                key={row.id}
                className="flex flex-wrap items-center justify-between gap-3 border-t py-4"
              >
                <div className="min-w-0 break-words">
                  {product ? (
                    <>
                      <strong>{ar ? row.name_ar : row.name_en}</strong>
                      <p>
                        <bdi>{row.supplier}</bdi> · <bdi>{row.brand}</bdi> ·{" "}
                        <bdi>{row.sku_code}</bdi> ·{" "}
                        <bdi>{row.pack_variant}</bdi>
                      </p>
                    </>
                  ) : (
                    <strong>
                      {row.name} #{row.id}
                    </strong>
                  )}
                </div>
                <div className="admin-actions">
                  {product && (
                    <button
                      className="admin-button"
                      disabled={busy}
                      onClick={() => review(row)}
                    >
                      {tr("Review product", "مراجعة المنتج")}
                    </button>
                  )}
                  {!product && !row.active ? (
                    <span>{tr("Revoked", "ملغى")}</span>
                  ) : confirmId === row.id ? (
                    <>
                      <button
                        className="admin-button"
                        disabled={busy || !fresh}
                        onClick={() =>
                          void run(() =>
                            product
                              ? supplierApi.decline(row.id)
                              : supplierApi.revoke(row.id),
                          )
                        }
                      >
                        {product
                          ? tr("Confirm decline", "تأكيد الرفض")
                          : tr("Confirm revocation", "تأكيد الإلغاء")}
                      </button>
                      <button
                        className="admin-button-secondary"
                        onClick={() => setConfirmId("")}
                      >
                        {tr("Cancel", "إلغاء")}
                      </button>
                    </>
                  ) : (
                    <button
                      className="admin-button-secondary"
                      disabled={busy || !fresh}
                      onClick={() => setConfirmId(row.id)}
                    >
                      {product
                        ? tr("Decline", "رفض")
                        : tr("Revoke access", "إلغاء الوصول")}
                    </button>
                  )}
                </div>
              </article>
            );
          })}
        </>
      )}
      <div className="admin-actions">
        <button
          className="admin-button-secondary"
          disabled={busy || current.isFetching}
          onClick={() => void current.refetch()}
        >
          {tr("Refresh", "تحديث")}
        </button>
        {page > 1 && (
          <button
            className="admin-button-secondary"
            onClick={() => setPage(page - 1)}
          >
            {tr("Previous", "السابق")}
          </button>
        )}
        {pages?.has_more && (
          <button
            className="admin-button-secondary"
            onClick={() => setPage(page + 1)}
          >
            {tr("Next", "التالي")}
          </button>
        )}
      </div>
    </section>
  );
}
