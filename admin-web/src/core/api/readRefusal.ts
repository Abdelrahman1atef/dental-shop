import { ApiError } from "./client";

/**
 * A refused read is a refusal, and the caller has to be able to say so.
 *
 * The shape this prevents: a read answers 403, the catch refreshes the session and returns, the rows stay empty, and
 * the screen prints "No orders match." or "No cost matches." A reader is then told something false about the shop's own
 * records, and nothing looks broken. A real server did exactly that to the shipments screen (issue #232): 403 in
 * 0.04ms, and the console said no shipment matched.
 *
 * It returns the sentence for a refusal and null for anything else, so the caller sets an error and gates its empty
 * state on there being none. The name is the rule, not the mechanism: this is what a refused read must not become.
 */
export function refusalFor(
  failure: unknown,
  t: (english: string, arabic: string) => string,
): string | null {
  if (!(failure instanceof ApiError) || failure.status !== 403) {
    return null;
  }
  return t(
    "The server refused this read, so this is not an empty list. Refresh the session and try again.",
    "رفض الخادم هذه القراءة، فهذه ليست قائمة فارغة. حدّث الجلسة وحاول مرة أخرى.",
  );
}

/**
 * The sentence a refused command gets, or null when this failure is something else.
 *
 * The same rule as `refusalFor`, one step worse: a read that says nothing shows an empty list, but a save that says
 * nothing leaves the operator believing the change may have gone through, and the next thing a careful person does is
 * press the button again. A refused save must say that nothing was saved.
 */
export function commandRefusalFor(
  failure: unknown,
  t: (english: string, arabic: string) => string,
): string | null {
  if (!(failure instanceof ApiError) || failure.status !== 403) {
    return null;
  }
  return t(
    "The server refused this change, so nothing was saved. Refresh the session and try again.",
    "رفض الخادم هذا التغيير، فلم يُحفظ شيء. حدّث الجلسة وحاول مرة أخرى.",
  );
}
