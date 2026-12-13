import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";

/** Anything the shop does not have: said plainly, with a way back. */
export function NotFoundPage() {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  return (
    <StorefrontChrome>
      <h1 className="page-title">
        {ar ? "هذه الصفحة غير موجودة" : "This page is not here"}
      </h1>
      <p className="page-description">
        {ar
          ? "قد يكون الرابط قديمًا أو مكتوبًا بشكل خاطئ."
          : "The link may be old, or mistyped."}
      </p>
      <Link className="button-primary" to="/">
        {ar ? "العودة إلى المتجر" : "Back to the shop"}
      </Link>
    </StorefrontChrome>
  );
}
