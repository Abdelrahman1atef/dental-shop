# admin-web

Read the [root instructions](../AGENTS.md), [documentation index](../docs/README.md), S04, S02, S05, and applicable global, React, and API rules. Apply the relevant skill and workflow explicitly. Run npm ci, lint, format:check, typecheck, and test for affected code. The type check and the architecture script walk the whole tree: on a small machine Node's default heap aborts them, so give it more - `NODE_OPTIONS=--max-old-space-size=4096 npm run typecheck`, and the same prefix for `npm run test:arch`. Run a production build when the changes require build-level verification.
