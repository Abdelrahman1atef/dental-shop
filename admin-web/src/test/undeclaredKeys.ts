import type { z } from "zod";

/**
 * The keys a recorded body carries that the schema does not declare, at every level.
 *
 * This is what replaced the `z.strictObject` these shapes used to be. Strictness at runtime turned an added server
 * field into a visible contract rejection - a screen broken by a backend change that widened the contract rather than
 * broke it - so the detection moved here, where it fails the build instead of the shop. The walk reads the schema's
 * own shape, so it stays correct when the shape changes, and it names the path (`lines.0.added`) so a failure says
 * which field is undeclared rather than only that one is.
 *
 * The types it can walk are a closed list and anything else throws. A walk that returned `[]` for a wrapper it did
 * not know would report a clean body for a shape it never read, which is the failure mode this file exists to avoid -
 * so a `z.union`, `z.record` or `z.tuple` added to one of these schemas is a loud failure at the moment it is added,
 * and whoever adds it extends this list and the test that proves each entry walks.
 */
const unwrapped = new Set(["nullable", "optional"]);
const leaves = new Set([
  "string",
  "number",
  "enum",
  "boolean",
  "null",
  "literal",
]);

type Node = {
  def: { type: string };
  unwrap?: () => z.ZodType;
  element?: z.ZodType;
  shape?: Record<string, z.ZodType>;
};

export function undeclaredKeys(
  schema: z.ZodType,
  value: unknown,
  path = "",
): string[] {
  const node = schema as unknown as Node;
  const type = node.def.type;
  const where = path || "the root";

  if (unwrapped.has(type)) return undeclaredKeys(node.unwrap!(), value, path);
  if (type === "array") {
    if (!Array.isArray(value)) return [];
    return value.flatMap((item, index) =>
      undeclaredKeys(node.element!, item, `${path}.${index}`),
    );
  }
  if (type === "object") {
    if (value === null || typeof value !== "object" || Array.isArray(value))
      return [];
    const shape = node.shape ?? {};
    const found: string[] = [];
    for (const [key, child] of Object.entries(
      value as Record<string, unknown>,
    )) {
      const at = path ? `${path}.${key}` : key;
      if (!(key in shape)) {
        found.push(at);
        continue;
      }
      found.push(...undeclaredKeys(shape[key], child, at));
    }
    return found;
  }
  if (leaves.has(type)) return [];

  throw new Error(
    `undeclaredKeys cannot walk a "${type}" shape at ${where}: add it to the list this walk handles, and to the test that proves it walks it, so the body it guards is not left unchecked`,
  );
}

/**
 * The body with the undeclared key added at every object depth (#344).
 *
 * The asymmetry case used to add its key at the root only, so a strict object nested one level down was never handed
 * the key it would refuse - and a strict child is the #290 failure with a smaller blast radius. Widening every object
 * and every array element means the same case reaches the strict child as well as a strict root, without a second
 * classifier to keep in step with this one.
 */
export function widenEverywhere(
  value: unknown,
  key = "added_by_the_server",
): unknown {
  if (Array.isArray(value))
    return value.map((item) => widenEverywhere(item, key));
  if (value === null || typeof value !== "object") return value;
  const widened: Record<string, unknown> = { [key]: 1 };
  for (const [name, child] of Object.entries(value as Record<string, unknown>))
    widened[name] = widenEverywhere(child, key);
  return widened;
}
