# Architecture


WEB-D01–22 / RE-01–20. Independent apps, feature-based app→features→core (core never imports feature). Page routing/composition; Section presentation orchestration; Component props/events; Hook server state and interaction; service typed contract; central Axios. Simple page may omit redundant wrapper. No cross-app imports, Nx/Turborepo, mandatory global store, speculative shared package. Follow S04 §2–5; use existing components before adding.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
