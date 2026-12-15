import i18next from "i18next";
import { initReactI18next } from "react-i18next";

/**
 * The key the choice is kept under. Exported because `index.html` writes the same literal in its first-paint
 * bootstrap, which cannot import anything, and a test holds the two copies together.
 */
export const STORAGE_KEY = "kelancare.language";

/**
 * The language the console was last left in, or Arabic when it has never been chosen.
 *
 * The choice was never stored, so every reload came back in Arabic whatever the reader had picked, and the direction
 * with it. A browser that refuses storage (private mode, a blocked origin) is not a reason to fail to boot: it reads
 * as Arabic, which is what the console showed before this.
 */
export function storedLanguage(): "ar" | "en" {
  try {
    return window.localStorage.getItem(STORAGE_KEY) === "en" ? "en" : "ar";
  } catch {
    return "ar";
  }
}

export const localization = i18next.createInstance();
void localization.use(initReactI18next).init({
  lng: storedLanguage(),
  fallbackLng: "ar",
  interpolation: { escapeValue: false },
  resources: {
    en: {
      translation: {
        title: "KelanCare",
        tagline: "Dental Supplies & Equipment · Administration",
        language: "Language",
      },
    },
    ar: {
      translation: {
        title: "كيلان كير",
        tagline: "مستلزمات وتجهيزات طب الأسنان · الإدارة",
        language: "اللغة",
      },
    },
  },
});

localization.on("languageChanged", (language) => {
  try {
    // Written as asked rather than narrowed to the two languages that exist today: the allowlist belongs to the read,
    // which decides what the console can boot into, not to the write, which only records what was chosen. The region
    // is dropped, though, because the read accepts exactly `en`: `changeLanguage("en-US")` used to store `en-US`,
    // which reads back as Arabic for good, holding a value that looks like a choice and is not one.
    window.localStorage.setItem(STORAGE_KEY, language.split("-")[0]);
  } catch {
    // The choice is a convenience; a browser that will not keep it still gets the switch for this page.
  }
});
