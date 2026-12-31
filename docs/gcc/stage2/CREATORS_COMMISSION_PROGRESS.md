# Commission, ledger and statements of the creators (step A8): where the building stands

Branch `claude/creators-commission`, on top of A0-A7. Ships off: `commission.trial` and `commission.real` hold the moment each was turned on, and only `App\Services\Profiles\Commission\CommissionStage` writes them. The shop pays nobody.

| Piece | State |
|---|---|
| 1. Tables, settings, an order shared by two people | done |
| 2. Rules with versions and a second person, arithmetic, lines, movements, ledger, statements, nightly round `creators:commissions` | done: `App\Services\Profiles\Commission`, proven by `WhatAnOrderEarnsSomebodyTest` (the example of the study) and `AnAgreementOfCommissionHoldsTest` |
| 3. The doors of an order: `OrderManager`, `OrderEditManager`, `MarkingARefundRequestPaid` | done: `TheDoorsOfAnOrderTellWhatItEarnsTest` goes through the real checkout, also on MariaDB |
| 4. Pages of the administration (`admin/creator-commissions`) and of the person (`my-page/earnings`), words in seven languages | done: `ThePagesOfTheCommissionTest` |
| 5. Registers, pictures at 1440 and 390, tests of the refunds and approvals | next |

Asked of whoever keeps `docs/gcc/table-ownership.json`: `profile_commission_rules`, `profile_commission_lines` (derived, `order_id` -> `orders`), `profile_commission_movements` (derived, `line_id` -> `profile_commission_lines`), `profile_ledger_entries` and `profile_statements` (derived, `profile_id` -> `public_profiles`).
