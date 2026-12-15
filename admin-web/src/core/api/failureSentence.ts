import { ApiError } from "./client";

/**
 * The sentence a failed read earns, chosen from what actually failed.
 *
 * "Could not load" invites a retry, and a contract rejection cannot be fixed by retrying: the server answered, and the
 * answer was not the shape this screen reads. #257 is the case that produced this - a 200 whose body the panel could
 * not decode, reported as a failed load, so the one fact that mattered (the server and the screen disagree about the
 * shape) was the one fact the screen did not say.
 *
 * The generic sentence stays for everything a retry can help with: a network failure, a 500, a timeout.
 */
export function failureSentence(
  failure: unknown,
  t: (english: string, arabic: string) => string,
  genericEnglish: string,
  genericArabic: string,
): string {
  if (failure instanceof ApiError && failure.kind === "contract") {
    return t(
      "This screen could not read what the server sent, and trying again will not change that. It needs an update.",
      "تعذر على هذه الشاشة قراءة ما أرسله الخادم، ولن يغيّر التكرار ذلك. تحتاج إلى تحديث.",
    );
  }
  return t(genericEnglish, genericArabic);
}
