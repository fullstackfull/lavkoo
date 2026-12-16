<!--
  Requirement M2-V1: every existing feature is classified BEFORE it is designed. The class is read from
  docs/gcc/REUSE_CLASSIFICATION.md, which is the key to Discovery-01 report 04; this template asks for it,
  and asks where it was recorded, because a class decided while writing the pull request is not a class
  that came first. tests/Unit/Ci/ReuseClassificationIsTheSixClassesTest reads this file.
-->

## Reuse class

Which of the six does this change work on? One box.

- [ ] **Reuse As-Is** — it stays as it is; neither its meaning nor its contract changes
- [ ] **Extend Existing** — it stays and is extended by compatible additions
- [ ] **Refactor Carefully** — it is restructured internally, behind characterization tests of the current Saudi behaviour
- [ ] **New Capability Required** — it does not exist in the tree today
- [ ] **Dependent on Open PR** — it depends on work whose state is unsettled
- [ ] **Unknown / Requires Verification** — its class is not yet a decision

**Where the class was recorded, and when:**
<!-- The report-04 line, the tracker row or the document that carries it, with its date. "Decided here" is an
     answer too, and it means this change is designing against a class nobody had settled -- say so plainly. -->

## What this changes

<!-- What is different afterwards, in the words a person using the shop would use. -->

## What it does not do

<!-- Scope this change refuses: a switch left off, a migration not run, a decision reserved to the owner. -->

## Evidence

<!-- The tests that were run and what they reported; the mutations that proved each new assertion bites. A
     test that was never seen red proves nothing. -->
