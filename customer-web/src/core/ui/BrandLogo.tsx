import { useState } from "react";
import { BRAND } from "@/core/brand";

/**
 * The logo slot: the file when it is there, the wordmark when it is not.
 *
 * The artwork is the owner's and it is still changing, so this renders whatever the brand module
 * points at and never hard-codes a path. A missing file leaves the name, which is the brand in
 * its own type, rather than a broken image or an invented mark.
 */
export function BrandLogo({
  src,
  variant,
}: {
  src: string;
  /** Which of the brand's files this is, for the fallback's wording and the class the layout uses. */
  variant: "full" | "full-light" | "mark" | "mark-light";
}) {
  const [missing, setMissing] = useState(false);
  if (missing) {
    return (
      <span className={`brand-fallback brand-fallback-${variant}`}>
        {BRAND.name}
      </span>
    );
  }

  return (
    <img
      className={`brand-logo brand-logo-${variant}`}
      src={src}
      // The name is set beside the lockup in the header and under it in the footer, so the image
      // repeats nothing a screen reader has already read.
      alt=""
      onError={() => setMissing(true)}
    />
  );
}
