import { NavLink } from "react-router";
import { useTranslation } from "react-i18next";
import type { AdminSession } from "@/features/identity/identityApi";
import { SECTIONS } from "./routes";

/**
 * The console's sidebar: generated from the route table, never written out here.
 *
 * A second hand-written list is how this nav drifted from the pages it pointed at: six anchors beside twenty panels,
 * five of them offered to a session that rendered none of those sections. The list lives in `routes.ts` and this reads
 * it, so a screen and its item are added in one place and the item cannot point at a screen that is not routed.
 *
 * `NavLink` owns the current item, which is the only visual state a nav has: it was hardcoded on the first entry
 * before, so it never followed the user.
 */
export function AdminNav({ session }: { session: AdminSession | null }) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const items = SECTIONS.filter(
    (section) =>
      section.id !== "identity-workspace" && section.visible(session),
  );

  return (
    <nav
      aria-label={ar ? "التنقل الرئيسي" : "Primary navigation"}
      className="admin-nav"
    >
      {items.map((item) => (
        <NavLink
          key={item.id}
          to={item.path}
          // The identity screen is the index route, so it is current only on the exact path.
          end={item.path === "/"}
          className="admin-nav-item"
        >
          <span aria-hidden="true">{item.icon}</span>
          {ar ? item.label[1] : item.label[0]}
        </NavLink>
      ))}
    </nav>
  );
}
