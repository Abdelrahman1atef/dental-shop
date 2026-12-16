import { useState } from "react";
import { useTranslation } from "react-i18next";
import { Link, useNavigate } from "react-router";
import { formatMoney, packLabel } from "@/core/utils";
import { catalogApi, type PopularCard } from "./catalogApi";
import { CARD_FOOTER_ACTION_SHAPES } from "./cardFooter";

/**
 * The most-ordered row: the cards, and what the add button does.
 *
 * The row is already filtered by the API to what the shop can sell, but the add is not: the cart's
 * call takes one SKU id and does not check that it is published, priced or in stock. So the card
 * resolves the product before it adds, and only adds when the choice is unambiguous:
 *
 * - one purchasable, in-stock variant: add it;
 * - more than one: the card cannot choose a size for the buyer, so it opens the product instead;
 * - none: say so, and send nothing.
 *
 * A SKU with no product group is its own variant, which is the same rule with one answer.
 *
 * The card is `.pcard`, the same one the catalogue grid draws, so a product looks the same
 * wherever it appears. The add is one small square button with the full sentence as its accessible
 * name; on a phone the button goes full width and the sentence comes back.
 */
// The card's action is one of the two shapes the footer contract knows, and this caller is the
// direct-add one. Naming it here means a third shape cannot appear without touching the contract.
const ADD_SHAPE = CARD_FOOTER_ACTION_SHAPES[0];

export function PopularRow({
  cards,
  onAddToCart,
}: {
  cards: PopularCard[];
  onAddToCart: (skuId: string, quantity: number) => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const navigate = useNavigate();
  const [state, setState] = useState<
    Record<string, "idle" | "adding" | "added" | "failed">
  >({});

  const buyable = (row: {
    publication_status?: string;
    current_price?: string | null;
    in_stock?: boolean;
  }) =>
    row.publication_status === "published" &&
    row.current_price !== null &&
    row.current_price !== undefined &&
    row.in_stock === true;

  const add = async (card: PopularCard) => {
    const key = card.sku_public_id;
    setState((current) => ({ ...current, [key]: "adding" }));
    try {
      if (card.product_group_id === null) {
        await onAddToCart(card.sku_public_id, 1);
        setState((current) => ({ ...current, [key]: "added" }));

        return;
      }
      const detail = await catalogApi.product(card.product_group_id);
      const sellable = detail.body.data.variants.filter(buyable);
      if (sellable.length === 0) {
        setState((current) => ({ ...current, [key]: "failed" }));

        return;
      }
      if (sellable.length > 1) {
        // Three sizes is not a failure, it is a question the card cannot answer. Saying
        // "unavailable" while the page opens the product would be the row contradicting itself
        // on a product that is very much for sale, so the button goes back to rest instead.
        setState((current) => ({ ...current, [key]: "idle" }));
        navigate(`/product/${card.product_group_id}`);

        return;
      }
      await onAddToCart(sellable[0].id, 1);
      setState((current) => ({ ...current, [key]: "added" }));
    } catch {
      setState((current) => ({ ...current, [key]: "failed" }));
    }
  };

  const sentence = (status: string | undefined) =>
    status === "adding"
      ? ar
        ? "جارٍ الإضافة…"
        : "Adding…"
      : status === "added"
        ? ar
          ? "تمت الإضافة"
          : "Added"
        : status === "failed"
          ? ar
            ? "غير متوفر"
            : "Unavailable"
          : ar
            ? "أضف إلى السلة"
            : "Add to cart";

  // One distinct name per card. Four cards with four buttons all called "Add to cart" are four
  // identical entries in a screen reader's list of buttons; the product goes inside the sentence.
  const buttonName = (status: string | undefined, name: string) =>
    status === undefined || status === "idle"
      ? ar
        ? `أضف ${name} إلى السلة`
        : `Add ${name} to cart`
      : `${sentence(status)}: ${name}`;

  return (
    <section
      className="sf-section"
      aria-label={ar ? "الأكثر طلبًا" : "Most ordered"}
    >
      <div className="section-head">
        <div>
          <h2>{ar ? "الأكثر طلبًا" : "Most ordered"}</h2>
          <div className="sub">
            {ar ? "اللي العيادات بتطلبه" : "What clinics reorder"}
          </div>
        </div>
        <Link to="/catalogue">{ar ? "كل المنتجات" : "All products"}</Link>
      </div>
      <div className="grid-4">
        {cards.map((card) => {
          const status = state[card.sku_public_id];
          return (
            <article className="pcard" key={card.sku_public_id}>
              <div className="media">
                {card.image_url !== null && card.image_url !== "" ? (
                  <img src={card.image_url} alt="" loading="lazy" />
                ) : (
                  <span className="shot" aria-hidden="true" />
                )}
                {/* The discount slot sits here for the compare-at stage: the catalogue has no
                    previous price, and a badge invented from a range would be a discount the shop
                    never offered. */}
                {card.brand !== null && card.brand !== "" && (
                  <span className="brand">
                    <span className="badge badge-neutral" dir="ltr">
                      {card.brand}
                    </span>
                  </span>
                )}
              </div>
              <div className="body">
                <h3 className="nm">{ar ? card.name_ar : card.name_en}</h3>
                {/* The pack is one language, and a Latin half inside a right-to-left card is
                    exactly what <bdi> is for: it keeps the words in their own order instead of
                    letting the numbers and slashes reorder around them. */}
                <p className="pack">
                  <bdi>{packLabel(card.pack_variant, ar)}</bdi>
                </p>
                <div className="foot">
                  <span className="price">
                    <bdi className="now">{formatMoney(card.current_price)}</bdi>
                  </span>
                  <button
                    className={`btn btn-primary ${ADD_SHAPE}`}
                    type="button"
                    aria-label={buttonName(
                      status,
                      ar ? card.name_ar : card.name_en,
                    )}
                    disabled={status === "adding"}
                    onClick={() => void add(card)}
                  >
                    <span className="add-glyph" aria-hidden="true">
                      {status === "added"
                        ? "✓"
                        : status === "failed"
                          ? "!"
                          : "+"}
                    </span>
                    <span className="add-label" aria-hidden="true">
                      {sentence(status)}
                    </span>
                  </button>
                </div>
              </div>
            </article>
          );
        })}
      </div>
    </section>
  );
}
