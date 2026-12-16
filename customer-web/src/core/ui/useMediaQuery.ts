import { useSyncExternalStore } from "react";

/**
 * A width query as a boolean, for the two places the frame changes its markup rather
 * than only its styling: the phone's bottom tab bar and the header's actions.
 *
 * Why markup and not only CSS: a tab bar hidden with `display: none` is still in the
 * DOM, and a jsdom test cannot see the stylesheet, so two links called "Account"
 * collide. Rendering one or the other is the standard answer for a responsive nav that
 * must stay single in the accessibility tree.
 *
 * `fallback` is what a document without matchMedia reports: jsdom, which has none, gets
 * the desktop shape, which is the shape every existing test asserts.
 */
export function useMediaQuery(query: string, fallback: boolean): boolean {
  const subscribe = (onChange: () => void) => {
    if (
      typeof window === "undefined" ||
      typeof window.matchMedia !== "function"
    ) {
      return () => undefined;
    }
    const list = window.matchMedia(query);
    list.addEventListener("change", onChange);
    return () => list.removeEventListener("change", onChange);
  };

  const read = () => {
    if (
      typeof window === "undefined" ||
      typeof window.matchMedia !== "function"
    ) {
      return fallback;
    }
    return window.matchMedia(query).matches;
  };

  return useSyncExternalStore(subscribe, read, () => fallback);
}
