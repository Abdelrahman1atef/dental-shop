import { useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type Sku } from "./catalogApi";

/**
 * F14-API-043, the seeded price edit.
 *
 * Owner-only, audited and under the SKU's own ETag, so the panel reuses the tag
 * the row was read with instead of asking for a second identifier. The reason is
 * required by the contract: a price change with no reason is not something the
 * audit can explain later.
 *
 * The idempotency key is held against the edit it was minted for, so a retry
 * after a lost response is the same request rather than a second price change.
 */
export function SeedPricePanel({
  sku,
  etag,
  onSaved,
}: {
  sku: Sku;
  etag: string;
  onSaved: () => void | Promise<void>;
}) {
  const { i18n } = useTranslation();
  // The shop's admin reads one language at a time; the pair is chosen here
  // rather than through the translation catalogue, like the rest of the screen.
  const t = (en: string, arabic: string) =>
    i18n.resolvedLanguage === "ar" ? arabic : en;
  const [price, setPrice] = useState(sku.current_price ?? "");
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

  const validPrice = /^(?:0|[1-9][0-9]{0,11})\.[0-9]{2}$/.test(price);
  const validReason = reason.trim() !== "" && reason.trim().length <= 200;

  const submit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!validPrice || !validReason || busy) return;
    setBusy(true);
    setMessage("");
    try {
      const result = await catalogApi.updateSeedPrice(
        { sku_id: sku.id, price, reason: reason.trim() },
        tag,
        keyFor(`${sku.id}:${tag}:${price}:${reason.trim()}`),
      );
      setTag(result.etag ?? tag);
      setReceipt({
        previous: result.body.data.previous_price,
        price: result.body.data.price,
      });
      setReason("");
      keyRef.current = null;
      await onSaved();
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
      aria-label={t("Seeded price", "سعر مبدئي")}
      className="md:col-span-2 rounded border border-gray-300 p-3"
    >
      <h3 className="font-semibold">{t("Price", "السعر")}</h3>
      <p>
        {t("Current", "الحالي")}:{" "}
        <span dir="ltr">{sku.current_price ?? t("Unset", "غير محدد")}</span> EGP
      </p>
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
        <label className="grid gap-1 md:col-span-2">
          <span>{t("Reason", "السبب")}</span>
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
            "A price needs two decimals and a reason; both are recorded.",
            "السعر يحتاج رقمين عشريين وسببًا؛ كلاهما يُسجل.",
          )}
        </p>
        <button
          type="submit"
          disabled={busy || !validPrice || !validReason}
          className="rounded bg-blue-700 px-3 py-2 text-white disabled:opacity-50"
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
