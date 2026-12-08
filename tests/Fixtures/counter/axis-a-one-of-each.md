# A fixture tracker, counted by eye

Every number this file produces is written out in `TheCounterEveryFigureComesFromCountsWhatItSaysItDoesTest`. Nothing here describes the
product: it exists so the counter every published figure comes from is itself checked. Do not add a criterion without changing that test.

#### A-1. A requirement with no criterion at all, which is not a requirement to the counter.
- **State:** built: no, reviews: none
- **Open owner decisions.** None.

#### A-2. Proven, and launch-ready: nothing waiting on an owner or a reviewer.
- **State:** built: yes, reviews: none
- **Open owner decisions.** None.
- **(9) Acceptance criteria.**
  - [MET] Proved on `main` (ATest)
  - [MET] Proved in run 712 (BTest)

#### A-3. Coded, and waiting on a reviewer, so not launch-ready.
- **State:** built: yes, reviews: legal
- **Open owner decisions.** None.
- **(9) Acceptance criteria.**
  - [MET] Proved at 1a2b3c4 (tests/Unit/Ci/CTest.php)
  - [CODED] Built on gcc/r19-fixture and not yet run

#### A-4. Partial, and waiting on a decision.
- **State:** built: partly, reviews: none
- **Open owner decisions.** D-9 which market pays for it.
- **(9) Acceptance criteria.**
  - [MET] Proved in PR 12 (draft) at 9f8e7d6, so a commit outlives the run
  - [MISSING] Nothing yet

#### A-5. Not started: nothing done at all.
- **State:** built: no, reviews: none
- **Open owner decisions.** Settled.
- **(9) Acceptance criteria.**
  - [MISSING] Nothing at all
  - [MISSING] Nor this
