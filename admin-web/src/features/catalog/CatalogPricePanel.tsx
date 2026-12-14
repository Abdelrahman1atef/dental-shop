import { useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type Sku } from "./catalogApi";

function displayAdvisoryCost(cost: string): string {
  // The exact warning is calculated by the API. Round only the displayed number.
  const millionths = BigInt(cost.replace(".", ""));
  const pennies = ((millionths + 5000n) / 10000n).toString().padStart(3, "0");
  return `${pennies.slice(0, -2)}.${pennies.slice(-2)}`;
}

export function CatalogPricePanel({
  sku,
  etag,
  onSaved,
  freshProof = true,
}: {
  sku: Sku;
  etag: string;
  freshProof?: boolean;
  onSaved: (
    price: string,
    compareAt: string | null,
    cost: Sku["cost_basis"],
    version: number,
    tag: string,
  ) => void | Promise<void>;
}) {
  const { i18n } = useTranslation();
  // The shop's admin reads one language at a time; the pair is chosen here
  // rather than through the translation catalogue, like the rest of the screen.
  const t = (en: string, arabic: string) =>
    i18n.resolvedLanguage === "ar" ? arabic : en;
  const [price, setPrice] = useState(sku.current_price ?? "");
  const [compareAt, setCompareAt] = useState(sku.compare_at_price ?? "");
  const [basis, setBasis] = useState(sku.cost_basis);
  const [reason, setReason] = useState("");
  const [tag, setTag] = useState(etag);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [receipt, setReceipt] = useState<{
    previous: string | null;
    price: string;
  } | null>(null);
  const keyRef = useRef<{ edit: string; key: string } | null>(null);

  const keyFor = (edit: string) => {
    if (keyRef.current === null || keyRef.current.edit !== edit) {
      keyRef.current = { edit, key: crypto.randomUUID() };
    }
    return keyRef.current.key;
  };

  const money = /^(?:0|[1-9][0-9]{0,11})\.[0-9]{2}$/;
  const validPrice =
    money.test(price) && (compareAt === "" || money.test(compareAt));
  const validReason = reason.trim().length <= 200;

  const submit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!validPrice || !validReason || busy) return;
    setBusy(true);
    setMessage("");
    try {
      const result = await catalogApi.updateCatalogPrice(
        sku.id,
        {
          price,
          compare_at_price: compareAt || null,
          reason: reason.trim() || undefined,
        },
        tag,
        keyFor(JSON.stringify([sku.id, tag, price, compareAt, reason.trim()])),
      );
      setTag(result.etag ?? tag);
      setReceipt({
        previous: result.body.data.previous_price,
        price: result.body.data.price,
      });
      setBasis(result.body.data.cost_basis);
      setReason("");
      keyRef.current = null;
      await onSaved(
        result.body.data.price,
        result.body.data.compare_at_price,
        result.body.data.cost_basis,
        result.body.data.version,
        result.etag ?? tag,
      );
      setMessage(t("Price saved.", "تم حفظ السعر."));
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 412) {
        setMessage(
          t(
            "This product changed. Reload it before changing the price.",
            "تغير هذا الصنف. أعد تحميله قبل تغيير السعر.",
          ),
        );
      } else if (cause instanceof ApiError && cause.status === 403) {
        setMessage(
          t(
            "Only the owner can change a price.",
            "المالك وحده يمكنه تغيير السعر.",
          ),
        );
      } else {
        setMessage(t("The price could not be saved.", "تعذر حفظ السعر."));
      }
    } finally {
      setBusy(false);
    }
  };

  return (
    <section
      aria-label={t("Catalogue price", "سعر الكتالوج")}
      className="md:col-span-2 rounded border border-gray-300 p-3"
    >
      <h3 className="font-semibold">{t("Price", "السعر")}</h3>
      <p>
        {t("Advisory unit cost", "تكلفة الوحدة الاسترشادية")}:{" "}
        {basis?.unit_cost === null || basis === undefined ? (
          t("Unavailable", "غير متاحة")
        ) : (
          <span dir="ltr">{displayAdvisoryCost(basis.unit_cost)} EGP</span>
        )}
        {basis && (
          <>
            {" "}
            ·{" "}
            {basis.method === "sellable_batch_weighted"
              ? t(
                  "Weighted by sellable stock",
                  "متوسط مرجح بالمخزون المتاح للبيع",
                )
              : t(
                  "Cumulative approved receipt average",
                  "المتوسط التراكمي للاستلامات ذات التكلفة المعتمدة",
                )}
          </>
        )}
      </p>
      {basis?.below_cost && (
        <p role="status">
          {t(
            "The saved selling price is below the advisory cost.",
            "سعر البيع المحفوظ أقل من التكلفة الاسترشادية.",
          )}
        </p>
      )}
      {receipt !== null && (
        <p role="status">
          {t("Changed from", "تغير من")}{" "}
          <span dir="ltr">{receipt.previous ?? t("unset", "غير محدد")}</span>{" "}
          {t("to", "إلى")} <span dir="ltr">{receipt.price}</span> EGP
        </p>
      )}
      <form
        className="mt-2 grid gap-2 md:grid-cols-3"
        onSubmit={(event) => void submit(event)}
      >
        <label className="grid gap-1">
          <span>{t("New price", "السعر الجديد")}</span>
          <input
            name="price"
            inputMode="decimal"
            dir="ltr"
            value={price}
            onChange={(event) => setPrice(event.target.value)}
            className="rounded border border-gray-400 px-2 py-1"
          />
        </label>
        <label className="grid gap-1">
          <span>
            {t("Compare-at price (optional)", "السعر قبل الخصم (اختياري)")}
          </span>
          <input
            name="compare_at_price"
            inputMode="decimal"
            dir="ltr"
            value={compareAt}
            onChange={(event) => setCompareAt(event.target.value)}
            className="rounded border border-gray-400 px-2 py-1"
          />
        </label>
        <label className="grid gap-1 md:col-span-2">
          <span>{t("Reason (optional)", "السبب (اختياري)")}</span>
          <input
            name="reason"
            value={reason}
            maxLength={200}
            onChange={(event) => setReason(event.target.value)}
            className="rounded border border-gray-400 px-2 py-1"
          />
        </label>
        <p className="text-sm text-gray-700 md:col-span-2">
          {t(
            "Enter prices to two decimal places. You can add a reason for the audit log.",
            "أدخل الأسعار برقمين عشريين. يمكنك إضافة سبب لسجل التغييرات.",
          )}
        </p>
        {!freshProof && (
          // The banner that explains the disabled state sits above the catalogue, which is a screen away from
          // this form. The reason goes next to the control it disables.
          <p className="text-sm text-gray-700 md:col-span-2" role="status">
            {t(
              "Verification expired, so this price cannot be saved. Verify again to save it.",
              "انتهت صلاحية التحقق، فلا يمكن حفظ السعر. تحقق مرة أخرى لحفظه.",
            )}
          </p>
        )}
        <button
          type="submit"
          disabled={busy || !freshProof || !validPrice || !validReason}
          className="admin-button"
        >
          {t("Save price", "حفظ السعر")}
        </button>
      </form>
      {message !== "" && (
        <p role="status" className="mt-2">
          {message}
        </p>
      )}
    </section>
  );
}
