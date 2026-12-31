# Rules for whoever builds a part

Read [PROGRAM.md](PROGRAM.md) first, then `CLAUDE.md`, `.claude/rules` and, before drawing a page, `docs/design-system/README.md`.

**Never**
- merge, push to `main` or to another part's branch, force-push, rewrite history, deploy, or touch a live server, a live database or a real Odoo of the shops;
- make a real payment, refund, shipment, message, tax filing or invoice, or send a document to a service nobody approved;
- change anything in Premier Dash, or leave a dependency on it;
- touch keys, `.env`, `.gitignore`, Firebase files, app ids or app version numbers, or remove a feature, button, field or report that stands;
- write a secret, a customer's data, a real tax registration or a weakness that is not repaired yet into the code, the documents, a commit or a request: the repositories are public. A weakness goes into the report, by name and place;
- weaken or skip a test, or edit a hand-kept list of a guard (pinned counts, allow lists, `table-ownership.json`, golden files). The guard stays red and the exact line is proposed in the report, with its reason. A register that has a script is written again with it.

**Always**
- branch from `claude/odoo-base`; push after every finished piece; one draft request against `claude/odoo-base`, with the headings of the template;
- every ability is a switch of its own in the panel, off for every shop, and a test holds that a shop that has it off is as it was: no call, no row, no changed page or answer;
- no name, country, currency, rate or account of a shop in the code;
- Controller, Service, Repository, Model; named arguments; imports on top; words through `translate()` in every folder of `resources/lang`, truly translated, simple Arabic. Parts of the pages that stand (`x-k.*`) are used; built files come only from `scripts/build-panels.sh` and `scripts/build-look.sh`; a new page gets its row with `php scripts/design/register.php build`;
- migrations add only, can be taken back, ask `hasTable`/`hasColumn`, carry the day of the part, and run on SQLite, MariaDB and MySQL with `ONLY_FULL_GROUP_BY`; then `build_migration_register.php` and `build_migration_reliance.php` in `docs/gcc/tools`;
- tests sign a customer in as the shop does, `App\User`, not `App\Models\User`: a real customer is refused by a type a test with the other one passes;
- tests that matter: right by hand-made figures, unchanged when off, permission, one shop or company never sees another's, the same thing ten times, two at once, a cut in the middle, three decimals. What was touched is run, with `tests/Unit/Architecture` and `tests/Feature/Accounting`, in parts side by side. The whole suite is run once, later, on the joined branch. The queue of GitHub is hours long; nobody waits for it;
- an official source before a claim about Odoo or a channel. The text of Odoo's documentation is at `github.com/odoo/documentation` and its source at `github.com/odoo/odoo`, both by release. What could not be read is written down as not read;
- the page of the part, `docs/odoo/<part>.md`, says at every push what is done, what is next, and the first step for whoever goes on;
- a sensible choice that can be taken back is made and listed as a decision. A question of accounting policy, of tax or of who owns the stock is not guessed: the writing it touches stays closed, the options are written down, and the rest goes on.

**Report**, once at half way if something changes the plan and once at the end, at most 45 lines: done, not done and why, in the words of the last heading of PROGRAM.md; branch and head; tests with their numbers and what was not run; decisions; questions for the owner; proposed lines; what other parts must know.
