import { useEffect } from "react";

export function PublicMetadata({
  title,
  description,
  path,
  arabic,
}: {
  title: string;
  description: string;
  path: string;
  arabic: boolean;
}) {
  useEffect(() => {
    document.title = title + " · KelanCare";
    return () => {
      document.title = "KelanCare";
    };
  }, [title]);
  const url = (language: string) =>
    new URL("/" + language + path, window.location.origin).href;
  return (
    <>
      <meta name="description" content={description} />
      <link rel="canonical" href={url(arabic ? "ar" : "en")} />
      {["ar", "en"].map((language) => (
        <link
          key={language}
          rel="alternate"
          hrefLang={language}
          href={url(language)}
        />
      ))}
    </>
  );
}
