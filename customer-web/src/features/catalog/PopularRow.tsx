import { useState } from "react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router";
import { formatMoney } from "@/core/utils";
import { packLabel } from "./presentation";
import { catalogApi, type PopularCard } from "./catalogApi";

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
 */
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

  return (
    <section
      className="home-popular"
      aria-label={ar ? "الأكثر طلبًا" : "Most ordered"}
    >
      <div className="home-section-head">
        <h2 className="home-section-title">
          {ar ? "الأكثر طلبًا" : "Most ordered"}
        </h2>
        <a href="/catalogue">{ar ? "كل المنتجات" : "All products"}</a>
      </div>
      <div className="home-popular-grid">
        {cards.map((card) => {
          const status = state[card.sku_public_id];
          return (
            <article className="home-card" key={card.sku_public_id}>
              <div className="home-card-media">
                {card.image_url !== null && card.image_url !== "" && (
                  <img
                    className="home-card-image"
                    src={card.image_url}
                    alt=""
                    loading="lazy"
                  />
                )}
                {/* The discount slot sits here for the compare-at stage: the catalogue has no
                    previous price, and a badge invented from a range would be a discount the shop
                    never offered. */}
              </div>
              {card.brand !== null && card.brand !== "" && (
                <p className="home-card-brand" dir="ltr">
                  {card.brand}
                </p>
              )}
              <h3 className="home-card-name">
                {ar ? card.name_ar : card.name_en}
              </h3>
              {/* One language per line: the catalogue stores both halves in one field, and
                  printing it whole lets the slashes and the numbers reorder against each
                  other in a right-to-left line. */}
              <p className="home-card-pack">
                {/* The pack is one language now, and a Latin half inside a right-to-left card
                    is exactly what <bdi> is for: it keeps the words in their own order instead
                    of letting the numbers and slashes reorder around them. */}
                <bdi>{packLabel(card.pack_variant, ar)}</bdi>
              </p>
              <p className="home-card-price">
                <bdi>{formatMoney(card.current_price)}</bdi>
              </p>
              <button
                className="home-card-add"
                type="button"
                disabled={status === "adding"}
                onClick={() => void add(card)}
              >
                {status === "adding"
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
                        : "Add to cart"}
              </button>
            </article>
          );
        })}
      </div>
    </section>
  );
}
