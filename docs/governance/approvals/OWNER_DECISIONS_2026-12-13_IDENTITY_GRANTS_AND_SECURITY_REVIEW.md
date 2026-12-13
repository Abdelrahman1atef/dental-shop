# Owner decisions: identity grants and the daily security review

Date: 2026-12-13. Source: the owner's app chat with Instinct, message
`ingressevent-01M9REBSKRTE9FGR1WZDY0WG8Y`, 21:34:04 EET. His words, verbatim:

> اه تمام فى دول

That message answers the two questions put to him at 21:32:43 EET in the same thread
(`chatevent-01M9RE99W70000000000000000`), quoted here exactly as stored:

> 1. حسابات الموظفين تبدأ من غير أي صلاحيات، وندّي كل واحد صلاحيات شغله بس، وصلاحيات الإدارة الحساسة تفضل ليك لوحدك؟ أنا أرشح كدا.
> 2. مين يراجع سجل الأمان كل يوم، ولو ظهر نشاط مريب مين يتبلّغ الأول وبإيه؟ أرشح تبقى أنت، في قناة خاصة تختارها.

He accepted both recommendations. What that settles, and what it does not:

## 1. DEP-018 — staff permissions (F14-API-013 and its neighbours)

**Decided by the owner.** A staff account starts with no permissions at all. Each person is granted only
what their job needs, and sensitive administrative permissions stay with him alone. There is no preset role
catalogue to hand out.

**Consequence.** F14-API-013 (`PUT /admin/users/{id}/roles`) assigns `role_ids`, and the approved contract
has no operation that creates or edits a role, so "grant this person what their job needs" had no write
path. The gap is closed by a specification addition recorded here:

- A staff account gets one personal role, created by the system inside staff creation (F14-API-009). The
  role row is already the grant container, and a role per person keeps "no preset catalogue" true.
- One new owner-only operation edits that role's `permission_codes`. Its contract row and the rules it keeps
  are decided by `DR-F14-ROLE-CODES-001`
  (`docs/governance/approvals/AGENT_DECISION_DR-F14-ROLE-CODES-001_2026-12-13.md`), which this record's policy
  authorizes and which supersedes this paragraph where the two differ.

**Decided as an engineering choice, not by the owner.** Choosing a personal role per person over granting
codes straight to the user is the agent's decision, made under the owner's policy above and confirmed by
the main agent on 2026-12-13 21:35 EET. It is recorded here as the agent's decision, not as his words.

**Still open.** The new operation does not exist yet, so F14-API-013 stays closed until it ships: assigning
`role_ids` presumes roles that nothing may create.

## 2. DEP-038 — the daily security review (F14-API-018..021)

**Decided by the owner.** He is the daily reviewer of the security log and the first person told about
anything suspicious. No other recipients, and no escalation chain beyond him.

**Filled by the agent.** The channel — his app chat with Instinct — is the agent's fill, not his words: the
question he answered named "a private channel you choose", and the app chat is the private channel already
in place. If he wants another one, it replaces this without changing the record's shape.

**Consequence.** F14-API-018..021 can be built with the owner as the only reviewer, under the `PERM-20`
scope he already holds. The escalation record fixes its target to the owner and carries a delivery state.
The shape allows a second recipient and a fallback to be added later without reworking the record.

**Still open, and stated plainly so nobody reads a state as an inbox.** F13 communications has no transport
yet, so this code can only write `queued`. Nothing is delivered to anybody until F13 lands, and a
`delivered` state cannot be written by this slice. DEP-038's launch evidence (the incident test) also
remains open; it is operational evidence, not a build gate.
