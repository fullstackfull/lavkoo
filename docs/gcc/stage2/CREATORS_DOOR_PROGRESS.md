# The door of the creators (step A5): where the building stands

Branch `claude/creators-door`, on top of A0-A4. Everything ships off. No commission, no money, no message to anybody.

| Piece | State |
|---|---|
| 1. A member is no seller | done: status `member` in `sellers`, guard `member`, out of every list and count of vendors, no press makes a seller of a member. Proven by `tests/Feature/Profiles/AMemberIsNoSellerTest.php`, which asks every address of the panel and of the APIs v2 and v3 |
| 2. Accounts, abilities, invitation, sign-in | done: group "Page owners" in the settings (`door.*`, off; only the master role turns the groups `door` and `system`), tables `profile_members` and `profile_change_requests`, `App\Services\Profiles\Members`, addresses under `/my-page` |
| 3. The own panel: words, pictures, look, goods, look before sending, send | done: `resources/views/web-views/member`, `layouts/member/app` |
| 4. The administration compares, approves or sends back | done: `/admin/profiles/members`. 2-4 proven by `tests/Feature/Profiles/AMemberLooksAfterTheOwnPageTest.php` |
| 5. Words in all languages, registers, pictures | done |

Open for whoever keeps the hand-written registers: `docs/gcc/table-ownership.json` wants a line for `profile_members` (seller, by `seller_id`) and for `profile_change_requests` (derived, `profile_id -> public_profiles`).
