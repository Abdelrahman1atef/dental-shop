import { readFileSync, readdirSync } from "node:fs";
import { join, relative } from "node:path";
import { expect, it } from "vitest";
import ts from "typescript";
import {
  readShapes,
  strictChildExemptions,
  strictReadBaseline,
  unpinnedBaseline,
  unvalidatedWriteBodies,
} from "./adminReadShapes";

/**
 * The gate the decoder rule needs: a read cannot arrive without a recorded server body.
 *
 * `STANDARDS.md` ("API response decoding") says a read strips a key it does not declare, a write refuses one, and an
 * unexpected enum value is refused in both directions. Tolerating an added key is only safe if something notices it,
 * and the notice is the recorded body: `adminReadInventory.json` (the exporter in `backend/tests/Support`) and
 * `adminReadInventorySeeded.json` (the MySQL job) are the server's own output, and the inventory tests decode every
 * body with the schema the panel itself uses and walk it for keys the schema does not declare.
 *
 * Without this file the tolerance decays into what #288 found: tolerant everywhere, guarded nowhere, with a shape
 * arriving in a panel and nobody noticing that no fixture describes it. So the checks below are about coverage rather
 * than about any single shape:
 *
 * 1. every read call site in `src/` is in the ledger, so a new read decoder has to say what pins it;
 * 2. every ledger entry still exists in the source, so the ledger cannot describe reads that are gone;
 * 3. every shape without a pinned body is named in `unpinnedBaseline`, which may only shrink;
 * 4. every pinned body is actually in the file the ledger names, and is not empty;
 * 5. every write the panel validates uses a schema that refuses an undeclared key, which is the other half of the
 *    asymmetry.
 *
 * The scan reads TypeScript's own tree rather than matching text: a shape renamed or moved is reported at its line,
 * and an expression this file cannot resolve fails instead of passing as "not a read".
 */
const root = process.cwd();

function sourceFiles(dir = join(root, "src")): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name);
    if (entry.isDirectory())
      return entry.name === "test" ? [] : sourceFiles(path);
    if (!/\.tsx?$/.test(entry.name) || /\.test\.tsx?$/.test(entry.name))
      return [];
    return [relative(root, path).replaceAll("\\", "/")];
  });
}

const parsed = sourceFiles().map((file) => ({
  file,
  source: ts.createSourceFile(
    file,
    readFileSync(join(root, file), "utf8"),
    ts.ScriptTarget.Latest,
    true,
    file.endsWith(".tsx") ? ts.ScriptKind.TSX : ts.ScriptKind.TS,
  ),
}));

const lineOf = (source: ts.SourceFile, node: ts.Node) =>
  source.getLineAndCharacterOfPosition(node.getStart(source)).line + 1;

/** The identifier at the head of a chain: `lot`, from `lot.passthrough()`, and from `paginated(lot)`. */
function rootIdentifier(node: ts.Node): string | null {
  if (ts.isIdentifier(node)) return node.text;
  if (
    ts.isPropertyAccessExpression(node) ||
    ts.isCallExpression(node) ||
    ts.isParenthesizedExpression(node) ||
    ts.isNonNullExpression(node)
  )
    return rootIdentifier(node.expression);
  return null;
}

/** `success(x)` or `paginated(x)` wherever it sits in the argument, and the expression it decodes with. */
function decodedWith(node: ts.Node): ts.Expression | null {
  if (
    ts.isCallExpression(node) &&
    ts.isIdentifier(node.expression) &&
    (node.expression.text === "success" || node.expression.text === "paginated")
  )
    return node.arguments[0] ?? null;
  let found: ts.Expression | null = null;
  ts.forEachChild(node, (child) => {
    found = found ?? decodedWith(child);
  });
  return found;
}

type CallSite = {
  file: string;
  line: number;
  identifier: string | null;
  expression: string;
};

const readSites: CallSite[] = [];
/**
 * One outgoing body, with the endpoint it goes to and what validates it.
 *
 * `schema` is the expression a `.parse(...)` was called on, when the whole body is a parse result; `helper` marks a
 * body produced by a `parse*` function, which is this codebase's other way of validating one. Both null means the body
 * goes out with nothing behind it, which is what `unvalidatedWriteBodies` has to name.
 */
const writeBodies: Array<{
  file: string;
  line: number;
  key: string;
  endpoint: string;
  expression: string;
  schema: string | null;
  helper: boolean;
}> = [];

for (const { file, source } of parsed) {
  const walk = (node: ts.Node) => {
    if (
      ts.isCallExpression(node) &&
      ts.isPropertyAccessExpression(node.expression)
    ) {
      const method = node.expression.name.text;
      const target = node.expression.expression;
      const isApi = ts.isIdentifier(target) && target.text === "api";

      if (isApi && (method === "get" || method === "list")) {
        const decoded = decodedWith(node);
        readSites.push({
          file,
          line: lineOf(source, node),
          identifier: decoded ? rootIdentifier(decoded) : null,
          expression: decoded?.getText(source) ?? "nothing",
        });
      }

      if (isApi && method === "mutate") {
        const options = node.arguments[3];
        if (options && ts.isObjectLiteralExpression(options))
          for (const property of options.properties)
            if (
              ts.isPropertyAssignment(property) &&
              property.name.getText(source) === "body"
            ) {
              const initializer = property.initializer;
              const schemaParse =
                ts.isCallExpression(initializer) &&
                ts.isPropertyAccessExpression(initializer.expression) &&
                initializer.expression.name.text === "parse"
                  ? initializer.expression.expression.getText(source)
                  : null;
              const helperParse =
                ts.isCallExpression(initializer) &&
                ts.isIdentifier(initializer.expression) &&
                /^parse[A-Z]/.test(initializer.expression.text);
              writeBodies.push({
                file,
                line: lineOf(source, property),
                // The file and the line the body sits on, because a count would pass when one body is added and
                // another removed, and a file-level permit would let a second body into the same module.
                key: `${file}:${lineOf(source, property)}`,
                endpoint: `${node.arguments[0]?.getText(source) ?? "?"} ${node.arguments[1]?.getText(source) ?? "?"}`,
                expression: initializer.getText(source),
                schema: schemaParse,
                helper: helperParse,
              });
            }
      }
    }
    ts.forEachChild(node, walk);
  };
  walk(source);
}

/** The identifier a schema expression starts with: `categoryInput` from `categoryInput.partial().parse(body)`. */
function headIdentifier(expression: string): string | null {
  const match = /^\s*([A-Za-z_$][\w$]*)/.exec(expression);
  return match ? match[1] : null;
}

const siteKey = (site: { file: string; identifier: string | null }) =>
  `${site.file}#${site.identifier ?? "<unresolved>"}`;

it("every read decoder in the source is in the ledger", () => {
  const known = new Set(readShapes.map(siteKey));
  const missing = readSites
    .filter((site) => !known.has(siteKey(site)))
    .map(
      (site) =>
        `${site.file}:${site.line} decodes a read with ${
          site.identifier ?? site.expression
        }, which no recorded body pins. Add it to src/test/adminReadShapes.ts with the body that pins it, or with why it has none yet (#288).`,
    );

  expect(missing, missing.join("\n")).toEqual([]);
  expect(
    readSites.length,
    "no read call sites were found at all",
  ).toBeGreaterThan(0);
});

it("every ledger entry is a read the source still decodes", () => {
  const found = new Set(readSites.map(siteKey));
  const stale = readShapes
    .map(siteKey)
    .filter((key) => !found.has(key))
    .map(
      (key) =>
        `${key} is in the ledger and no read call site decodes with it any more; delete it or correct the file it names`,
    );

  expect(stale, stale.join("\n")).toEqual([]);
});

it("every shape with no pinned body is one the ledger already accounts for", () => {
  const unpinned = readShapes
    .filter((shape) => !shape.pinned)
    .map(siteKey)
    .sort();

  // The list may only shrink: a shape that gains a body leaves this list in the same change that pins it, and a new
  // read cannot join it without a reviewer seeing the name appear here.
  expect(unpinned).toEqual([...unpinnedBaseline].sort());
});

it("every shape has either a pinned body or a reason it has none", () => {
  const wrong = readShapes
    .filter((shape) =>
      shape.pinned ? Boolean(shape.unpinned) : !shape.unpinned,
    )
    .map(
      (shape) =>
        `${siteKey(shape)} must name ${shape.pinned ? "no" : "a"} reason: a shape is pinned or it is not`,
    );

  expect(wrong, wrong.join("\n")).toEqual([]);
});

it("every pinned shape names bodies that are in the file the ledger names", () => {
  const inventories = new Map<string, Record<string, unknown[]>>();
  const read = (file: string) => {
    const cached = inventories.get(file);
    if (cached) return cached;
    const bodies = JSON.parse(
      readFileSync(join(root, "src/test", file), "utf8"),
    ) as Record<string, unknown[]>;
    inventories.set(file, bodies);
    return bodies;
  };

  const missing: string[] = [];
  for (const shape of readShapes) {
    if (!shape.pinned) continue;
    const bodies = read(shape.pinned.file);
    for (const key of shape.pinned.keys) {
      const recorded = bodies[key];
      if (!recorded || recorded.length === 0)
        missing.push(
          `${siteKey(shape)} is pinned by ${shape.pinned.file}#${key}, and that file has no such body`,
        );
    }
  }

  expect(missing, missing.join("\n")).toEqual([]);
});

/**
 * Every schema expression a file declares, by identifier, with the identifiers it mentions as expressions.
 *
 * The identifiers come from TypeScript's tree rather than from the text, because a comment that names a schema - and
 * one of them does, right above `taxPatch` - is not a reference to it, and a text scan would report a strict object
 * the read never reaches.
 */
type Declaration = { text: string; identifiers: string[] };

const declarations = (() => {
  const byFile = new Map<string, Map<string, Declaration>>();
  const identifiersOf = (node: ts.Node, found = new Set<string>()) => {
    if (ts.isIdentifier(node)) found.add(node.text);
    ts.forEachChild(node, (child) => {
      // A type reference is not a schema reference: `z.infer<typeof order>` names the type, not the read.
      if (!ts.isTypeNode(child)) identifiersOf(child, found);
    });
    return found;
  };
  for (const { file, source } of parsed) {
    const found = new Map<string, Declaration>();
    const walk = (node: ts.Node) => {
      if (
        ts.isVariableDeclaration(node) &&
        ts.isIdentifier(node.name) &&
        node.initializer
      )
        found.set(node.name.text, {
          text: node.initializer.getText(source),
          identifiers: [...identifiersOf(node.initializer)],
        });
      ts.forEachChild(node, walk);
    };
    walk(source);
    byFile.set(file, found);
  }
  return byFile;
})();

/**
 * Whether a declaration's own text contains a strict object, with comments removed first.
 *
 * The closure walk follows identifiers, and an inline `z.strictObject({...})` has no identifier to follow, so the form
 * this codebase actually writes was invisible to it. Comments come out first because a comment naming
 * `z.strictObject(` is prose, not a schema, and a naive scan would go red on it.
 */
function strictInline(text: string): boolean {
  const code = text
    .replace(/\/\*[\s\S]*?\*\//g, " ")
    .replace(/(^|[^:])\/\/[^\n]*/g, "$1");
  return /z\s*\.\s*strictObject\s*\(/.test(code);
}

/** Whether a schema expression refuses a key it does not declare, following a derivation back to its base. */
function strict(file: string, expression: string, depth = 0): boolean {
  const text = expression.replace(/\s+/g, "");
  if (text.startsWith("z.strictObject(")) return true;
  if (text.startsWith("z.object(")) return false;
  if (depth > 5) return false;
  const head = headIdentifier(expression);
  const base = head ? declarations.get(file)?.get(head) : undefined;
  return base ? strict(file, base.text, depth + 1) : false;
}

/**
 * Every strict object a schema expression reaches, transitively.
 *
 * `strict()` classifies the expression a read decodes with and nothing under it, which is the hole #344 records: a
 * tolerant parent with a strict child - `z.array(optionValue)` inside `sku` - passed every check in this file. This
 * follows the identifiers the declaration mentions into their own declarations, and then theirs, so the whole
 * closure is classified rather than only its head.
 */
function strictInside(
  file: string,
  declaration: Declaration,
  seen = new Set<string>(),
): string[] {
  const found: string[] = [];
  for (const name of declaration.identifiers) {
    if (name === "z" || seen.has(name)) continue;
    const base = declarations.get(file)?.get(name);
    if (base === undefined) continue;
    seen.add(name);
    if (strict(file, base.text) || strictInline(base.text)) found.push(name);
    else found.push(...strictInside(file, base, seen));
  }
  return found;
}

it("every read decoder strips a key it does not declare, or is named as still strict", () => {
  const stillStrict = readShapes
    .filter((shape) => {
      const declared = declarations.get(shape.file)?.get(shape.identifier);
      return declared ? strict(shape.file, declared.text) : false;
    })
    .map(siteKey)
    .sort();

  expect(stillStrict).toEqual(
    strictReadBaseline.map((entry) => entry.key).sort(),
  );
  for (const entry of strictReadBaseline)
    expect(
      entry.reason.length,
      `${entry.key} is strict and names no reason`,
    ).toBeGreaterThan(0);
});

it("no read decodes a shape with a strict object anywhere inside it", () => {
  // The closure, not the head: a strict object one level down is the #290 failure with a smaller blast radius, and it
  // is invisible to the case above because that one asks what the read's own expression is.
  const reached = readShapes
    .flatMap((shape) => {
      const declared = declarations.get(shape.file)?.get(shape.identifier);
      if (declared === undefined) return [];
      // The read's own text is checked too: an inline strict object in the schema the read decodes with has no
      // identifier for the closure to follow.
      const inline = strictInline(declared.text)
        ? ["an inline strict object"]
        : [];
      return [...inline, ...strictInside(shape.file, declared)].map(
        (name) => `${siteKey(shape)} reaches ${name}`,
      );
    })
    .sort();

  expect(reached).toEqual(
    strictChildExemptions.map((entry) => entry.key).sort(),
  );
  for (const entry of strictChildExemptions)
    expect(
      entry.reason.length,
      `${entry.key} is a strict object a read reaches and names no reason`,
    ).toBeGreaterThan(0);
});

it("every write body is validated by a strict schema, or is one of the named exceptions", () => {
  // The hole #343 records: a body with no schema behind it has nothing to refuse an extra key, so it is sent. The list
  // may only shrink - closing one body removes its entry in the same change that gives it a schema.
  const unvalidated = writeBodies
    .filter((body) => body.schema === null && !body.helper)
    .map((body) => body.key)
    .sort();

  expect(unvalidated).toEqual(
    unvalidatedWriteBodies.map((entry) => entry.key).sort(),
  );
  for (const entry of unvalidatedWriteBodies)
    expect(
      entry.reason.length,
      `${entry.key} sends a body with no schema and names no reason`,
    ).toBeGreaterThan(0);
});

it("a write body that goes through a schema refuses a key it does not declare", () => {
  const lenient = writeBodies
    .filter((body) => body.schema !== null)
    .filter(
      (body) =>
        !strict(body.file, body.schema as string) &&
        !strictInline(body.schema as string),
    )
    .map(
      (body) =>
        `${body.file}:${body.line} sends a body validated by a schema that would accept a key it does not declare: ${body.expression}. A write refuses an undeclared key; see STANDARDS.md.`,
    );

  expect(lenient, lenient.join("\n")).toEqual([]);
  expect(
    writeBodies.filter((body) => body.schema !== null).length,
    "no write body goes through a schema at all, so this case proves nothing",
  ).toBeGreaterThan(0);
});
