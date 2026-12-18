import { useState, useEffect, useRef } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { SupplierError } from "@/core/api/client";
import { catalog, product, type History, type Product } from "./api";

const labels = {
  sku_code: ["Item code", "كود الصنف"],
  brand: ["Brand", "العلامة التجارية"],
  name_ar: ["Arabic name", "الاسم بالعربية"],
  name_en: ["English name", "الاسم بالإنجليزية"],
  pack_variant: ["Pack or size", "العبوة أو المقاس"],
};
const statuses = {
  pending: ["In review", "قيد المراجعة"],
  accepted: ["Accepted as draft", "تم القبول كمسودة"],
  declined: ["Declined", "مرفوض"],
};
export function Workspace({
  ar,
  access,
  onInvalid,
}: {
  ar: boolean;
  access: string;
  onInvalid: () => void;
}) {
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const [history, setHistory] = useState<History>();
  const [page, setPage] = useState(1);
  const [refresh, setRefresh] = useState(0);
  const [failed, setFailed] = useState(false);
  const [open, setOpen] = useState(false);
  const [message, setMessage] = useState<
    "saved" | "unknown" | "invalid" | "limited"
  >();
  const intent = useRef<{ body: Product; key: string } | null>(null);
  const active = useRef(true);
  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
    };
  }, []);
  const pending = useRef(false);
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
    reset,
  } = useForm<Product>({ resolver: zodResolver(product) });
  const invalid = useRef(onInvalid);
  useEffect(() => {
    invalid.current = onInvalid;
  }, [onInvalid]);
  useEffect(() => {
    const controller = new AbortController();
    catalog
      .history(access, page, controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) {
          setHistory(data);
          setFailed(false);
        }
      })
      .catch((error) => {
        if (controller.signal.aborted) return;
        if (error instanceof SupplierError && error.status === 401)
          invalid.current();
        else setFailed(true);
      });
    return () => controller.abort();
  }, [access, page, refresh]);
  function reload(next: number) {
    setFailed(false);
    setHistory(undefined);
    setPage(next);
    setRefresh((x) => x + 1);
  }
  async function submit(body: Product) {
    if (pending.current) return;
    pending.current = true;
    intent.current ??= { body, key: crypto.randomUUID() };
    try {
      await catalog.submit(access, intent.current.body, intent.current.key);
      if (!active.current) return;
      intent.current = null;
      setMessage("saved");
      reset();
      setOpen(false);
      reload(1);
    } catch (error) {
      if (!active.current) return;
      if (error instanceof SupplierError && error.status === 401) {
        onInvalid();
        return;
      }
      if (error instanceof SupplierError && error.status === 422) {
        intent.current = null;
        setMessage("invalid");
      } else
        setMessage(
          error instanceof SupplierError && error.status === 429
            ? "limited"
            : "unknown",
        );
    } finally {
      pending.current = false;
    }
  }
  return (
    <section>
      <div className="heading">
        <h1>{t("Your products", "منتجاتك")}</h1>
        {!open && history && (
          <button
            className="btn btn-primary btn-lg"
            onClick={() => {
              setMessage(undefined);
              setOpen(true);
            }}
          >
            {t("Add product", "إضافة منتج")}
          </button>
        )}
      </div>
      {message === "saved" && (
        <p role="status">{t("Sent for review.", "أُرسل للمراجعة.")}</p>
      )}
      {open && (
        <form className="editor" onSubmit={handleSubmit(submit)}>
          <h2>{t("New product", "منتج جديد")}</h2>
          {(Object.keys(labels) as (keyof Product)[]).map((name) => (
            <label key={name}>
              {labels[name][ar ? 1 : 0]}
              <input
                className="input"
                {...register(name)}
                dir={
                  name === "name_ar"
                    ? "rtl"
                    : name === "name_en" || name === "sku_code"
                      ? "ltr"
                      : "auto"
                }
                readOnly={isSubmitting || !!intent.current}
                aria-invalid={!!errors[name]}
              />
              {errors[name] && (
                <small role="alert">
                  {t("Enter a valid value up to", "أدخل قيمة صحيحة حتى")}{" "}
                  {product.shape[name].maxLength} {t("characters", "حرفًا")}
                </small>
              )}
            </label>
          ))}
          <div className="controls">
            <button disabled={isSubmitting} className="btn btn-primary">
              {isSubmitting
                ? t("Sending…", "جارٍ الإرسال…")
                : intent.current
                  ? t("Retry submission", "إعادة الإرسال")
                  : t("Send for review", "إرسال للمراجعة")}
            </button>
            {!intent.current && (
              <button
                type="button"
                className="btn btn-secondary"
                disabled={isSubmitting}
                onClick={() => {
                  reset();
                  setOpen(false);
                }}
              >
                {t("Cancel", "إلغاء")}
              </button>
            )}
          </div>
          {message && (
            <p role="alert">
              {message === "invalid"
                ? t("Check the product details.", "تحقق من بيانات المنتج.")
                : message === "limited"
                  ? t(
                      "Wait a minute before retrying.",
                      "انتظر دقيقة قبل إعادة المحاولة.",
                    )
                  : t(
                      "Submission unconfirmed. Retry the same request.",
                      "لم يتأكد الإرسال. أعد المحاولة بنفس البيانات.",
                    )}
            </p>
          )}
        </form>
      )}
      <div className="history">
        <div className="heading">
          <h2>{t("Submissions", "الطلبات")}</h2>
          <button
            className="btn btn-secondary"
            disabled={!failed && !history}
            onClick={() => reload(page)}
          >
            {t("Refresh", "تحديث")}
          </button>
        </div>
        {failed ? (
          <p role="alert">
            {t(
              "Could not load products. Select Refresh to try again.",
              "تعذر تحميل المنتجات. اضغط على تحديث للمحاولة مجددًا.",
            )}
          </p>
        ) : !history ? (
          <p role="status">{t("Loading…", "جارٍ التحميل…")}</p>
        ) : (
          <>
            {history.data.length === 0 && (
              <p>
                {t(
                  "Add your first product to send it to the shop.",
                  "أضف أول منتج لإرساله إلى المتجر.",
                )}
              </p>
            )}
            {history.data.map((row) => (
              <article key={row.id}>
                <div>
                  <strong dir="auto">{ar ? row.name_ar : row.name_en}</strong>
                  <div>
                    <bdi>{row.brand}</bdi> · <bdi>{row.pack_variant}</bdi>
                  </div>
                </div>
                <bdi>{row.sku_code}</bdi>
                <span data-state={row.status}>
                  {statuses[row.status][ar ? 1 : 0]}
                </span>
              </article>
            ))}
            {history.pagination.last_page > 1 && (
              <div className="controls">
                <button
                  className="btn btn-secondary"
                  disabled={page === 1}
                  onClick={() => reload(page - 1)}
                >
                  {t("Previous", "السابق")}
                </button>
                {page}
                <button
                  className="btn btn-secondary"
                  disabled={!history.pagination.has_more}
                  onClick={() => reload(page + 1)}
                >
                  {t("Next", "التالي")}
                </button>
              </div>
            )}
          </>
        )}
      </div>
    </section>
  );
}
