import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { commandRefusalFor, refusalFor } from "@/core/api/readRefusal";
import { settingsApi, type PaymentOption } from "./settingsApi";

/**
 * The storefront's words, edited from here: hero, trust strip, top bar, footer.
 *
 * The shape is F14-API-041/042's. The read answers the stored value with nulls where
 * nothing is stored, so an empty field never looks saved; the write carries only the
 * blocks that changed under the ETag the read returned, and an explicit null clears a
 * field back to the shop's built-in default. An empty field is not an error here,
 * because an empty hero is a state the shop cannot be in: the default fills it.
 */
export type TrustItem = { id: string; title: string; subtitle: string };

/** One SKU he picked for the manual row, with the state the shop will find it in. */
export type PopularSku = {
  /** Null only for a SKU that has since been deleted: the entry keeps its place. */
  sku_public_id: string | null;
  sku_code: string;
  name_ar: string;
  name_en: string;
  state: "available" | "sold_out" | "unpublished" | "missing";
};

export type PopularSetting = {
  mode: "auto" | "manual";
  skus: PopularSku[];
};

export type StorefrontContent = {
  hero: { title: string; subtitle: string; cta_label: string };
  trust: TrustItem[];
  topbar: { phone: string; hours: string; notice: string };
  footer: { note: string; address: string };
  /** The words the customer reads before paying, and the ways they can pay. */
  refundPolicy: string;
  paymentOptions: PaymentOption[];
  /** Where the "most ordered" row gets its products from. Shop-wide, not per locale. */
  popular: PopularSetting;
};

export type StoredContent = {
  hero: {
    title: string | null;
    subtitle: string | null;
    cta_label: string | null;
  };
  /** Absent when the list was not edited: the server keeps the rows it holds. */
  trust?: { title: string; subtitle: string }[];
  topbar: { phone: string | null; hours: string | null; notice: string | null };
  footer: { note: string | null; address: string | null };
};

export type Locale = "ar" | "en";

export type ContentRead = { data: StorefrontContent; etag: string };

/** What the panel sends: the blocks it changed, and the locale they belong to. */
export type ContentWrite = { content: StoredContent; locale: Locale };

export type ContentTransport = {
  load: (locale: Locale) => Promise<ContentRead>;
  save: (body: ContentWrite, etag: string) => Promise<ContentRead>;
  /** The refund policy is its own PATCH variant, under the same document ETag. */
  saveRefundPolicy: (
    refundPolicy: string,
    etag: string,
  ) => Promise<ContentRead>;
  /** So is a payment option: one option per save, addressed by its code. */
  savePaymentOption: (
    option: PaymentOption,
    etag: string,
  ) => Promise<ContentRead>;
  /** The popular row's mode and picked order, shop-wide and under the same ETag. */
  savePopular: (popular: PopularSetting, etag: string) => Promise<ContentRead>;
  /** Finds one SKU by its code, so he picks by the code on the box. */
  findSku: (code: string) => Promise<PopularSku | null>;
};

/** The ceilings F14-API-042 enforces, so the panel refuses what the server would. */
export const LIMITS = {
  heroTitle: 120,
  heroSubtitle: 300,
  heroCta: 40,
  phone: 30,
  hours: 80,
  notice: 160,
  footerNote: 300,
  footerAddress: 300,
  trustItems: 6,
  trustTitle: 120,
  trustSubtitle: 300,
  refundPolicy: 8000,
} as const;

export const emptyContent: StorefrontContent = {
  hero: { title: "", subtitle: "", cta_label: "" },
  trust: [],
  topbar: { phone: "", hours: "", notice: "" },
  footer: { note: "", address: "" },
  refundPolicy: "",
  paymentOptions: [],
  popular: { mode: "auto", skus: [] },
};

const tooLong = (value: string, limit: number) => value.trim().length > limit;

/**
 * What the panel refuses before the request goes out.
 *
 * Only the two things the server refuses that he can cause by typing: a field past
 * its ceiling, and markup. Both messages name the field and the limit, because a
 * screen that answers "invalid" to a character he cannot see is the thing that stops
 * him using it. A blank field is not refused: it clears back to the default.
 */
export function contentProblems(
  content: StorefrontContent,
  ar: boolean,
): string[] {
  const say = (en: string, arabic: string) => (ar ? arabic : en);
  const problems: string[] = [];

  const check = (
    value: string,
    limit: number,
    label: string,
    arabic: string,
  ) => {
    if (tooLong(value, limit)) {
      problems.push(
        say(
          `${label} is longer than ${limit} characters.`,
          `${arabic} أطول من ${limit} حرفًا.`,
        ),
      );
    }
    if (value.includes("<") || value.includes(">")) {
      problems.push(
        say(
          `${label} contains < or >, which the shop refuses.`,
          `${arabic} يحتوي على < أو >، والمتجر يرفضهما.`,
        ),
      );
    }
  };

  check(content.hero.title, LIMITS.heroTitle, "The hero title", "عنوان الهيرو");
  check(
    content.hero.subtitle,
    LIMITS.heroSubtitle,
    "The hero subtitle",
    "عنوان الهيرو الفرعي",
  );
  check(
    content.hero.cta_label,
    LIMITS.heroCta,
    "The hero button label",
    "نص زر الهيرو",
  );

  if (content.trust.length > LIMITS.trustItems) {
    problems.push(
      say(
        `The trust strip holds ${LIMITS.trustItems} items at most.`,
        `شريط الثقة يحمل ${LIMITS.trustItems} عناصر على الأكثر.`,
      ),
    );
  }
  content.trust.forEach((item, index) => {
    // The server refuses a row missing either half before it writes anything, so
    // the panel refuses it here rather than letting a save come back 422.
    if (item.title.trim() === "") {
      problems.push(
        say(
          `Trust item ${index + 1} needs a title.`,
          `العنصر ${index + 1} في شريط الثقة يحتاج عنوانًا.`,
        ),
      );
    }
    if (item.subtitle.trim() === "") {
      problems.push(
        say(
          `Trust item ${index + 1} needs a subtitle.`,
          `العنصر ${index + 1} في شريط الثقة يحتاج عنوانًا فرعيًا.`,
        ),
      );
    }
    check(
      item.title,
      LIMITS.trustTitle,
      `Trust item ${index + 1}'s title`,
      `عنوان العنصر ${index + 1} في شريط الثقة`,
    );
    check(
      item.subtitle,
      LIMITS.trustSubtitle,
      `Trust item ${index + 1}'s subtitle`,
      `العنوان الفرعي للعنصر ${index + 1}`,
    );
  });

  check(content.topbar.phone, LIMITS.phone, "The phone line", "سطر الهاتف");
  check(content.topbar.hours, LIMITS.hours, "The working hours", "ساعات العمل");
  check(content.topbar.notice, LIMITS.notice, "The notice line", "سطر التنبيه");
  check(content.footer.address, LIMITS.footerAddress, "The address", "العنوان");
  check(
    content.footer.note,
    LIMITS.footerNote,
    "The footer note",
    "ملاحظة التذييل",
  );
  check(
    content.refundPolicy,
    LIMITS.refundPolicy,
    "The refund policy",
    "سياسة الاسترداد",
  );

  return problems;
}

/**
 * A stale ETag comes back as 412 VERSION_CONFLICT, not 409: these endpoints write no
 * idempotency record, so 409 never reaches them. Saying so is the only way the next
 * attempt can work, because the tag in state is still stale.
 */
function conflict(
  failure: unknown,
  t: (en: string, ar: string) => string,
  what: string,
) {
  if (failure instanceof ApiError && failure.status === 412) {
    return t(
      `Someone else changed this ${what}. Reload the page before saving again.`,
      "غيّر شخص آخر هذه البيانات. أعد تحميل الصفحة قبل الحفظ مرة أخرى.",
    );
  }
  if (failure instanceof ApiError && failure.status === 422) {
    return t(
      "The server refused this change. Check the fields and try again.",
      "رفض الخادم هذا التغيير. راجع الحقول وحاول مرة أخرى.",
    );
  }

  return t(`Could not save the ${what}.`, "تعذر الحفظ.");
}

/** A blank field is sent as null, which is how the contract clears back to the default. */
const orNull = (value: string) => (value.trim() === "" ? null : value.trim());

export function toStored(
  content: StorefrontContent,
  options: { trustTouched: boolean },
): StoredContent {
  return {
    hero: {
      title: orNull(content.hero.title),
      subtitle: orNull(content.hero.subtitle),
      cta_label: orNull(content.hero.cta_label),
    },
    // Left out entirely when he never touched it. Sending it back would write the
    // built-in rows as his own the first time he saves the hero, and the shop would
    // stop reading the defaults from then on.
    ...(options.trustTouched
      ? {
          trust: content.trust.map((item) => ({
            title: item.title.trim(),
            subtitle: item.subtitle.trim(),
          })),
        }
      : {}),
    topbar: {
      phone: orNull(content.topbar.phone),
      hours: orNull(content.topbar.hours),
      notice: orNull(content.topbar.notice),
    },
    footer: {
      note: orNull(content.footer.note),
      address: orNull(content.footer.address),
    },
  };
}

export function StorefrontContentPanel({
  transport,
  locale = "ar",
  onAuthorizationFailure,
}: {
  transport: ContentTransport;
  locale?: Locale;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );

  const [draft, setDraft] = useState<StorefrontContent | null>(null);
  const [etag, setEtag] = useState("");
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [skuCode, setSkuCode] = useState("");
  const ids = useRef<string[]>([]);
  // Whether the strip was edited in this session: the difference between "his list"
  // and "the defaults we showed him".
  const trustTouched = useRef(false);

  const load = useCallback(async () => {
    setError(null);
    try {
      const result = await transport.load(locale);
      ids.current = result.data.trust.map(() => crypto.randomUUID());
      trustTouched.current = false;
      setDraft(result.data);
      setEtag(result.etag);
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = refusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      setError(
        failureSentence(
          failure,
          t,
          "Could not load the storefront content.",
          "تعذر تحميل محتوى المتجر.",
        ),
      );
    }
  }, [locale, onAuthorizationFailure, t, transport]);

  useEffect(() => {
    void load();
  }, [load]);

  const problems = draft === null ? [] : contentProblems(draft, ar);
  // No ETag means no lawful write: the endpoint requires the tag the read returned
  // (428 without it), so the save stays shut and the panel says why.
  const canSave =
    draft !== null && problems.length === 0 && etag !== "" && !busy;

  const edit = (change: (current: StorefrontContent) => StorefrontContent) => {
    setDraft((current) => (current === null ? current : change(current)));
    setStatus(null);
  };

  const moveTrust = (index: number, by: number) => {
    trustTouched.current = true;
    edit((current) => {
      const next = [...current.trust];
      const target = index + by;
      if (target < 0 || target >= next.length) return current;
      const moved = ids.current[index];
      ids.current[index] = ids.current[target];
      ids.current[target] = moved;
      [next[index], next[target]] = [next[target], next[index]];
      return { ...current, trust: next };
    });
  };

  async function save() {
    if (!canSave || draft === null) return;
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      const result = await transport.save(
        {
          content: toStored(draft, { trustTouched: trustTouched.current }),
          locale,
        },
        etag,
      );
      ids.current = result.data.trust.map(() => crypto.randomUUID());
      setDraft(result.data);
      setEtag(result.etag);
      trustTouched.current = false;
      setStatus(t("Storefront content saved.", "تم حفظ محتوى المتجر."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      if (failure instanceof ApiError && failure.status === 412) {
        setError(
          t(
            "Someone else changed the storefront content. Reload the page before saving again.",
            "غيّر شخص آخر محتوى المتجر. أعد تحميل الصفحة قبل الحفظ مرة أخرى.",
          ),
        );
        return;
      }
      if (
        failure instanceof ApiError &&
        failure.code === "STOREFRONT_CONTENT_HTML_REJECTED"
      ) {
        setError(
          t(
            "One of the fields contains < or >, which the shop refuses.",
            "أحد الحقول يحتوي على < أو >، والمتجر يرفضهما.",
          ),
        );
        return;
      }
      setError(
        t("Could not save the storefront content.", "تعذر حفظ محتوى المتجر."),
      );
    } finally {
      setBusy(false);
    }
  }

  /**
   * The two blocks that have their own PATCH variant. Both answer the whole document,
   * so the ETag in state moves with them and the next save of any block uses the tag
   * the server last issued.
   */
  const applyRead = (result: ContentRead) => {
    ids.current = result.data.trust.map(() => crypto.randomUUID());
    setDraft(result.data);
    setEtag(result.etag);
    trustTouched.current = false;
  };

  const saveRefund = async () => {
    if (draft === null || etag === "" || busy) return;
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      applyRead(
        await transport.saveRefundPolicy(draft.refundPolicy.trim(), etag),
      );
      setStatus(t("Refund policy saved.", "تم حفظ سياسة الاسترداد."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      setError(conflict(failure, t, "refund policy"));
    } finally {
      setBusy(false);
    }
  };

  const savePopular = async (next: PopularSetting) => {
    if (etag === "" || busy) return;
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      applyRead(await transport.savePopular(next, etag));
      setStatus(t("Popular row saved.", "تم حفظ صف الأكثر طلبًا."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      setError(conflict(failure, t, "popular row"));
    } finally {
      setBusy(false);
    }
  };

  const addSku = async () => {
    const code = skuCode.trim();
    if (code === "" || draft === null || busy) return;
    setError(null);
    try {
      const found = await transport.findSku(code);
      if (found === null) {
        setError(t("No item has that code.", "لا يوجد صنف بهذا الكود."));
        return;
      }
      if (
        draft.popular.skus.some(
          (sku) => sku.sku_public_id === found.sku_public_id,
        )
      ) {
        setError(
          t("That item is already in the row.", "هذا الصنف موجود في الصف."),
        );
        return;
      }
      setSkuCode("");
      await savePopular({
        mode: "manual",
        skus: [...draft.popular.skus, found],
      });
    } catch {
      setError(t("That code could not be checked.", "تعذر التحقق من الكود."));
    }
  };

  /**
   * Stages a QR and puts its id on the option, without saving: the file goes through the evidence
   * pipeline, and the settings write is still his own action, so a picture he picked and then
   * thought better of never reaches the shop.
   */
  const stageQr = async (option: PaymentOption, file: File) => {
    if (busy) return;
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      const staged = await settingsApi.stagePaymentQr(
        file,
        crypto.randomUUID(),
      );
      edit((current) => ({
        ...current,
        paymentOptions: current.paymentOptions.map((row) =>
          row.code === option.code
            ? {
                ...row,
                qr_evidence_id: staged.body.data.id,
                qr: {
                  mime_type:
                    file.type === "image/jpeg" ? "image/jpeg" : "image/png",
                  base64: "",
                },
              }
            : row,
        ),
      }));
      setStatus(
        t(
          "QR uploaded. Save the option to show it to customers.",
          "تم رفع الصورة. احفظ الطريقة لتظهر للعملاء.",
        ),
      );
    } catch (failure) {
      setError(conflict(failure, t, "QR"));
    } finally {
      setBusy(false);
    }
  };

  const saveOption = async (option: PaymentOption) => {
    if (etag === "" || busy) return;
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      applyRead(await transport.savePaymentOption(option, etag));
      setStatus(t("Payment option saved.", "تم حفظ طريقة الدفع."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      setError(conflict(failure, t, "payment option"));
    } finally {
      setBusy(false);
    }
  };

  if (draft === null) {
    return error === null ? null : (
      <p role="alert" className="admin-panel-error">
        {error}
      </p>
    );
  }

  const field = (
    label: string,
    arabic: string,
    value: string,
    onChange: (next: string) => void,
  ) => (
    <label className="admin-field">
      <span>{t(label, arabic)}</span>
      <input value={value} onChange={(event) => onChange(event.target.value)} />
    </label>
  );

  return (
    <section
      // The sidebar links to this section by id; without one the link was dead for everyone.
      id="storefront-text"
      aria-label={t("Storefront content", "محتوى المتجر")}
      className="admin-card"
    >
      <h2 className="admin-section-title">
        {t("Storefront content", "محتوى المتجر")}
      </h2>
      <p className="admin-hint">
        {t(
          "These are the shop's words, for one language at a time. A blank field falls back to the shop's built-in text, so the page never shows an empty block.",
          "هذه كلمات المتجر، لغة واحدة في كل مرة. الحقل الفارغ يعود إلى النص الافتراضي، فلا تظهر خانة فارغة أبدًا.",
        )}
      </p>

      <fieldset className="admin-fieldset">
        <legend>{t("The hero", "الهيرو")}</legend>
        {field("Title", "العنوان", draft.hero.title, (next) =>
          edit((current) => ({
            ...current,
            hero: { ...current.hero, title: next },
          })),
        )}
        {field("Subtitle", "العنوان الفرعي", draft.hero.subtitle, (next) =>
          edit((current) => ({
            ...current,
            hero: { ...current.hero, subtitle: next },
          })),
        )}
        {field("Button label", "نص الزر", draft.hero.cta_label, (next) =>
          edit((current) => ({
            ...current,
            hero: { ...current.hero, cta_label: next },
          })),
        )}
      </fieldset>

      <fieldset className="admin-fieldset">
        <legend>{t("The trust strip", "شريط الثقة")}</legend>
        <ol className="admin-list">
          {draft.trust.map((item, index) => (
            <li key={ids.current[index] ?? index} className="admin-list-row">
              {field("Title", "العنوان", item.title, (next) => {
                trustTouched.current = true;
                edit((current) => ({
                  ...current,
                  trust: current.trust.map((row, at) =>
                    at === index ? { ...row, title: next } : row,
                  ),
                }));
              })}
              {field("Subtitle", "العنوان الفرعي", item.subtitle, (next) => {
                trustTouched.current = true;
                edit((current) => ({
                  ...current,
                  trust: current.trust.map((row, at) =>
                    at === index ? { ...row, subtitle: next } : row,
                  ),
                }));
              })}
              <div className="admin-list-actions">
                <button
                  type="button"
                  className="admin-table-action"
                  aria-label={t(
                    `Move item ${index + 1} up`,
                    `حرّك العنصر ${index + 1} لأعلى`,
                  )}
                  disabled={index === 0}
                  onClick={() => moveTrust(index, -1)}
                >
                  ↑
                </button>
                <button
                  type="button"
                  className="admin-table-action"
                  aria-label={t(
                    `Move item ${index + 1} down`,
                    `حرّك العنصر ${index + 1} لأسفل`,
                  )}
                  disabled={index === draft.trust.length - 1}
                  onClick={() => moveTrust(index, 1)}
                >
                  ↓
                </button>
                <button
                  type="button"
                  className="admin-table-action"
                  aria-label={t(
                    `Remove item ${index + 1}`,
                    `احذف العنصر ${index + 1}`,
                  )}
                  onClick={() => {
                    trustTouched.current = true;
                    edit((current) => ({
                      ...current,
                      trust: current.trust.filter((_, at) => at !== index),
                    }));
                  }}
                >
                  ✕
                </button>
              </div>
            </li>
          ))}
        </ol>
        <button
          type="button"
          className="admin-button-secondary"
          disabled={draft.trust.length >= LIMITS.trustItems}
          onClick={() => {
            trustTouched.current = true;
            edit((current) => {
              ids.current = [...ids.current, crypto.randomUUID()];
              return {
                ...current,
                trust: [...current.trust, { id: "", title: "", subtitle: "" }],
              };
            });
          }}
        >
          {t("Add an item", "أضف عنصرًا")}
        </button>
      </fieldset>

      <fieldset className="admin-fieldset">
        <legend>{t("The top bar", "الشريط العلوي")}</legend>
        {field("Phone", "الهاتف", draft.topbar.phone, (next) =>
          edit((current) => ({
            ...current,
            topbar: { ...current.topbar, phone: next },
          })),
        )}
        {field("Working hours", "ساعات العمل", draft.topbar.hours, (next) =>
          edit((current) => ({
            ...current,
            topbar: { ...current.topbar, hours: next },
          })),
        )}
        {field("Notice line", "سطر التنبيه", draft.topbar.notice, (next) =>
          edit((current) => ({
            ...current,
            topbar: { ...current.topbar, notice: next },
          })),
        )}
      </fieldset>

      <fieldset className="admin-fieldset">
        <legend>{t("The footer", "التذييل")}</legend>
        {field("Address", "العنوان", draft.footer.address, (next) =>
          edit((current) => ({
            ...current,
            footer: { ...current.footer, address: next },
          })),
        )}
        {field("Note line", "سطر الملاحظة", draft.footer.note, (next) =>
          edit((current) => ({
            ...current,
            footer: { ...current.footer, note: next },
          })),
        )}
      </fieldset>

      <fieldset className="admin-fieldset">
        <legend>{t("Payment options", "طرق الدفع")}</legend>
        <p className="admin-hint">
          {t(
            "An option that needs a destination and has none is not shown to the customer at all, so the destination is the field that matters here.",
            "طريقة الدفع التي تحتاج رقمًا أو رابطًا ولا يوجد لها لن تظهر للعميل إطلاقًا، لذلك هذا هو الحقل المهم هنا.",
          )}
        </p>
        <ul className="admin-list">
          {draft.paymentOptions.map((option) => {
            const needsDestination =
              option.requires_destination && (option.destination ?? "") === "";
            return (
              <li key={option.code} className="admin-list-row">
                <strong>{ar ? option.name_ar : option.name_en}</strong>
                <code>{option.code}</code>
                <label className="admin-field">
                  <span>{t("Destination", "رقم أو رابط التحويل")}</span>
                  <input
                    value={option.destination ?? ""}
                    maxLength={180}
                    onChange={(event) =>
                      edit((current) => ({
                        ...current,
                        paymentOptions: current.paymentOptions.map((row) =>
                          row.code === option.code
                            ? {
                                ...row,
                                destination:
                                  event.target.value === ""
                                    ? null
                                    : event.target.value,
                              }
                            : row,
                        ),
                      }))
                    }
                  />
                </label>
                <label className="admin-field">
                  <span>{t("Link", "الرابط")}</span>
                  <input
                    value={option.link ?? ""}
                    maxLength={500}
                    inputMode="url"
                    onChange={(event) =>
                      edit((current) => ({
                        ...current,
                        paymentOptions: current.paymentOptions.map((row) =>
                          row.code === option.code
                            ? {
                                ...row,
                                link:
                                  event.target.value.trim() === ""
                                    ? null
                                    : event.target.value,
                              }
                            : row,
                        ),
                      }))
                    }
                  />
                </label>
                <div className="admin-field">
                  <span>{t("QR image", "صورة رمز الاستجابة")}</span>
                  {option.qr === undefined ? (
                    <p className="admin-hint">
                      {t("No QR on this option.", "لا توجد صورة لهذه الطريقة.")}
                    </p>
                  ) : (
                    <img
                      className="admin-qr"
                      alt={t("The current QR", "الصورة الحالية")}
                      src={`data:${option.qr.mime_type};base64,${option.qr.base64}`}
                    />
                  )}
                  <input
                    type="file"
                    accept="image/png,image/jpeg"
                    aria-label={t("Upload a QR image", "ارفع صورة الرمز")}
                    onChange={(event) => {
                      const file = event.target.files?.[0];
                      if (file !== undefined) void stageQr(option, file);
                    }}
                  />
                  {option.qr !== undefined && (
                    <button
                      type="button"
                      className="admin-table-action"
                      disabled={busy}
                      onClick={() =>
                        edit((current) => ({
                          ...current,
                          paymentOptions: current.paymentOptions.map((row) =>
                            row.code === option.code
                              ? { ...row, qr_evidence_id: null, qr: undefined }
                              : row,
                          ),
                        }))
                      }
                    >
                      {t("Remove the QR", "إزالة الصورة")}
                    </button>
                  )}
                </div>
                <label>
                  <input
                    type="checkbox"
                    checked={option.is_enabled}
                    disabled={needsDestination}
                    onChange={(event) =>
                      edit((current) => ({
                        ...current,
                        paymentOptions: current.paymentOptions.map((row) =>
                          row.code === option.code
                            ? { ...row, is_enabled: event.target.checked }
                            : row,
                        ),
                      }))
                    }
                  />
                  {t("Shown to the customer", "معروضة للعميل")}
                </label>
                {needsDestination && (
                  <p role="note">
                    {t(
                      "This option cannot be shown until it has a destination.",
                      "لا يمكن عرض هذه الطريقة قبل إضافة رقم أو رابط التحويل.",
                    )}
                  </p>
                )}
                <div className="admin-list-actions">
                  <button
                    type="button"
                    className="admin-button-secondary"
                    disabled={busy || etag === ""}
                    onClick={() => void saveOption(option)}
                  >
                    {t("Save option", "حفظ الطريقة")}
                  </button>
                </div>
              </li>
            );
          })}
        </ul>
      </fieldset>

      <fieldset className="admin-fieldset">
        <legend>{t("The refund policy", "سياسة الاسترداد")}</legend>
        <label className="admin-field">
          <span>
            {t(
              "His own words. Leave it empty rather than writing a placeholder.",
              "كلماته هو. اتركها فارغة بدل كتابة نص مؤقت.",
            )}
          </span>
          <textarea
            aria-label={t("Refund policy", "سياسة الاسترداد")}
            value={draft.refundPolicy}
            rows={6}
            maxLength={LIMITS.refundPolicy}
            onChange={(event) =>
              edit((current) => ({
                ...current,
                refundPolicy: event.target.value,
              }))
            }
          />
        </label>
        <button
          type="button"
          className="admin-button-secondary"
          disabled={busy || etag === "" || problems.length > 0}
          onClick={() => void saveRefund()}
        >
          {t("Save refund policy", "حفظ سياسة الاسترداد")}
        </button>
      </fieldset>

      <fieldset className="admin-fieldset">
        <legend>{t("The most-ordered row", "صف الأكثر طلبًا")}</legend>
        <p className="admin-hint">
          {t(
            "Automatic ranks by what actually sold, and with no sales yet it shows the newest items rather than pretending something is popular. Manual is the order you pick, and an item that is sold out, unpublished or deleted keeps its place here so you can see it needs attention.",
            "الترتيب التلقائي يعتمد على المبيعات الفعلية، وقبل وجود مبيعات يعرض الأحدث بدل الادعاء بأن شيئًا مطلوب. والترتيب اليدوي هو ما تختاره أنت، والصنف الذي نفد أو لم يُنشر أو حُذف يحتفظ بمكانه هنا لتراه.",
          )}
        </p>
        <label>
          <input
            type="radio"
            name="popular-mode"
            checked={draft.popular.mode === "auto"}
            disabled={busy}
            onChange={() =>
              void savePopular({ ...draft.popular, mode: "auto" })
            }
          />
          {t("Automatic", "تلقائي")}
        </label>
        <label>
          <input
            type="radio"
            name="popular-mode"
            checked={draft.popular.mode === "manual"}
            disabled={busy}
            onChange={() =>
              void savePopular({ ...draft.popular, mode: "manual" })
            }
          />
          {t("The order I pick", "الترتيب الذي أختاره")}
        </label>

        <ol className="admin-list">
          {draft.popular.skus.map((sku, index) => (
            <li
              key={sku.sku_public_id ?? `gone:${sku.sku_code}`}
              className="admin-list-row"
            >
              <code>{sku.sku_code}</code>
              <span>{ar ? sku.name_ar : sku.name_en}</span>
              {sku.state !== "available" && (
                <span role="note">
                  {sku.state === "sold_out"
                    ? t("sold out", "غير متوفر")
                    : sku.state === "unpublished"
                      ? t("not published", "غير منشور")
                      : t("deleted", "محذوف")}
                </span>
              )}
              <div className="admin-list-actions">
                <button
                  type="button"
                  className="admin-button-secondary"
                  aria-label={t(
                    `Move picked item ${index + 1} up`,
                    `حرّك العنصر ${index + 1} لأعلى`,
                  )}
                  disabled={index === 0 || busy}
                  onClick={() => {
                    const next = [...draft.popular.skus];
                    [next[index - 1], next[index]] = [
                      next[index],
                      next[index - 1],
                    ];
                    void savePopular({ ...draft.popular, skus: next });
                  }}
                >
                  ↑
                </button>
                <button
                  type="button"
                  className="admin-button-secondary"
                  aria-label={t(
                    `Move picked item ${index + 1} down`,
                    `حرّك العنصر ${index + 1} لأسفل`,
                  )}
                  disabled={index === draft.popular.skus.length - 1 || busy}
                  onClick={() => {
                    const next = [...draft.popular.skus];
                    [next[index + 1], next[index]] = [
                      next[index],
                      next[index + 1],
                    ];
                    void savePopular({ ...draft.popular, skus: next });
                  }}
                >
                  ↓
                </button>
                <button
                  type="button"
                  className="admin-button-secondary"
                  aria-label={t(
                    `Remove picked item ${index + 1}`,
                    `احذف العنصر ${index + 1}`,
                  )}
                  disabled={busy}
                  onClick={() =>
                    void savePopular({
                      ...draft.popular,
                      skus: draft.popular.skus.filter((_, at) => at !== index),
                    })
                  }
                >
                  ✕
                </button>
              </div>
            </li>
          ))}
        </ol>
        <label className="admin-field">
          <span>{t("Add by the code on the box", "أضف بكود العلبة")}</span>
          <input
            value={skuCode}
            maxLength={80}
            onChange={(event) => setSkuCode(event.target.value)}
          />
        </label>
        <button
          type="button"
          className="admin-button-secondary"
          disabled={busy || etag === "" || skuCode.trim() === ""}
          onClick={() => void addSku()}
        >
          {t("Add to the row", "أضف إلى الصف")}
        </button>
      </fieldset>

      {problems.length > 0 && (
        <ul role="alert" className="admin-panel-error">
          {problems.map((problem) => (
            <li key={problem}>{problem}</li>
          ))}
        </ul>
      )}
      {error !== null && (
        <p role="alert" className="admin-panel-error">
          {error}
        </p>
      )}
      {status !== null && <p role="status">{status}</p>}

      <button
        type="button"
        className="admin-button-secondary"
        disabled={!canSave}
        onClick={() => void save()}
      >
        {t("Save the content", "احفظ المحتوى")}
      </button>
    </section>
  );
}
