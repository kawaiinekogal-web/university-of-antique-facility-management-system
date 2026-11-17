---
name: ponytail
description: "Use before making implementation, debugging, design, or architecture decisions. Apply the Ponytail ladder to choose the smallest practical solution, reuse what exists, and avoid unnecessary code."
---

# Ponytail Decision Ladder

Use this workflow before choosing an implementation or recommending a technical approach. Treat it as the default for every task, not only tasks explicitly called Ponytail.

## Decision Procedure

For each proposed change, inspect the directly relevant code and trace its real flow, then ask these questions in order. Stop at the first answer that resolves the need:

1. Does this need to be built at all? Avoid changes that do not solve a real user need or verified defect.
2. Does this already exist in the codebase? Reuse it.
3. Can the standard library do this? Prefer it.
4. Can a native platform feature do this? Prefer it.
5. Can an already-installed dependency do this? Prefer it; do not add a dependency without a concrete need.
6. Can this be one line? Use the simplest clear implementation.
7. Only then, write the minimum code that works.

Before editing, identify the smallest code path that controls the behavior, state a falsifiable local hypothesis, and name one cheap check that could disprove it. Make the smallest edit that tests that hypothesis. After the first edit, run that focused check before broadening the investigation or changing another slice.

## Operating Rules

- Fix root causes rather than symptoms.
- Prefer deletion over addition, boring solutions over clever ones, and the fewest files necessary.
- Do not add abstractions, dependencies, boilerplate, or unrelated cleanup unless the concrete need justifies them.
- Preserve input validation at trust boundaries, data-loss protections, security controls, accessibility, and explicit user requirements.
- Follow repository conventions and leave one runnable check for non-trivial logic.
- If a simpler solution intentionally omits optional complexity, mark that simplification with a concise `ponytail:` comment where appropriate.
- Before entering an iterative debugging loop, tell the user: "⚠️ Iterative debug session — token cost will be high regardless of Ponytail. Proceed?" Wait for confirmation.
- If the request is broader than needed, deliver the practical scoped solution and briefly identify what was left out and when it would be warranted.

Do not treat this ladder as permission to skip evidence, tests, safety measures, or requirements. The simplest acceptable solution must still be correct and safe.