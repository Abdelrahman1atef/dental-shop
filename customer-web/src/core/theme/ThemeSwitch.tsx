import { useState } from "react";

export function ThemeSwitch({ arabic }: { arabic: boolean }) {
  const [dark, setDark] = useState(
    () => document.documentElement.dataset.theme === "dark",
  );
  return (
    <button
      type="button"
      className="theme-switch"
      aria-label={arabic ? "الوضع الداكن" : "Dark mode"}
      aria-pressed={dark}
      onClick={() => {
        const next = dark ? "light" : "dark";
        document.documentElement.dataset.theme = next;
        setDark(!dark);
        try {
          window.localStorage.setItem("kelancare.customer.theme", next);
        } catch {
          // Keep this document's choice even when persistence is blocked.
        }
      }}
    >
      <span aria-hidden="true">{dark ? "☀" : "☾"}</span>
    </button>
  );
}
