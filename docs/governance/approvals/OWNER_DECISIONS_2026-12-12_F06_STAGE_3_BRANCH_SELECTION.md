# Owner direction — F06 Stage 3 implementation branch selection

**Direction date:** 2026-12-12, 03:40 Africa/Cairo
**Selected implementation line:** [PR #3](https://github.com/Abdelrahman1atef/dental-shop/pull/3), branch `feat/f06-stage3-count-adjustment`
**Observed PR head during this port:** `4797716429a398d253e7633b69b40f292848c11f`

## Verbatim owner instruction

> **Provenance note, added 2026-12-14.** The text below is an Instinct message relaying the owner's
> choice — its own words say "وهو اللي صاحب المشروع اختاره", the project owner chose it — not a message
> the owner wrote in his own words. The heading above was written before that distinction was checked and
> overstates what this file holds. The decision the file records stands; only the attribution is corrected.

> [3:40 am, 12/12/2026] Instinct:
> انت شغال على ريبو Abdelrahman1atef/dental-shop. فيه سيشن تانية شغالة على نفس الريبو، وحصل تعارض: انت بنيت Stage 3 على branch اسمه feat/f06-stage3-implementation، وهي بنت Stage 3 على branch اسمه feat/f06-stage3-count-adjustment (PR #3).
>
> القرار: خط Stage 3 هو PR #3. صاحبه مبني على تصميم تعليق الخلاف على سطر العدّ، وهو اللي صاحب المشروع اختاره بعد ما رفض تصميم حجز اللوط. فمتبنيش Stage 3 تاني.
>
> المطلوب منك دلوقتي:
> 1. اقفل branch feat/f06-stage3-implementation، من غير merge ولا rebase عليه
> 2. راجع اللي فيه وطلّع الحاجات اللي PR #3 مش عنده، وبالذات سجلات الحوكمة والقبول (ملف قرار المالك بتاريخ 2026-12-11، ووثيقة قبول تنفيذ Stage 3)، وأي توثيق أو اختبارات زيادة
> 3. اللي يستاهل ينتقل، حطه على branch جديد من main اسمه port/<اسم الحاجة>، وافتحه PR لوحده، واذكر إنه منقول من الـbranch القديم
> 4. متلمسش PR #3 ولا الـbranch بتاعه
>
> قواعد الشغل من هنا ورايح:
> - مرحلة واحدة في وقت واحد، وbranch واحد لكل مرحلة
> - قبل أي شغل: git fetch وشوف الـPRs والـbranches المفتوحة، وتأكد إن مفيش حد شغال على نفس الحاجة
> - مفيش merge ولا push مباشر على main. كل شغل PR، والمراجعة قبل الدمج
> - أي قرار منتج (بوابة دفع، سياسة، schema) اسأل صاحب المشروع، متبنيش على تخمين
> - جوّه dental-shop بس، وممنوع تلمس أو تقرأ Almasader-Flutter
> - المرحلة الجاية بعد Stage 3 تستنى قراره

## Recorded disposition

- PR #3 is the single active Stage 3 implementation line. Its count-line dispute model is the selected design; the parallel count-dispute lot-hold variant is not to be implemented or merged.
- The 2026-12-11 owner authorization in [the historical Stage 3 implementation decision](OWNER_DECISIONS_2026-12-11_F06_STAGE_3_IMPLEMENTATION_AND_WORKFLOW.md) is preserved as the authority received at that time. This later direction selects PR #3's count-line dispute design and supersedes the alternate lot-hold design for the active implementation line.
- The parallel branch `feat/f06-stage3-implementation` is not to be merged or rebased. This port branch contains governance, workflow, and acceptance documentation only; it does not carry Stage 3 runtime code.
- The port has a separate review boundary. It neither approves PR #3's implementation nor marks F06 complete, closes an operational gate, authorizes deployment, or grants Stage 4 authority.
- Work must remain in this repository. Before starting a task, fetch and inspect open pull requests and branches. Use one branch per phase, submit changes by pull request, and wait for owner direction before a successor stage.
