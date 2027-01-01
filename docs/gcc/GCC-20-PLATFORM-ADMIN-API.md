# GCC-20 — Platform admin API: level 1 (monitor) and level 2 (daily operations)

**Status:** implemented on a feature branch, switched off by default and dormant until its migrations run. Level 1 reads; level 2 is the six acts of section 5a, which the owner
authorised on 2026-12-20, and the daily management and theme drafts of section 5b, which the owner asked for on 2026-12-25; **level 3 is not authorised, and nothing of it is built**. Not release ready: the review gates at the end of this
document apply (GCC-20 privileged authentication needs a security review before merge or release, `AUTONOMOUS_DEVELOPMENT_CHARTER.md` section 5).
**This document is the contract the Flutter seller-app shell is built on.** Business requirement: [GCC-20-SUPER-ADMIN-MOBILE.md](./GCC-20-SUPER-ADMIN-MOBILE.md).

**Phase 2, delivery 1 (this revision): multi-factor authentication and session management.** Signing in takes a second factor by default (a TOTP code, or a one-time recovery
code), and a session has an idle timeout and a limit on how many may be open at once. What changes for the seller app, in one place: sections 5 (the sign-in is now two steps, there is
a new `POST /auth/mfa`, `GET /me` and `GET /sessions` gain members, `DELETE /sessions` ends every other session) and 3 (the runbook). Everything else of level 1 is as it was.

**Phase 2, delivery 2 (this revision on top of it): grants that can end and be narrowed to parts of the API, a tamper-evident audit trail, and the isolation tests.** What changes for the
seller app: `GET /me` gains `capabilities` and `grant_expires_at`; a part of the API the grant does not include answers a new `403 capability_not_allowed`; a grant that has ended is the
same 401 as any other refusal. The rest is for the operator (section 3: the grant options, `list`, and the audit commands `audit:verify` and `audit:prune`) and for the reviewer
(section 7 and the tests of section 11).

**With the staff country scopes (GCC-14c) of the admin panel (section 12).** An admin who is also a restricted employee reaches only the markets of their grant that the staff scope leaves
them, while `GCC_STAFF_COUNTRY_SCOPES` is on. What changes for the seller app is a value, never a shape: `markets` is shorter, and `scope` is `restricted` for an employee whose grant names every
market. While that switch is off, for the master admin and for an employee with no row, nothing changes at all.

## 1. What it is

A small JSON API under `/api/platform-admin/v1` with which the platform owner, signed in to the seller app as an **admin**, watches all six markets: whether each market is
open and legally ready, how many orders each has and in which state, what is waiting to be fulfilled, refund requests, stock at zero, low or past zero, the stock held for orders and
the division of a pooled stock, alerts, and an audit trail of
what the API itself did.

It is a **separate principal**. It is not a seller, a seller staff member, a seller API key, a customer, or an admin who happens to be signed in to the web panel:

| Caller | Can it use this API? | Can it become a platform admin? |
|---|---|---|
| Seller owner, seller staff, seller API key | No: their tokens are never looked at here | No: no route of the seller API, and nothing a seller sends, creates a grant or a platform token |
| Customer (Passport token or session) | No | No |
| Admin signed in to the web panel | No: the panel session is not a credential here, not even one opened with the same second factor | Only through the sign-in of this API, and only with a grant |
| Admin with a grant | Yes, with a token from `POST /auth/login` | Already is one |

How it is kept apart: its own sign-in endpoint, its own token table (`platform_admin_tokens`), its own middleware, no seller middleware, no seller table, no `Auth` guard, no
Passport (`ReverseIsolationTest` scans the code for these). The identity is the admin's own e-mail and password, checked against the `admins` table **without starting a session**.
Which admin may use it is decided by a row in `platform_admin_grants`, written only by a console command an operator runs on the server. There is no hard-coded admin id (not
admin 1), no e-mail allow-list and no flag the client sends. A grant is made for one admin **row**: it remembers the id and the creation time of the row, and a different row that
merely comes to carry the same id (a deleted admin whose id is reused, a restored dump) is not that admin and gets no access. A grant may also **end on a day** and may be limited to
some **capabilities** (parts of the API): a viewer who is to see only the alerts is given only those.

Level 1 only reads. The only things it writes are its own session rows (sign-in, sign-out, ending a session, the time a session was last used), its sign-in challenges, the
counters of its limits and its own audit lines. **Level 2 adds the acts of daily operations** (sections 5a and 5b), each behind a capability of its own, a grant of level 2 and a second
factor proved minutes ago. **No HTTP route can enrol, reset or weaken a second factor**: that is done only by the console commands of section 3.

**The web panel can ask its highest role for the same factor** (`GCC_ADMIN_SECOND_FACTOR`, off as it ships; the owner's decisions of 2026-12-24). It is one factor with two doors: a code
spent at one is spent at the other, the lockout counts both, and resetting it on the server ends both. The two sessions stay apart: neither opens the other.

## 2. The flag and the three states

`config/gcc.php`, block `platform_admin`. Environment: `GCC_PLATFORM_ADMIN_ENABLED` (default `false`), `GCC_PLATFORM_ADMIN_TOKEN_TTL_MINUTES`,
`GCC_PLATFORM_ADMIN_LOGIN_ATTEMPTS_PER_MINUTE`, `GCC_PLATFORM_ADMIN_REQUESTS_PER_MINUTE`; the window and the alert thresholds are configuration only.

| State | What every route of the API does |
|---|---|
| Flag off (default) | **404, exactly the answer of a route that does not exist** (same status, same message, same headers), before the database, the cache, the limiter or any other service is touched. Verified with a query listener: zero statements. Only a real boolean `true` switches it on: `"1"`, `"yes"` and `1` do not. |
| Flag on, migrations not run | **503** `platform_admin_unavailable`, one stable JSON body, no write anywhere, no 500. One missing table or column of the API's migrations is enough. |
| Flag on, migrations run | Serves. |

Whatever the state, nothing an existing API answers changes: `ReverseIsolationTest` compares the seller sign-in, the seller API's refusal, the customer API's refusal and the
storefront list with the API on and off, and the routes of every other API are asked with and without a platform token and answer identically.

A request for another HTTP method on the same path answers the router's own 405 whatever the flag says, because the path is registered for the method that exists. Only the
routes of the API answer 404 while it is off.

**The second switch (not a fourth state).** `GCC_PLATFORM_ADMIN_MFA_REQUIRED` (`gcc.platform_admin.mfa.required`) decides whether a sign-in takes a second factor. It is **true by
default and fails closed**: only a real boolean `false` (the environment values `false`, `0`, `off`, `no`) switches it off; a value that is not a boolean at all, such as a typo, leaves it
on. False is for staging only: the sign-in is then exactly the level 1 sign-in (one step, the answer is byte for byte the one of section 5), and `gcc:platform-admin:grant` prints a warning
every time it is run while the switch is off. It changes nothing while `GCC_PLATFORM_ADMIN_ENABLED` is off.

The other numbers of this revision are configuration in the same block (`gcc.platform_admin.mfa.*` and `gcc.platform_admin.session.*`). A value that makes no sense (zero, negative, text) is the default, and the ones that
weaken a protection when they grow have a ceiling that nothing configured can lift:

| Environment | Default | Ceiling | What it is |
|---|---|---|---|
| `GCC_PLATFORM_ADMIN_MFA_REQUIRED` | `true` | n/a | Whether a sign-in takes the second factor (above) |
| `GCC_PLATFORM_ADMIN_MFA_CHALLENGE_TTL_MINUTES` | 5 | 15 | How long a challenge is good for |
| `GCC_PLATFORM_ADMIN_MFA_MAX_CHALLENGE_ATTEMPTS` | 5 | 10 | Tries a challenge allows before it is consumed |
| `GCC_PLATFORM_ADMIN_MFA_LOCKOUT_FAILURES` | 10 | 20 | Wrong or replayed codes of one admin that lock the second step |
| `GCC_PLATFORM_ADMIN_MFA_LOCKOUT_MINUTES` | 15 | 60 | The window those failures are counted in, and how long the lock lasts |
| `GCC_PLATFORM_ADMIN_SESSION_IDLE_MINUTES` | 60 | 1440 | Unused for this long, a session is over |
| `GCC_PLATFORM_ADMIN_SESSION_MAX_CONCURRENT` | 5 | 20 | Open sessions of one admin; a new one ends the oldest beyond this |
| `GCC_PLATFORM_ADMIN_ACTS_PER_HOUR` | 240 | 1000 | Acts of daily management (section 5b) of one admin in an hour, all of them together |

**The alert push has a switch of its own and ships off** (`gcc.platform_admin.alerts.push`; what it does is under the `devices` routes of section 5). Three things have to be said
before an alert is told to a phone, and all three are the owner's:

| Environment | Default | What it is |
|---|---|---|
| `GCC_PLATFORM_ADMIN_ALERT_PUSH` | `false` | Whether the alerts that stand are told to the operators' phones. Off, the task is not on the clock, and it sends nothing when somebody runs it by hand |
| `GCC_PLATFORM_ADMIN_ALERT_PUSH_SEVERITIES` | empty | Which severities are told, separated by commas (`info`, `warning`, `critical`). Any other word names nothing, and naming none is off |
| `GCC_PLATFORM_ADMIN_ALERT_PUSH_PROJECT` | empty | The push project they are sent through. Empty is off |

**Whatever they say, nothing leaves the server today**: the transport that is bound (`PlatformAdminPushIsNotConfigured`) speaks to no push service. To reverse, set the switch to
`false`: the next run is not made. An alert that still stands is not told again if it is switched on once more.

## 3. Operator runbook

All of it is run on the server by an operator. **No HTTP route can create, widen or revoke a grant.** Nothing here touches production data by itself; follow the deployment
process of the platform for migrations and configuration.

### Before the first use

1. Merge and deploy the code. With the flag off nothing changes.
2. **Look at `admins.id` (informational: the migration does not depend on it).** `platform_admin_grants.admin_id` is tied to `admins.id` by a foreign key with `ON DELETE CASCADE`
   when the real column can be referenced, and the migration checks that itself: `BIGINT UNSIGNED` on an InnoDB table (MySQL and MariaDB). The installation dump that creates `admins`
   is not in this repository, so `SHOW CREATE TABLE admins` tells you beforehand which case you are in. If the key cannot be made (another type or engine, no `admins` table, or the
   database refuses it for any other reason) **the migration still succeeds**: it creates the table without the key and writes one warning to the application log that says why.
   Nothing else changes, because a grant is tied to the admin row it was made for by a fingerprint, not by the key (see "Deleting an admin who holds a grant" below).
3. Run the migrations of the API: `2026_11_27_100000_create_platform_admin_grants_table`, `..._100100_create_platform_admin_tokens_table` and `..._100200_create_platform_admin_audit_logs_table`
   (level 1), and the three of the second factor: `2026_11_29_100000_create_platform_admin_mfa_factors_table`, `..._100100_create_platform_admin_mfa_challenges_table` and
   `..._100200_add_mfa_method_to_platform_admin_tokens_table`. They only add tables and one nullable column. Rolling them back drops what they added and nothing else; roll all of them back
   together, newest first (the tokens, the factors and the challenges have a foreign key to the grants table, which MySQL refuses to drop while it is referenced). None of the new tables
   has a foreign key to `admins`: a factor and a challenge hang off the grant, which carries the conditional key of step 2, so deleting an admin takes them away exactly when it takes
   the grant away. Delivery 2 adds three more, all additive: `2026_11_30_100000_add_expiry_and_capabilities_to_platform_admin_grants_table` (two nullable columns),
   `..._100100_add_hash_chain_to_platform_admin_audit_logs_table` (two nullable columns) and `..._100200_create_platform_admin_audit_chain_tables` (the tail of the chain and the checkpoints
   of a prune). Until all nine have run, a switched-on API answers 503 (section 2).
4. **Behind a proxy or a load balancer, set `TRUSTED_PROXIES`** (`config/trustedproxy.php`) so that the address the API sees is the client's. The sign-in and request limits count
   addresses; if every client arrives as the proxy's address they share one limit.
5. Grant access, enrol the second factor, then switch the flag on:

```
php artisan gcc:platform-admin:grant 7 --confirm-owner                                          # admin 7 is the platform owner: every market, every capability, no end
php artisan gcc:platform-admin:grant 12 --countries=KW,AE --capabilities=overview,alerts \
    --expires=2027-03-31                                                                         # admin 12: Kuwait and the Emirates, those two parts, until the end of 31 March 2027
php artisan gcc:platform-admin:grant 13 --countries=KW --level=2 --capabilities=alerts,alert_acknowledgement \
    --owner-approval="where the owner's approval of this grant is written"                       # admin 13: level 2, and of its acts the one that is named
php artisan gcc:platform-admin:mfa:enroll 7                  # prints the secret, the otpauth URI and ten recovery codes, ONCE
php artisan gcc:platform-admin:mfa:confirm 7 123456          # the first code the admin's authenticator app shows: only now is the factor active
GCC_PLATFORM_ADMIN_ENABLED=true                              # then clear the configuration cache the way the deployment does
```

   With `GCC_PLATFORM_ADMIN_MFA_REQUIRED` at its default (true) **an admin without a confirmed factor cannot sign in at all**: the sign-in answers the same 401 as any failure. Enrol every
   admin who holds a grant before they try.

### Day to day

| To do | Command | What it does |
|---|---|---|
| Make a platform owner | `gcc:platform-admin:grant {admin_id} --confirm-owner` | Every market, every capability, no end. **A grant with no `--countries` is a grant for every market, and the command refuses it unless `--confirm-owner` says that is meant.** Refuses an unknown admin, an **inactive admin (status must be exactly 1, the first admin included)**, and any level but 1 and 2. |
| Restrict, narrow or widen | `gcc:platform-admin:grant {admin_id} --countries=KW,AE` | The grant is updated in place. Codes are case-insensitive, deduplicated and stored in configuration order. An unknown code, or a list with no code in it, is refused and nothing is written. `--confirm-owner` together with `--countries` is refused: it says the opposite. |
| Limit to parts of the API | `... --capabilities=overview,alerts` | Of the capabilities listed below (case-insensitive, deduplicated, kept in that order). Leaving it out is the first five, `overview`, `markets`, `alerts`, `audit` and `sessions`, and none of the others. An unknown name, or a list with none in it, is refused. |
| Let somebody do daily operations | `... --level=2 --capabilities=alert_acknowledgement,... --owner-approval="..."` | The acts of sections 5a and 5b that the capabilities name and no others: a level 2 grant that names none of them reads what level 1 reads. **Every grant above level 1 needs the owner's approval named, whatever the countries.** `--owner-approval` says WHERE it is written (a document and its heading, a ticket, a dated message; at most 255 characters). Without it nothing is written, and it is asked for each time the grant is made again. It is kept on the audit line. `--confirm-owner` still means every market and nothing else, so level 2 for every market needs both. The option is refused beside level 1, which it says nothing about. **Level 3 is refused with an approval as without one.** |
| Give it an end | `... --expires=2027-03-31` | The grant is good through the end of that day (23:59:59 in the time zone the platform stamps its rows in, the one of section 9, point 10), and then it is no grant. A date that has passed, or anything that is not `YYYY-MM-DD`, is refused. Leaving it out is no end. |
| Look at the grants | `gcc:platform-admin:list` | Every grant: the admin, the markets, the capabilities, the end, and its state (`active`, `revoked`, `expired`, `admin inactive`, `admin row replaced`, `admin missing`). While the staff country scopes are on and enforced it adds two columns: the countries the staff scope restricts the admin to, and the markets that leaves them (section 12). Read only. |
| Tell the phones what stands | `gcc:platform-admin:alerts:push` | Every fifteen minutes on the clock **while the push of section 2 is on**, and never otherwise. Tells each alert of the named severities once while it stands, and prints how many stand, how many were told and how many the push service refused, with the phones it would not move and the alerts held back because of them (exit 1 if there is any of these, and the next run tries again). Off, or with a severity or the project not named, it says that nothing was sent. Until `2027_02_21_172600_create_platform_alert_pushes_table` and `2027_02_21_172700_add_what_is_unsettled_to_platform_admin_devices_table` have run it refuses: it could not remember what it told, nor which phone is still to be taken off a topic. |
| End a stolen or lost token | `gcc:platform-admin:revoke-tokens {admin_id}` | Every session of that admin ends at once; the grant stays, so they can sign in again. |
| Take access away | `gcc:platform-admin:revoke {admin_id}` | The grant is revoked and every session ends. Revoking twice is harmless and keeps the first time. |
| Give it back | `gcc:platform-admin:grant {admin_id} ...` | A revoked grant is reactivated, and any session that survived a hand edit is ended first. |
| Enrol the second factor | `gcc:platform-admin:mfa:enroll {admin_id} [--replace]` | Needs an active grant. Creates a **pending** factor and prints, once, the secret (base32), the otpauth URI and ten recovery codes. Refuses when the admin already has a factor, pending or active, unless `--replace`, which removes it first and ends the admin's sessions and challenges. |
| Activate it | `gcc:platform-admin:mfa:confirm {admin_id} {code}` | The code the authenticator app shows for the secret just entered. Only a confirmed factor counts at sign-in. A wrong code changes nothing. |
| Lost phone, lost codes | `gcc:platform-admin:mfa:reset {admin_id}` | Removes the factor (secret and recovery codes), ends every session and every challenge of the admin. They enrol again. |
| Look | `gcc:platform-admin:mfa:status [{admin_id}]` | For every grant (or one admin): the state of the factor, when it was activated, how many recovery codes are left, whether its secret can still be read with the current key, and how many open sessions passed the second factor and how many did not. Never a secret. |
| Check the trail | `gcc:platform-admin:audit:verify` | Walks the whole audit trail and its chain of hashes. Exit 0 prints how many lines it read and **the hash of the newest, which is worth writing down somewhere else**; exit 1 names the first line that is broken. Read only. |
| Cut the trail | `gcc:platform-admin:audit:prune --days=N --confirm` | The **only** way a line leaves the trail, and never scheduled. `N` is a whole number of at least 1. Removes the run of lines from the start of the trail that were all written more than N days ago (a newer line ends the run, and **the newest line is never removed**), after a verification that must pass, and keeps a checkpoint that carries the hash of the last line removed so that `audit:verify` still passes. **Refused while a country keeps the trail without end, and with an `N` shorter than the longest period a country has recorded** (the operating rules of the panel, "How long records are kept"; as shipped every country keeps it without end, so nothing can be cut). Without `--confirm` it only says what it would remove. |

Each of these writes one audit line (`grant.created`, `grant.updated`, `grant.reactivated`, `grant.revoked`, `tokens.revoked`, `mfa.enrolled`, `mfa.confirmed`, `mfa.confirm_failed`, `mfa.reset`, `mfa.status`, `audit.pruned`)
with what the grant was before and after where there is one (the level, the markets, the capabilities and the end), and, for a grant above level 1, where the owner's approval is written (`owner_approval`). **The lines of every command that changes something carry the identity of the operator**: the operating system user and the host name of
the machine the command ran on (`context.operator.user`, `context.operator.host`), and `source: "console"`; never a secret. The commands work whether the flag is on or off, and each tells the operator to run the migrations
if the tables are missing instead of failing. `gcc:platform-admin:grant` also says, after it succeeds, when the admin has no confirmed factor yet (and that they cannot sign in until
they have one), and warns every time it runs while `GCC_PLATFORM_ADMIN_MFA_REQUIRED` is off. While the staff country scopes are on and enforced it also says, as advice and without changing anything, when the staff scope of the admin
leaves them fewer markets than the grant gives (section 12).

### Capabilities and expiry

* **Capabilities** are the parts of the API a grant includes: `overview`, `markets`, `alerts`, `audit`, `sessions`, `health`, `reports`, `export`, `orders`, `returns`, `products`, `inventory`, `sellers`, `logistics`, `configuration`,
  and the six of level 2, `support_assignment`, `stock_reviews`, `alert_acknowledgement`, `market_notes`, `market_settings`, `seller_task_approvals` (section 5a),
  then `market_readiness`, and the twenty-one of daily management and theme drafts, `own_products`, `product_drafts`, `product_words`, `product_pictures`, `product_visibility`, `order_steps`, `support_status`, `banners`, `banner_drafts`, `banner_words`,
  `banner_pictures`, `banner_visibility`, `coupon_drafts`, `campaign_drafts`, `themes`, `theme_drafts`, `theme_starts`, `theme_additions`, `theme_words`, `theme_arrangement`, `theme_look` (section 5b),
  and the nineteen of the owner's decision of 2026-12-26, `product_details`, `product_figures`, `product_prices`, `product_stock`, `offers`, `offer_drafts`, `offer_changes`, `offer_products`, `offer_switch`, `coupons`, `coupon_changes`, `coupon_switch`,
  `product_sets`, `product_set_drafts`, `product_set_changes`, `product_set_switch`, `theme_versions`, `theme_publication`, `theme_restoration` (section 5c).
  **A grant with none named has the first five and NONE of the others.** That rule is the one thing to read twice: naming none meant "all" when the list was fixed, and a growing list would hand an operator trusted with yesterday's API
  tomorrow's the moment a release shipped, so every capability added after the first grant was made is in `PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT` and has to be named. Health reads payment and integration failures; reports and exports reach
  money and take rows off the platform; the four lists name rows an operator may then go looking for. Each of those is a decision rather than an inheritance.
  They are enforced by the route, before the controller: `GET /overview` and `GET /figures` need `overview`, `GET /markets` needs `markets`, `GET /alerts` needs `alerts` (and so do the three `devices` routes, since a phone that receives the alerts is part of them, and `GET /alerts/{id}`, which asks for the capability of each kind of entity besides),
  `GET /audit-logs` needs `audit`, `GET /sessions`, `DELETE /sessions` and `DELETE /sessions/{id}` need `sessions`, `GET /health` needs `health`, `GET /reports` needs `reports`, `GET /exports/orders` needs `export`, and the four drill-down lists
  need `orders`, `returns`, `products` and `inventory`; `GET /sellers`, `GET /logistics` and `GET /configuration` need the capability of their own name.
  Nothing else is gated: **`GET /me`, `POST /auth/logout` and `POST /auth/step-up` are always allowed**, so the app can always read what the admin may do, prove the second factor again and sign out. A request for a part the grant does not include is
  `403 capability_not_allowed` (section 4), is audited like any other request, and reads nothing. What `GET /me` says is what the server enforces, in the order of the list above; a value in the grant that is not one of them is ignored, and a value
  that cannot be read as a list means no capability at all rather than every one.
* **Expiry.** A grant may end on a day. Once it has, it is no grant: a sign-in with it is the uniform 401 (`expired_grant` in the log and the trail), and the first request of a session of that admin after that moment is the uniform 401 **and ends every open
  session of the admin** (`session.grant_expired`). The next day's `grant` command with a new `--expires` gives it back; nothing about it needs a revoke. The platform owner is just as subject to it as anybody.
* Each run of `grant` sets the whole grant: what it leaves out is the default (every market, which needs `--confirm-owner`; every capability; no end). It says what the grant now is, and the audit line says what it was.

### The audit trail

`platform_admin_audit_logs` is append only and **tamper evident**.

* **A chain.** Every line carries `prev_hash`, the hash of the line before it, and `hash`, the SHA-256 of a canonical JSON of its own content (the admin, the action, the market, the session, the address, the user agent, the context with its keys sorted, the time
  it was written, and `prev_hash`). Changing a line, removing one from the middle, or adding one that did not come from the writer, breaks the chain at that line. The first line of the chain follows a fixed starting value. A line written before the chain began has no
  hash and is read as older than it; an unhashed line that turns up after hashed ones is a break.
* **A tail.** The writer holds one row (`platform_admin_audit_tail`: the id and the hash of the line written last) for the duration of a write, which is what makes two writers take turns, and what lets `audit:verify` see that the newest lines are still there.
  **If that row is missing the writer refuses to write**: a line is never chained to nothing, so a request that must be audited fails closed and a console command that audits its change does not make it, until the row is restored (from a backup of the table, or by rolling back and running again the migration that makes it, which starts it from the newest hashed line: do that only after `audit:verify` and the record you keep of its head hash say no line is missing).
  A transaction that writes a line holds the tail until it ends, so the tail is the last thing any transaction takes (factor, grant, challenge, then tail); one that is nevertheless chosen as the victim of a deadlock is done again, up to three times.
* **Nothing edits or deletes through the application.** The model refuses to update or delete a line, and so does a query built on it. A line leaves only by `audit:prune`, which works on the table directly.
* **`audit:verify`** reads every line in order, and the checkpoint if there is one, recomputes each hash and compares each `prev_hash`, then compares the end of the trail with the tail. It exits 0 and prints the number of lines and the hash of the newest, or exits 1 and names the id of
  the first line that is wrong and why. **A person with write access to the database can rewrite the whole chain from some point on and recompute the hashes**: the chain is evidence against changes nobody meant to hide, and against clumsy ones; it is not proof against the
  administrator of the database. Write down the id and the hash `audit:verify` prints (or send them to where the database's administrator cannot reach), at the interval the owner decides: a later `audit:verify` that still finds that line with that hash proves the trail up to it was not rewritten.
* **`audit:prune`** is the only way lines leave, and it is never scheduled (a test says so). It refuses to run while a country keeps the trail without end, or for longer than `--days` (`App\Services\Retention\HistoricalRecords`), and while the trail does not verify (the evidence of a break is not to be cut away), takes the lines that are older than `--days` from the start of the trail (a newer line ends the run, and the newest line is never taken), writes a
  checkpoint (the id and the hash of the last line removed, how many, when, and who ran it), removes them in the same transaction, and then writes its own line, `audit.pruned`, into the chain. After it, `audit:verify` starts from the checkpoint: the first line that is left must follow the hash it holds.
  Without `--confirm` it removes nothing and says what it would. **How long to keep the trail is recorded for each country in the operating rules of the panel** (the owner's decision 7 of 2026-12-24); a country that has recorded nothing keeps it without end, so until all of them have, nothing is ever removed.
* **A time zone assumption.** The time a line was written is part of what is hashed, as the database gives it back. It is the same string whatever the time zone of the PHP process is, but it changes if the session time zone of the database server changes between the writing
  and the checking (a MySQL `TIMESTAMP` column is read through that zone): `audit:verify` would then report the first line as broken. Keep the server's zone fixed.

### The second factor

* **What it is.** A time-based one-time password (RFC 6238: HMAC-SHA-1, 6 digits, 30 seconds) shown by any authenticator app, and ten one-time recovery codes. A code is accepted when it is
  the code of the current 30-second step or of the step before or after it (so a phone whose clock is up to 30 seconds off still works), **once**: the step of the last accepted code is
  kept for each admin and a code of that step or of an older one is refused. Two sign-ins in the same 30 seconds therefore need two different codes; the second waits for the next one.
* **The secret** is 160 random bits, shown once by `mfa:enroll` as base32 and stored encrypted with the application key. **The recovery codes** are ten of `xxxxx-xxxxx` (ten characters from
  the 31 of the letters without `i`, `l` and `o` and the digits 2 to 9; typing them in any case, with or without the hyphen, works), shown once and stored only as an HMAC-SHA-256 under a key derived from
  the application key. A recovery code works once. Neither the secret, a code, nor anything derived from them is written to a log, to the audit trail, or to any answer of the API.
* **Custody is the operator's.** `mfa:enroll` prints to the operator's terminal and nowhere else. Hand the secret and the codes to the admin over a channel the owner trusts, and have the admin
  keep the codes apart from the phone. Type the secret into the authenticator app by hand: do not paste the otpauth URI into an online QR generator, because the secret would leave the server.
* **Changing `APP_KEY` makes every factor unreadable** (the secret cannot be decrypted, the recovery codes no longer match): no admin can then pass the second step, which fails closed, and
  `mfa:status` says `unreadable`. Reset and enrol again after rotating the key.
* **Lockout.** Ten wrong or replayed codes for one admin within 15 minutes (whatever challenge or address they came from; the window starts at the first of them) lock that admin's second
  step for the rest of the window. A lockout is one audit line (`auth.mfa_locked`). The numbers are `GCC_PLATFORM_ADMIN_MFA_LOCKOUT_FAILURES` (10, at most 20) and
  `GCC_PLATFORM_ADMIN_MFA_LOCKOUT_MINUTES` (15, at most 60). A person who knows the password can lock the admin out for the window by guessing: that is the price of a lockout; changing the
  password ends their access, and the audit lines show it.
* **Staging only:** `GCC_PLATFORM_ADMIN_MFA_REQUIRED=false` (section 2). It is not a way to roll the second factor out: when the switch is turned back on, **a session that did not pass the second factor is
  no longer a session** (the next request is the uniform 401), however it was opened, and an admin without a confirmed factor cannot sign in.

### Rotating and revoking

* A token lives 480 minutes by default; the configured value is never more than 1440 and a value below 1 is the default. A session cannot be extended: the app signs in again.
* **Idle timeout.** A session that has not been used for 60 minutes (`GCC_PLATFORM_ADMIN_SESSION_IDLE_MINUTES`, at most 1440) is over: its next request is the uniform 401 and ends the
  session (`session.idle_ended` in the trail). The time of last use moves at most once a minute, so idleness is measured to the minute; a session that was never used counts from the moment it was opened.
* **At most 5 open sessions per admin** (`GCC_PLATFORM_ADMIN_SESSION_MAX_CONCURRENT`, at most 20). When a sign-in would make one more, the oldest open sessions are ended to make room
  (`session.evicted`: one line for each session that was ended, which names it as the line's `token_id` and, in its context, the session that made room (`by_token_id`) and the limit). Sessions already ended, expired or idle do not count,
  and two sign-ins of one admin at once cannot both find room (the grant is held while they are counted).
* **Any change of the admin's password, made anywhere, ends every one of that admin's sessions on the next request, and a sign-in that was waiting for its second factor cannot be completed.** A session remembers the SHA-256 of the password hash it was
  opened with. (A rehash of the same password, which Laravel does when the hashing cost changes, counts as a change.) Resetting the second factor, revoking the grant, `revoke-tokens` and giving a revoked grant back (or making a grant over to a replaced row) end the sessions and the pending challenges too.
* A session is also refused on the next request when its admin is deactivated, its grant is revoked, it expires or is idle. Nothing is cached, so there is nothing to wait for.
* The admin sees their own sessions with `GET /sessions`, ends one with `DELETE /sessions/{id}` and ends all the others with `DELETE /sessions`.
* If a token may have leaked: `revoke-tokens`, then ask the admin to change the password. A token starts with `lkpa_`, so one found in a log or a file can be recognised and revoked.
* **Deleting an admin who holds a grant.** With the foreign key the grant and its sessions go with the admin. Without it (the migration said so in the log) they stay behind, and
  cannot be used: a grant remembers the id and the creation time of the row it was made for, so a row that comes to carry the same id later is a different admin and gets no access, at
  sign-in or with a session that was already open. Run `gcc:platform-admin:mfa:reset {admin_id}` (removes the secret) and `gcc:platform-admin:revoke {admin_id}` before deleting the admin to leave nothing behind. If the new row is meant to have the
  access, run `gcc:platform-admin:grant {admin_id}` again: the grant is made over to the row that carries the id now, the sessions of the old row end, the command says so, and the audit line (`grant.updated`) carries `replaced_admin_row`.
  A factor remembers the admin row it was enrolled for in the same way a grant does, so it is **not** inherited by the new row: the new row has no factor until `mfa:enroll --replace` is run for it.
  Changing an admin's e-mail or name does not touch the grant or the factor; replacing the row does.
* To switch the whole API off: unset the flag. Every route answers 404 again at once.

### Watching it

`GET /audit-logs` (platform owner: every line) and the table `platform_admin_audit_logs`. A refused sign-in is always in the application log, with its reason (`malformed_input`, `unknown_admin`, `wrong_password`, `inactive_admin`, `no_grant`,
`grant_of_another_admin_row`, `revoked_grant`, `expired_grant`, `mfa_not_enrolled`) and a hash of the address, never the address itself. Only a refusal for an admin who holds a grant is also audited, and at most `failed_login_audit_per_hour` (10) lines per grant per hour, so
traffic from the internet cannot make a table grow. **A refused second step is treated the same way**: always in the application log with its reason (`malformed_input`, `unknown_challenge`, `expired_challenge`, `consumed_challenge`,
`attempts_exhausted`, `wrong_code`, `replayed_code`, `unusable_factor`, `inactive_admin`, `no_grant`, `grant_of_another_admin_row`, `revoked_grant`, `expired_grant`, `password_changed`) and a hash of the challenge, never the challenge or the code; and, when the
challenge belongs to an admin who holds a grant, one `auth.mfa_failed` line, at most `failed_login_audit_per_hour` per grant per hour (its own count, separate from the sign-in's). Seeing `auth.mfa_failed` lines the admin did not cause means
somebody holds the password: change it. The lines the console commands write carry an `operator` in their context; **a restricted admin, who reads only their own lines, is never shown it** (the platform owner is).

## 4. Conventions

* Base path `/api/platform-admin/v1`. Everything is JSON. Send `Accept: application/json`.
* Success: `{"data": ...}`, with `"meta": {...}` for lists. Failure: `{"errors": [{"code": "...", "message": "...", ...}]}`. **The `code` is the contract.** Messages are plain
  English for a person reading a log, are never translated, and may change. The app localises by code.
* Timestamps are UTC ISO 8601 with a trailing `Z`. **Dates** (`from`, `to`, `window`) are calendar dates written `YYYY-MM-DD`, in the zone the platform stamps its rows in: the PHP
  default zone, which the application sets at boot from the merchant's `timezone` setting (reported in the answer as `timezone`). See section 9, point 10.
* Every answer of the API (except the 404 of a switched-off API) carries `Cache-Control: no-store, private` and `Vary: Authorization`.
* Authentication: `Authorization: Bearer lkpa_<64 characters>`. The scheme is case-insensitive; **only** the header counts, not a query string, a body field or a cookie.
* **Every failure to authenticate is the identical 401 `platform_admin_auth`**, with no hint which check failed: unknown or malformed token, expired, idle, revoked, admin deactivated,
  password changed, grant revoked, grant expired, grant of another admin, and at the sign-in an admin who has no confirmed second factor while one is required; at the second step (`POST /auth/mfa`) an unknown, expired, used-up or
  consumed challenge, a wrong code, a code that was already used, a recovery code that was already used, and anything that is not well formed. **The one exception is the lockout** (see below), which is a 429.
* Limits: 120 requests a minute from one address to any route (`429 platform_admin_throttled` with `Retry-After`), counted before a token is looked up. The sign-in has its own limits (section 5).
  **The second step is limited per address** to three times the number of sign-in attempts a minute for one e-mail (15 by default), counted before the challenge is looked up, so that nothing about a challenge can
  be learned from it; **per challenge**: a challenge allows `GCC_PLATFORM_ADMIN_MFA_MAX_CHALLENGE_ATTEMPTS` (5, at most 10) tries, every refusal on a challenge that is still good counts one, and after the last
  the challenge is consumed (every later try with it is the uniform 401, a right code included); and **per admin**: the lockout of section 3. A locked admin who signs in with the right password gets
  `429 platform_admin_throttled` with `Retry-After` (and no challenge), and a code sent with a challenge that is still good gets the same 429 without being checked or counted; every other request of the second step is
  the uniform 401, locked or not, so that a 429 can only be seen by somebody who holds a good challenge.

### The contract level of the shell

The seller app's force-update gate (`seller_app_version_control`, in front of its login screen) is about the SELLER app's release. The admin shell is a different thing inside the same binary: it can stop being
able to read this API without the seller app needing a release, and the seller app can be released without the shell changing. So the shell has a floor of its own, as a CONTRACT level rather than an app version —
what matters is not which build is installed but whether it understands the answers. **Nothing here reads or touches the seller version gate, and a test asserts no statement of a request mentions it.**

* A request says which level it speaks in `X-Platform-Admin-Contract`. A build from before the header says nothing, which is **level 0 and not "whatever is current"**: an older shell must not be handed answers it
  was never written to read. A header that is not a whole number (`1.0`, `v1`, text) is level 0 as well; space around a number is ignored.
* The server's own level is `1`. It goes up when an answer of this API changes shape in a way an older shell cannot read.
* `GCC_PLATFORM_ADMIN_MIN_CONTRACT` is the oldest level the server will answer. It **ships unset, so nothing is forced** and deploying this changes no request's outcome. A value that is not a positive whole number
  means no floor at all, rather than the 0 or 1 a cast would make of it: for a floor, the unsafe direction of a nonsense value is ON.
* **The floor can never be set above the level the server itself speaks.** A minimum of 2 against a server of 1 would refuse every request including the sign-in, leaving no session to read the floor from and no way
  back but another number — which is exactly how the seller version gate once locked every seller out. A configured value above `version` is held down to it.
* The refusal is `426 contract_too_old` and is raised **in front of the whole API, the sign-in included**: a build that cannot read the answers is not given a session to read them with. It carries `claimed`,
  `version` and `min_supported`, because it has to be enough on its own. It is answered `Cache-Control: no-store, private` like every other answer of this API, and says nothing about the account that asked.
* The switch comes first: while the API is off, every route including this check is a plain 404. A dormant API never answers 426, which would admit it exists.
* `GET /me` carries `contract: {version, min_supported}` so a shell that is still new enough can see where the floor stands and warn before it is refused, rather than learning it from a 426 one morning.

### Error codes

| Status | Code | When |
|---|---|---|
| 401 | `platform_admin_auth` | Any failure to authenticate or to sign in |
| 403 | `capability_not_allowed` | The grant does not include the part of the API the route belongs to (section 3, "Capabilities and expiry"); the error carries `capability`, the one that is missing. Not an authentication failure: the token is good, and `GET /me` says what is allowed |
| 403 | `market_not_allowed` | The market is not one the admin may see: not in their grant, or not left to them by their staff country scope (section 12); the answer is the same, so it says nothing about which (`market=all` is never refused: it means all of theirs) |
| 403 | `step_up_required` | The route asks for the second factor proved again minutes ago and this session's proof is older or absent (the export, L-15); the error carries `within_minutes`, which is smaller for the four acts of section 5c that weigh most. The token is good, so this is not an authentication failure: `POST /auth/step-up` fixes it without signing in again |
| 403 | `level_not_allowed` | The route is of level 2 and the grant is not, or is of a level nobody may be given (section 5a). Carries `level_required` and `level_held` |
| 403 | `panel_permission_missing` | The admin's own role in the panel does not hold that part of it in that market (section 5b). Carries `module` |
| 404 | `alert_not_found` | No alert of that id is being shown to this admin just now: an id nobody has, an alert of a market they may not see, a health alert asked for without `health`, and an alert that is over all answer alike (`GET /alerts/{id}`, `POST /alerts/{id}/acknowledgement`) |
| 404 | `session_not_found` | The session is not one of the admin's own open sessions (another admin's id, an ended one and an unknown one all answer alike) |
| 404 | `device_not_found` | The device is not one of THIS session's own (another session's id, a forgotten one and an unknown one all answer alike) |
| 404 | `product_not_found`, `order_not_found`, `support_issue_not_found`, `banner_not_found`, `theme_not_found`, `theme_version_not_found`, `theme_draft_not_found`, `theme_section_not_found`, `theme_card_not_found`, `offer_not_found`, `coupon_not_found`, `product_set_not_found` | What an act of section 5a, 5b or 5c names is not there, or is not of this market |
| 404 | (router's own) | The API is switched off, or the path does not exist |
| 409 | `order_market_not_recorded` | An export of a market's orders was asked for on an installation where an order records no market (the GCC-05 migration has not run), so there is nothing to export BY market. 409 rather than 503: the API is serving, this one answer cannot be given |
| 409 | `order_legal_entity_not_recorded` | A market's orders were asked to be divided by the company that sold them, on an installation where an order records no company (the GCC-13 migration has not run). 409 for the reason above: the list itself is served, this one narrowing cannot be |
| 409 | `not_possible` | An act of section 5b or 5c cannot be done now, or not from here. `reason` says why: a word of this document, or the sentence the panel answers |
| 409 | `theme_draft_changed` | Somebody changed the draft after it was read. Carries the `stamp` it has now |
| 409 | `product_price_changed`, `product_stock_changed`, `offer_changed`, `coupon_changed`, `product_set_changed`, `theme_version_changed`, `theme_draft_in_use_changed` | What the person was looking at changed before the act arrived (section 5c). Nothing was written; `current` holds what stands now, to be shown and decided again |
| 422 | `invalid_market` | `market` is not `all` or a configured code; the error carries `valid` |
| 422 | `invalid_legal_entity` | `legal_entity` is not the id of a company this market's orders were sold by, in this window: another market's company, a value that is not a whole number, or one no order names. The error carries `valid`, the ids that would have been taken |
| 422 | `invalid_window` | `from` or `to` is not a date written `YYYY-MM-DD`, or `from` is after `to` |
| 422 | `invalid_severity` | `severity` is not `info`, `warning` or `critical`; the error carries `valid` |
| 422 | `invalid_field` | A field holds something the route does not take: the `condition` or the `id` of a list, a window or a company beside a `condition`, the `period` of the figures, or a field of an act (section 5a). The error carries `field` and `expected`, and `allowed` where the field is one of a few words |
| 422 | `invalid_body` | A form of section 5b has fields that are missing or not allowed. `fields` says which, and why |
| 422 | `one_market_only` | `market=all` was asked of an answer that is of ONE market: the report, the export and the orders list. The message names none of the three, because it is read by whoever asked |
| 422 | `invalid_device_platform` | `platform` is not `android` or `ios`; the error carries `valid` |
| 422 | `invalid_push_token` | `push_token` is missing, empty or longer than 512 characters |
| 426 | `contract_too_old` | The shell speaks an older contract level than the oldest this server answers (section 4, "The contract level of the shell"). Carries `contract: {claimed, version, min_supported}`, so a build can say what is wrong without a session: this refusal comes back from the SIGN-IN too. No floor is set by default, so nothing meets this |
| 429 | `platform_admin_throttled` | Too many sign-in attempts or requests, too many tries at the second step from one address, or the admin is locked out of the second step; `Retry-After` says when |
| 503 | `platform_admin_unavailable` | The flag is on and the migrations have not run |

## 5. Endpoints

All but `POST /auth/login` and `POST /auth/mfa` need the bearer token. Every request of a signed-in admin is written to the audit trail (action, market, address, user agent, status), refused ones too.

**The sign-in, as the app sees it.** Two steps while the second factor is required (the default), one while it is not (staging):

```
POST /auth/login ──► 200 {"data": {"token", ...}}                          one step: MFA is not required. The answer is the one this document has always described.
                 ──► 200 {"data": {"mfa_required": true, "challenge", ...}} password accepted, no session yet:
                         └─► POST /auth/mfa {"challenge", "code" | "recovery_code"} ──► 200 {"data": {"token", ..., "mfa": {...}}}
                 ──► 401 platform_admin_auth                                 every refusal, whatever the reason (an admin with no confirmed factor included)
                 ──► 429 platform_admin_throttled                            too many attempts, or the admin is locked out of the second step
```

The app tells the two answers of a successful `POST /auth/login` apart by the member `mfa_required`: present and `true` means a code is wanted and there is **no token**; absent means `token` is there.

### `POST /auth/login`

Body (JSON or form; **a body only, credentials in the address are not read**): `email` (up to 254 characters), `password` (up to 1024), `device_name` (1 to 100 characters of UTF-8).

**While the second factor is not required** (`GCC_PLATFORM_ADMIN_MFA_REQUIRED=false`, staging only), and for every request before this revision, the answer is, byte for byte:

```json
{"data": {
  "token": "lkpa_<64 random characters>", "token_type": "Bearer", "expires_at": "2026-11-17T14:00:00Z",
  "me": {"admin_id": 7, "name": "Platform Owner", "level": 1, "scope": "all", "markets": ["SA","AE","KW","QA","BH","OM"], "token_expires_at": "2026-11-17T14:00:00Z"}
}}
```

**While it is required** (the default) and the admin has a confirmed factor, a good password does not open a session. The answer is:

```json
{"data": {"mfa_required": true, "challenge": "lkpc_<48 random characters>", "challenge_expires_at": "2026-11-17T10:05:00Z", "methods": ["totp", "recovery_code"]}}
```

and **there is no `token`** in it. The challenge is shown once, is good for 5 minutes (`GCC_PLATFORM_ADMIN_MFA_CHALLENGE_TTL_MINUTES`, at most 15) and only its SHA-256 is stored. It is not a credential for anything but `POST /auth/mfa`.
The `me` of the answer that opens the session (above, and the one of `POST /auth/mfa`) has the six members it has always had and nothing more: **read `GET /me` for everything else about the admin, as the app already does on every start.**

The token is shown **once**; only its SHA-256 is stored. Success needs: the admin exists, the password matches, **`status` exactly 1 (no exemption for admin 1)**, an active grant made for that admin row and,
while the second factor is required, a **confirmed factor made for that admin row**.
Everything else, including a malformed body and an admin who has no confirmed factor while one is required, is the same 401, with the same work done: one lookup of the admin, **one password check against a real bcrypt hash even when there is
no such admin**, one lookup of the grant and (while the second factor is required) one of the factor. What the caller cannot be told, because it is the answer of a wrong password too, is that the admin is not enrolled: the log and the trail have the reason (`mfa_not_enrolled`). Limits: 5 attempts a minute for one e-mail from one address (configurable), 15 for one address in all; every attempt counts, and a
success starts the count of that e-mail from that address again (**while the second factor is required nothing starts it again**: a good password is not yet a sign-in, and the count ends by itself after a minute). A sign-in also deletes that admin's sessions that ended more than 30 days ago
and the challenges that ended more than a day ago. **A locked-out admin** (section 3) who gives the right password gets `429 platform_admin_throttled` with `Retry-After`, and no challenge. Opening a session ends the oldest open ones when the admin
would have more than 5 (section 3).

### `POST /auth/mfa`

Completes a sign-in that answered `mfa_required`. No bearer token. Body (JSON or form; **a body only**): `challenge` (the `lkpc_` value) and **exactly one of** `code` (a **string** of six digits, since a number would lose its
leading zeros; spaces are ignored) or `recovery_code` (a string, `xxxxx-xxxxx`, in any case, with or without the hyphen). Both, neither, or a value that is not of that shape is a malformed attempt: the same 401 as any failure. A field that is present counts as sent whatever it holds (a list, a number), except
that an empty string is read as absent, so `{"code": "123456", "recovery_code": ""}` is an attempt with a code and `{"code": "123456", "recovery_code": ["x"]}` is both.

```json
{"data": {
  "token": "lkpa_<64 random characters>", "token_type": "Bearer", "expires_at": "2026-11-17T18:00:00Z",
  "me": {"admin_id": 7, "name": "Platform Owner", "level": 1, "scope": "all", "markets": ["SA","AE","KW","QA","BH","OM"], "token_expires_at": "2026-11-17T18:00:00Z"},
  "mfa": {"state": "verified", "method": "totp", "recovery_codes_left": 10}
}}
```

This is the answer of a successful sign-in plus `mfa`: `method` is `totp` or `recovery_code`, and `recovery_codes_left` is how many recovery codes the admin still has (a sign-in with one has used it). **When it is 2 or fewer the app
should say so**; at 0 the admin has to ask the operator for a new factor. The session records how it was opened (`GET /sessions`, `GET /me`).

**Every failure is the same 401 `platform_admin_auth`, with the same work done** (a challenge that does not exist is checked against a dummy secret): an unknown, expired, consumed or used-up challenge, a wrong code, a code of a step that
was already used or an older one, a recovery code that is wrong or was already used, an admin whose password has changed since the challenge was given, whose grant was revoked or who was deactivated, and anything malformed. The app cannot tell which, and must not try: it
counts its own tries (5 per challenge) and reads `challenge_expires_at`, and when either is over it starts again from the password. Each refusal on a challenge that is still good counts one of its tries, and a wrong or replayed
code counts one against the admin's lockout as well; the challenge is consumed by the last try or by the first success. Limits and the lockout: section 4 and section 3. A code is used once, so a second sign-in within the same 30 seconds needs the next code.

### `POST /auth/step-up`

Proves the second factor again on the session already in hand, for a route that asks for a recent proof rather than merely a valid token (L-15). The body is the body of
`POST /auth/mfa` without the challenge: **exactly one of** `code` (a string of six digits) or `recovery_code`. There is no new token and no new session -- the proof is stamped on the
session's own row.

```json
{"data": {"stepped_up": true, "fresh_until": "2026-11-17T09:05:00Z", "reason": null}}
```

* `fresh_until` is the moment the proof stops counting: `GCC_PLATFORM_ADMIN_STEP_UP_MINUTES` after it was given (5 by default, **15 whatever is configured**). After it, a route that
  asks for a step-up answers `403 step_up_required` again and the app asks for another code.
* **While the second factor is not required at all** (staging) there is nothing to prove, so the answer is `{"stepped_up": true, "fresh_until": null, "reason": "second_factor_not_required"}`
  and no code is read. That is the same mode in which a password alone opens a full session, so it adds no permission that mode did not already give.
* A wrong, replayed or malformed code is the uniform `401 platform_admin_auth`, and counts towards the same lockout a failed sign-in counts towards; a locked admin gets
  `429 platform_admin_throttled` with `Retry-After` and the code is never looked at. **A code that opened a session cannot step up with it**: the single-use rule of the sign-in is not
  loosened here.
* Audited as `auth.step_up`, whose context says `method` and `fresh_minutes`.

### `POST /auth/logout`

Ends the session of the token used: `{"data": {"revoked": true}}`. The admin's other sessions are not touched.

### `GET /me`

`{"data": {"admin_id", "name", "level", "scope", "markets", "token_expires_at", "capabilities", "grant_expires_at", "mfa": {"enrolled", "verified", "method"}, "contract": {"version", "min_supported"}}}`. `scope` is `all` (the platform owner) or `restricted` (the grant names markets, or the staff country scope restricts the admin: section 12); `markets` is what the server allows (the grant, narrowed by the staff scope while it is on), in
configuration order; **`capabilities` is the list of the parts of the API the grant includes** (`overview`, `markets`, `alerts`, `audit`, `sessions`, `health`, `reports`, `export`, `orders`, `returns`, `products`, `inventory`, `sellers`, `logistics`, `configuration`, in that order: what the server enforces, so the app offers only those; the last ten are `NOT_GIVEN_BY_DEFAULT`, so a grant that names none does NOT hold them -- see section 3); `grant_expires_at` is when the grant ends (UTC, with a `Z`) or `null` for no end. **The app must never decide for itself what an admin may see; it reads this on every start, and right after a sign-in.** No e-mail is returned.

`mfa.enrolled` is whether the admin has a confirmed factor made for their own admin row (whether or not it is required just now); `mfa.verified` is whether **this session** passed the second factor, and `mfa.method`
is how: `"totp"`, `"recovery_code"`, or `null` (`verified` is then `false`: a session opened while the second factor was not required, which can only be seen while it is still not required). With the second factor
required `verified` is always `true` and there is always a method, because every other session is refused before it gets here.

`contract.version` is the level this server speaks and `contract.min_supported` the oldest it answers, `null` when no floor is set (see section 4, "The contract level of the shell"). A shell already below the
floor never reaches this route — the 426 carries both numbers itself — so this member is for warning an operator ahead of time, not for discovering a refusal.

```json
{"data": {"admin_id": 7, "name": "Platform Owner", "level": 1, "scope": "all", "markets": ["SA","AE","KW","QA","BH","OM"], "token_expires_at": "2026-11-17T18:00:00Z",
  "capabilities": ["overview","markets","alerts","audit","sessions","health"], "grant_expires_at": null, "mfa": {"enrolled": true, "verified": true, "method": "totp"},
  "contract": {"version": 1, "min_supported": null}}}
```

### `GET /sessions`, `DELETE /sessions/{id}`, `DELETE /sessions`

`GET` lists this admin's open sessions (not revoked, not expired, not idle), newest first, at most 100: `{"data": [{"id", "device_name", "created_at", "last_used_at", "expires_at", "current", "mfa_method"}]}`.
`mfa_method` is how the session passed the second factor: `"totp"`, `"recovery_code"`, or `null`. Never a token, a hash, an address or a user agent. `last_used_at` moves at most once a minute. `DELETE /sessions/{id}`
ends one of them and answers `{"data": {"id": 12, "revoked": true}}`; it takes effect on that token's next request. Ending the session in use is allowed.

`DELETE /sessions` (no id) **ends every open session of this admin except the one making the request**, and answers `{"data": {"ended": 2}}` with how many it ended (0 when there was no other). It is the
button for a lost phone. It is audited (`sessions.end_others`, with `ended` in its context).

### `GET /markets`

```json
{"data": {"scope": "all", "generated_at": "2026-11-17T06:00:00Z", "markets": [
  {"code": "SA", "path": "sa", "currency": "SAR", "active": true,  "storefront_enabled": false, "legal_ready": true,  "legal_entity": "Lavkoo Arabia Trading Co.", "legal_entity_id": 1, "legal_entity_trade_name": "Lavkoo"},
  {"code": "AE", "path": "ae", "currency": "AED", "active": false, "storefront_enabled": false, "legal_ready": false, "legal_entity": null, "legal_entity_id": null, "legal_entity_trade_name": null}
]}}
```

The configured countries in configuration order, limited to the admin's. `active` is the country's own switch (`gcc.storefronts.countries.XX.active`); `storefront_enabled` is the
platform switch (`gcc.storefronts.enabled`), repeated on each market so each is self-contained: a market serves customers when both are true. `legal_ready` is the answer of
`StorefrontLegalReadiness`, the code that decides whether a storefront may sell, and is `false` rather than an error when its table is missing; the default storefront is
grandfathered there. The three `legal_entity*` members are the company that sells in that market, read from `legal_entities` by the market's own country
(`PlatformLegalEntities`, through `PlatformMarketDirectory`): `legal_entity` is its registered name, `legal_entity_id` its id, and `legal_entity_trade_name` the
name it trades under, or null where the registry records none. They are **not** `gcc.storefronts.legal.legal_entity`, which is ONE value for the whole platform:
repeating it under six markets would say that one company sells in six countries, the opposite of the approved plan that each country has a selling company of
its own. A market the registry records no company for answers null for all three rather than borrowing another market's, and a row that belongs to no market
belongs to no company. `legal_entity_id` is the id a FIGURE of the past names its company by (`/reports` and `/overview` carry it on each `sales.by_currency`
row), because an order sold by a company that has since been closed was still sold by it; here it is the company selling TODAY, which is the registry's active
row for that country. `legal_entities.country` is UNIQUE -- one company per country is the approved rule -- so this member is one company and never a list.
A market of the register of markets says how it is called, because no app was released with its name: `name`, and `names` by the language codes of the apps (`{"ar": "مصر"}`).
Neither member is there for a market the register says nothing about.

### `GET /overview?market=all|SA|AE|KW|QA|BH|OM&from=YYYY-MM-DD&to=YYYY-MM-DD`

`market` is case-insensitive and defaults to `all`; for a restricted admin `all` means all of theirs and the answer says `scope: restricted`. The window defaults to the last 30 days
ending today and is **never longer than 92 days** (longer is cut at the old end with `clamped: true`; `from` after `to` is a 422). Only `to`: the 30 days ending there. Only
`from`: up to today.

```json
{"data": {
  "scope": "all", "market": "all", "generated_at": "2026-11-17T06:00:00Z",
  "window": {"from": "2026-10-19", "to": "2026-11-17", "days": 30, "clamped": false, "timezone": "Asia/Kuwait"},
  "freshness": {"mode": "live", "cached": false},
  "attribution": {
    "orders": {"rule": "all_lines_one_market", "via": "order_details.product_id > products.storefront_country"},
    "refund_requests": {"rule": "product_market", "via": "refund_requests.product_id > products.storefront_country"},
    "stock": {"rule": "live_physical_products_by_market", "via": "products.storefront_country"},
    "inventory": {
      "reservations": {"rule": "product_market", "via": "inventory_reservations.product_id > products.storefront_country", "counted_when": "state = reserved"},
      "allocation": {"rule": "product_market", "via": "inventory_pools.product_id > products.storefront_country", "short_when": "deficit > 0"},
      "reason": null
    },
    "products_country": "column",
    "currency": {"per_order": false, "reason": "order_currency_not_recorded"}
  },
  "markets": [{
    "market": "KW", "storefront_currency": "KWD", "active": true,
    "orders": {"total": 3, "by_status": {"pending": 1, "confirmed": 0, "processing": 0, "out_for_delivery": 0, "delivered": 1, "returned": 0, "failed": 0, "canceled": 1}, "latest_at": "2026-11-16T04:00:00Z"},
    "sales": {"by_currency": null, "reason": "order_currency_not_recorded"},
    "pending_fulfilment": {"count": 1},
    "returns": {"refund_requests": 1, "pending": 1},
    "stock": {"zero": 2, "low": 1, "oversold": 1, "oversold_units": 4, "reserved": {"holds": 3, "units": 9}, "allocation": {"pools": 2, "short": 1, "short_units": 5}},
    "alerts": {"critical": 1, "warning": 1, "info": 1}
  }],
  "unattributed": {
    "orders": {"total": 4, "by_status": {"pending": 2, "...": 0}, "latest_at": "2026-11-13T07:00:00Z"},
    "sales": {"by_currency": null, "reason": "order_currency_not_recorded"},
    "pending_fulfilment": {"count": 3}, "returns": {"refund_requests": 2, "pending": 1},
    "stock": {"zero": 1, "low": 0, "oversold": 0, "oversold_units": 0, "reserved": {"holds": 1, "units": 11}, "allocation": null},
    "reason": "no_single_market"
  }
}}
```

* `orders` and `returns` are **flows of the window**: orders created in it, refund requests created in it (and how many of those are still pending).
* `pending_fulfilment` is a **state**: orders in `pending`, `confirmed` or `processing` (`SlaService::AWAITING_SELLER_STATUSES`) created within the last 92 days, whatever window was
  asked for, so an order that has waited longer than the window is still waiting. An order older than 92 days is not looked for.
* `stock` is a state too: live physical products at zero stock, at low stock and BELOW zero, what is held for orders and not yet shipped, and how a pooled stock is divided
  between the channels that offer it. `oversold` is a SUBSET of `zero`, which has always counted `current_stock <= 0`; `reserved` and `allocation` are `null` rather than zero on
  an installation that records neither, and `attribution.inventory` carries the reason once. See section 6.
* `by_status` has every status the platform knows (`getOrderStatusList()`) in its order, with zero, then any other status found, by name.
* `unattributed` is `null` unless the admin is the platform owner asking for `all`. A single market, and a restricted admin, never see it: those orders might belong to a market
  the admin may not see.
* `alerts` counts the market's alerts by severity.

### `GET /figures?market=all|SA|AE|KW|QA|BH|OM&period=this_month&from=YYYY-MM-DD&to=YYYY-MM-DD`

The orders and the sales of a period in each market as lines to be drawn, beside the period before it. It is the overview of the same days seen as they went, so it needs the capability
`overview` and takes `market` as the overview does. `period` is `today`, `this_week`, `this_month` (when none is named), `this_year`, `everything` or `custom_date`; another one is
`422 invalid_field`, which lists them in `allowed`. `from` and `to` are read for `custom_date` only, by the rules of the overview.

```json
{"data": {
  "scope": "all", "market": "all", "generated_at": "2026-11-17T06:00:00Z",
  "period": {
    "type": "custom_date", "bucket": "day", "words": "11 – 17 November 2026", "before": "4 – 10 November 2026",
    "labels": ["11", "12", "..."], "long_labels": ["Wednesday 11 November", "..."], "marks": ["11 November", "..."],
    "before_labels": ["4", "5", "..."], "before_marks": ["4 November", "..."], "before_long_labels": ["Wednesday 4 November", "..."]
  },
  "window": {"from": "2026-11-11", "to": "2026-11-17", "days": 7, "clamped": false, "timezone": "Asia/Kuwait"},
  "freshness": {"mode": "live", "cached": false},
  "attribution": {
    "orders": {"rule": "all_lines_one_market", "via": "order_details.product_id > products.storefront_country"},
    "currency": {"per_order": true, "rule": "order_market_company_and_currency", "via": "orders.storefront_country, orders.legal_entity_id, orders.currency_code", "priced_when": "currency_rate = 1"}
  },
  "markets": [{
    "market": "KW", "storefront_currency": "KWD", "active": false,
    "orders": {"value": 3, "before": 0, "change": null, "series": [1, 1, 0, 0, 0, 1, 0], "series_before": [0, 0, 0, 0, 0, 0, 0]},
    "sales": [{
      "currency": "KWD", "legal_entity_id": 3, "legal_entity": "Lavkoo Kuwait W.L.L.", "orders": 3, "decimals": 3,
      "value": 53.5, "before": 0, "series": [9.25, 31.5, 0, 0, 0, 12.75, 0], "series_before": [0, 0, 0, 0, 0, 0, 0],
      "back": 9.25, "back_before": 0, "back_series": [9.25, 0, 0, 0, 0, 0, 0], "back_series_before": [0, 0, 0, 0, 0, 0, 0],
      "text": "53.500KWD", "short": "KWD53.500", "before_text": "0.000KWD", "change": null,
      "paid": 3, "paid_series": [1, 1, 0, 0, 0, 1, 0], "paid_series_before": [0, 0, 0, 0, 0, 0, 0],
      "average": 17.833, "average_text": "17.833KWD", "average_before": null, "back_text": "9.250KWD"
    }],
    "unpriced": {"orders": 0, "reason": "order_currency_not_recorded"}
  }],
  "unattributed": {"orders": {"value": 4, "...": 0}, "sales": [], "unpriced": {"orders": 5, "reason": "order_currency_not_recorded"}, "reason": "no_single_market"},
  "orders": {"value": 7, "before": 1, "change": 600, "series": [1, 1, 0, 1, 1, 1, 2], "series_before": [0, 0, 0, 0, 0, 0, 1]}
}}
```

* **It says what the overview says.** For the days of its `window`, `orders.value` is the overview's `orders.total`, and `orders` and `value` of a block are the `orders` and the `gross` of
  the overview's row of the same currency and company (a test holds the two against each other for every period). So `value` counts **every priced order, paid or not**, and
  `unpriced` the orders whose currency cannot be honoured. The dashboard of the panel counts the paid ones, and its figure of the same days can be lower.
* **Never more days than the overview reads.** A longer period is cut at its old end and `window` says `clamped: true`, while `period.type` stays what was asked for: `everything` is always
  the last 92 days, and so is `this_year` once it is longer.
* **A place of a line.** There is a value in every `series` for each of `period.labels`, and in every `series_before` for each of `period.before_labels`. A place that has not come yet is
  `null` and one without an order is 0. `bucket` is `hour`, `weekday`, `day`, `month` or `year`. The labels and the words are in the language of the `Accept-Language` header, and
  `this_week` begins on the first day that language gives a week here (Monday in English), which can be another day than in the panel: `period.long_labels` names the days that were counted.
* **The period before** is the same length and ends where this one has got to: the first seventeen days of November stand beside the first seventeen of October, up to the same time of the day. `change` is
  in percent, and `null` where there was nothing before. `everything` is held against nothing: each `before` is `null` and each `series_before` is empty.
* **Money** is a block for each currency and selling company, never added up: also one for what sold only in the period before, with a `value` of 0. `value` and the lines are numbers rounded to
  `decimals`, to be drawn; `text`, `short`, `before_text`, `average_text` and `back_text` are the same amounts to be read, and a currency the platform no longer keeps is written with its code.
  `paid` is how many orders are behind `value` (here the same number as `orders`) and `average` what one of them comes to.
* `back` is what did not stay sold: the orders that are now `returned`, `canceled` or `failed`, by the day they were placed. It is a part of `value`.
* `sales` and `unpriced` are `null` while no order records its currency, and `attribution.currency` says so.
* `orders` at the end is over the markets shown. `unattributed` is given as in the overview, to the platform owner who asks for all, and is not part of it.
* Audited as `figures.view`, with the period among its parameters.

### `GET /alerts?market=&severity=&page=&per_page=`

```json
{"data": [
  {"id": "6b0e0d0a1c2f3e4d", "severity": "critical", "market": "KW", "code": "legal_not_ready", "count": 1,
   "message": "The KW storefront is active but its legal documents are not approved, so it cannot take orders.",
   "deep_link": "markets/KW", "leads_to": [{"kind": "market", "link": "markets/KW"}], "generated_at": "2026-11-17T06:00:00Z", "acknowledged": null},
  {"id": "0f6e5d4c3b2a1908", "severity": "info", "market": "KW", "code": "stock_oversold", "count": 1,
   "message": "1 live product in KW has been sold below zero.",
   "deep_link": "markets/KW", "leads_to": [{"kind": "product", "link": "products?market=KW&condition=oversold"}], "generated_at": "2026-11-17T06:00:00Z", "acknowledged": null}
], "meta": {"scope": "all", "market": "all", "severity": null, "generated_at": "2026-11-17T06:00:00Z", "page": 1, "per_page": 25, "total": 5, "has_more": false}}
```

Derived when asked from signals that already exist, stored nowhere. `id` is a stable hash of the code and the market. Worst first, then by market in configuration order, then by code.
At most 50 to a page (default 25); a page or size that is not a positive whole number is the default; a size above 50 is 50.

| Code | Severity | Raised when | Defaults | Leads to |
|---|---|---|---|---|
| `legal_not_ready` | critical | storefronts are on, the market is active, and `StorefrontLegalReadiness` says it is not ready | n/a | the market |
| `stock_zero` | warning, critical | live products at zero stock reach the count | 10, 50 | the products (`zero_stock`) |
| `stock_oversold` | info, warning, critical | live products whose stock has gone PAST zero. **One is already information**, and the counts are far lower than the zero-stock pair, because stock below zero is not an ordinary state of a shop but a sale that should have been refused. It is raised BESIDE `stock_zero` and not instead of it: a product below zero is at zero stock as well, and both alerts are true of it | 1, 5, 20 | the products (`oversold`) |
| `orders_pending_too_long` | info, warning, critical | orders still `pending` after the age, created within the last 92 days | 1, 5, 20 after 24 hours | the orders (`pending_too_long`) |

**Eight more are raised from the figures of `GET /health`**, over its default window, and only for an admin who holds `health`: the figures are what that capability withholds, so the
alerts withhold them too. Each is `info` from the first row, `warning` from 5 and `critical` from 20.

| Code | The figure of `GET /health` it speaks for | Leads to |
|---|---|---|
| `payments_stuck` | `payments.stuck_attempts` | the orders (`payment_stuck`) for a payment of what an edited order still owes; the market for a checkout, whose order is made only when its money arrives |
| `payments_unreconciled` | `payments.reconciliation_breaks` | the market: a break is an entry of the cost books, and no list of this API holds one |
| `channels_failing` | `integrations.channels.failing_resources` | the market: a channel account is neither an order, a product nor a shop |
| `carriers_failing` | `integrations.carriers.failing_capabilities` | the market: so is a courier's capability |
| `books_need_a_person` | `integrations.books.postings_needing_a_person` | the market: so is an entry of the books |
| `shop_issues_open` | `issues.open_shop_issues` | the shops (`open_issue`) |
| `approvals_pending` | `issues.pending_approvals` | the shops (`awaiting_approval`) |
| `webhooks_failing` | `integrations.webhooks.failed_events` | the orders and the shops (`webhook_failed`) for the events that name one; the market for the others |

The counts and the age are in `config/gcc.php` (`platform_admin.alerts`). A critical count below its warning count is raised to it, and a value that makes no sense is the default.
`count` is the figure the message says in words. A message carries only a count and a market, never a name.

**An alert says WHICH KIND of thing it is about and where that is, and no id.** `leads_to` is one entry for each kind the alert counted: `kind` is `order`, `product`, `seller` or
`market`, and `link` is a request of this API as it is asked for, so whoever follows it is asked for the grant, the market and that list's own capability again. The kinds are said
whatever the admin holds: that a shortage is about products is no secret from somebody who is being told of the shortage. Which ones they are is `GET /alerts/{id}`, below.
`deep_link` stays `markets/XX` on every alert, so an app that reads nothing else opens the market as it always has.

### `GET /alerts/{id}?page=&per_page=`

What one alert is about: the orders, products or shops behind its figure. It is the answer to "in-app deep links from global alerts to the relevant store and entity", with its
"permission checks on alert open" ([GCC-20-SUPER-ADMIN-MOBILE.md](./GCC-20-SUPER-ADMIN-MOBILE.md)): an entity is named here, to a signed-in admin who asked, and never in a push.

```json
{"data": {"alert_id": "0f6e5d4c3b2a1908", "alert_code": "stock_oversold", "market": "KW", "severity": "info", "count": 1,
  "entities": [{"kind": "product", "id": 7, "market": "KW", "link": "products?market=KW&condition=oversold&id=7"}],
  "generated_at": "2026-11-17T06:00:00Z"},
 "meta": {"page": 1, "per_page": 25, "total": 1, "has_more": false, "withheld": []}}
```

* **A kind, an id, a market and a link, and nothing else.** No name of a product or a shop, no amount and nothing of a customer. The market itself is an entity with no id of its
  own (`"id": null`, `markets/KW`).
* **The capability is asked for again, kind by kind**, over the `alerts` the route needs: `orders` for an order, `products` for a product, `sellers` for a shop. A kind the admin may
  not list is named in `meta.withheld` and none of its ids are given. When every kind of the alert is withheld the answer is the refusal of that list, `403 capability_not_allowed`.
  `withheld` keeps silent about nothing: the kinds are in `GET /alerts` already.
* **It takes no market.** The alert's market is the alert's own, and the id is looked for among the alerts this admin is being shown, as they are right now. So `404 alert_not_found` is
  the ONE answer for an id nobody has, for an alert of a market the admin may not see, for a health alert asked for without `health` and for an alert that is over -- the same rule, in
  the same place, as the acknowledgement of section 5a.
* **The ids are read from the list the alert leads to**, by the query that made the figure, so what is named here, what the list shows and what the alert counted are the same rows.
  `total` is how many entities the admin may be told of. It is smaller than `count` where the figure counts what HAPPENED rather than what it happened to: three failed webhooks of
  one order are three events and one order.
* Paged as the lists are: at most 50 to a page, default 25, one kind after the other.
* Audited as `alerts.entities`, with the alert's id among its parameters and the alert's market on the line.

#### The lists under the condition of an alert

Five of the lists below take two more parameters, and answer them in `meta` (null where they were not asked for):

| | |
|---|---|
| `condition` | Only what an alert of that name counted. `/orders` takes `pending_too_long`, `payment_stuck` and `webhook_failed`; `/products` and `/inventory` take `zero_stock` and `oversold`; `/sellers` takes `open_issue`, `awaiting_approval` and `webhook_failed`; `/returns` takes `awaiting_approval`. Any other word is `422 invalid_field`, which says the ones that are taken |
| `id` | Only that row of the page: how the link of one entity opens. An id of another market, and one that is not under the condition any more, is an empty page and says nothing about whether such a row exists |

* **A condition of a health alert asks for `health` as well**: `payment_stuck` and `webhook_failed` on `/orders`, and all three of `/sellers`. Its rows say that the alert stands and how
  much it counts, which is what `GET /alerts` withholds from an admin without `health`, so without it the answer is `403 capability_not_allowed` carrying `health`, whatever `id` is beside
  it, and nothing is read. The other conditions, and the lists without one, ask for the list's own capability only.
* **A condition is read by the query that counted the alert, and not by one like it**, so the list is as long as the alert said.
* **`/orders` under a condition brings its own days.** An alert is counted over days of its own (92 for the orders that wait, the default window for the others) and over every company
  of its market, so `from`, `to` and `legal_entity` beside a `condition` are `422 invalid_field` rather than ignored, and `window` says the days that were read. `attribution` says the
  rule the alert put its orders in the market by: the lines for the orders that wait, and the market the order itself records (`orders.storefront_country`) for a payment or a webhook.
* `/returns` keeps the window it is asked for: `awaiting_approval` is the `pending` of the overview's `returns` over the same days. No alert leads there today.
* An empty `condition=` or `id=` is a parameter that was not sent, as an empty `market=` is.

### `GET /orders?market=SA&from=YYYY-MM-DD&to=YYYY-MM-DD&legal_entity=&condition=&id=&page=&per_page=`

One market's orders as a LIST rather than as a count: the first drill-down under a market card (L-13). Capability `orders`, which **a grant has only when it names it**.

```json
{"data": {
  "market": "SA",
  "generated_at": "2026-11-17T09:00:00Z",
  "window": {"from": "2026-10-19", "to": "2026-11-17", "days": 30, "clamped": false, "timezone": "Asia/Riyadh"},
  "orders": [{"id": 16, "status": "processing", "placed_at": "2026-11-17T15:00:00Z", "lines": 1, "legal_entity_id": 2}],
  "attribution": {"rule": "all_lines_one_market", "via": "order_details.product_id > products.storefront_country"},
  "legal_entity": {"id": null, "name": null, "recorded": true,
    "attribution": {"rule": "order_legal_entity", "via": "orders.legal_entity_id"}}
}, "meta": {"page": 1, "per_page": 25, "has_more": false, "condition": null, "id": null}}
```

* **ONE market.** `market` is required and `all` is the same `one_market_only` 422 a report and an export answer. An unknown market is `invalid_market` (422) and a market outside the
  viewer's is `market_not_allowed` (403), whatever the case it was written in -- the same `MarketSelector` as every other read, so the refusal and the audited market are in one place.
* **It is the counts' own list.** The market of an order comes from the subquery the overview's figures are grouped from, so a market's list is exactly as long as the overview counts
  it for the same window, and the answer names the rule (`attribution`). An order of no single market is in no market's list and is never shown as Saudi.
* **No customer.** The order's id, its status, the moment it was placed and how many lines it has. No name, address, telephone number or e-mail, and no such column is read: what
  personal data a list of this API may show is an open owner decision (section 10), so until it is answered none is shown.
* Newest first (`placed_at` then id, both descending, so paging cannot drop or repeat a row). At most **50** to a page, default 25, page at most 1000; a page or size that is not a
  positive whole number is the default. `has_more` is read by taking one row more than the page, so nothing counts the table.
* **Each order names the company that sold it**, and `legal_entity` narrows the list to one of them. The company is the ORDER's own `legal_entity_id`, which is what the sales and
  tax figures of `GET /reports` and the rows of `GET /exports/orders` are already divided by -- not the company the market's registry records. Those are not the same question:
  `legal_entities.country` is UNIQUE, so a market's registry holds exactly one company and narrowing by it would answer the whole list every time. A market shows two companies
  through an order whose own company is another country's, which is what a cross-border sale is, and that is the division an operator reading this list is asking for.
* The ids `legal_entity` takes are **this market's orders' own**, in this window: a company that only another market's orders name is `invalid_legal_entity` (422), whose body carries
  `valid`, the ids that would have been taken. So is a value that is not a whole number, and a company no order anywhere names. An empty `legal_entity=` is no company asked for, as an
  empty `market=` is no market asked for (the application converts an empty query value to none before the route sees it).
* On an installation whose orders record no company at all -- the GCC-13 migration has not run -- asking to divide by one is `order_legal_entity_not_recorded` (409) rather than a list
  answered as though every order had been sold by the company asked for. `legal_entity.recorded` says which installation this is, and `legal_entity_id` is then `null` on every row;
  the column is not read at all, so an older server answers the same shape.
* One page is **one statement** over the bounded range, whatever the market holds, and narrowing by company is **two**: the page, and the ids that may be asked for.
* The other four drill-downs (`/returns`, `/products`, `/inventory`, `/sellers`) take no `legal_entity`, and for the same measured reason: their rows are not orders, no report figure
  divides them by company, and the registry they would have to be divided by holds one company for the market. A return belongs to the market of the product it was made for; a
  product and a seller to the market they are configured in.

**Every route of the API is described in this section**, and `RoutesTest::test_the_contract_document_describes_every_route_of_the_api` reads the ROUTE TABLE and fails when one is not --
which is what this section lacked while `GET /health`, `GET /reports`, `GET /exports/orders`, the three `devices` routes and `POST /auth/step-up` were built, tested and left
undescribed for want of anything that would notice.

### `GET /returns?market=SA&from=YYYY-MM-DD&to=YYYY-MM-DD&condition=&id=&page=&per_page=`

ONE market's refund requests as a LIST rather than as a count: the returns drill-down under a market card (L-13). Capability `returns`, which **a grant has
only when it names it**.

```json
{"data": {
  "market": "SA", "generated_at": "2026-11-17T09:00:00Z",
  "window": {"from": "2026-10-19", "to": "2026-11-17", "days": 30, "clamped": false, "timezone": "Asia/Riyadh"},
  "returns": [{"id": 3, "status": "pending", "requested_at": "2026-11-16T07:00:00Z", "order_id": 12, "product_id": 1}],
  "attribution": {"rule": "product_market", "via": "refund_requests.product_id > products.storefront_country"}
}, "meta": {"page": 1, "per_page": 25, "has_more": false, "condition": null, "id": null}}
```

* **No customer, and nothing the customer wrote.** Not `customer_id`, not the reason they gave, not the images they attached, not the payment details, not
  either side's notes -- and no such column is read. `order_id` and `product_id` are what an operator follows a return back through.
* **No amount.** The money of a return is in `GET /reports` and in the export, each behind a capability of its own. This list answers "which returns are
  waiting", and putting money into a read an operator not trusted with money may hold would be a decision rather than a drill-down.
* **It is the counts' own list.** A return is in the market of the product it was made for, which is what the report's `returns` figures group by, so a
  market's list is as long as its count for the same window. A return for a deleted product, or for one of a country nobody configured, is in no market's
  list and is never shown as Saudi.
* Newest first (`created_at` then id, both descending), at most 50 to a page, default 25. `market` is required and `all` is `422 one_market_only`.

### `GET /products?market=SA&condition=&id=&page=&per_page=`

ONE market's live products and their stock: the stock drill-down under a market card (L-13). Capability `products`, which **a grant has only when it names
it**.

```json
{"data": {
  "market": "SA", "generated_at": "2026-11-17T09:00:00Z",
  "products": [{"id": 1, "name": "Product 1", "stock": 0, "stock_limit": 5, "low": false, "oversold": false}],
  "attribution": {"rule": "product_market", "via": "products.storefront_country"}
}, "meta": {"page": 1, "per_page": 25, "has_more": false, "condition": null, "id": null}}
```

* **No window, and that is the one way it differs from the two lists above.** Stock is the state of the shelf now, not something that happened between two
  dates. The orders and the returns are events and carry one.
* **It is the counts' own list.** The population is the one the stock figures and the stock alerts are counted over -- physical, published, approved, and
  either the platform's own or an approved shop's -- read from the same query, so a market's list and its `stock_zero` and `stock_oversold` counts cannot
  disagree. A product that is not live is in neither, however far below zero its stock stands.
* **The product is named, and nothing else about it is.** A product name is published to every shopper on the storefront, so it is not confidential, and a
  shortage list without it sends an operator to the desktop panel for every row. No shop is named and **no price is given**: who sells a product and what it
  costs are a different question from whether the market has run out of it.
* `stock_limit` is the limit that applies to THIS product -- the shop's own when it has set one, the platform's setting otherwise -- so `low` can be read
  instead of recomputed by the app against a limit it would have to guess.
* **Shortest stock first**, then by id, so the market's worst row is the first one and a page cannot drop or repeat a row.

### `GET /inventory?market=SA&condition=&id=&page=&per_page=`

ONE market's stock that is promised to orders or divided between channels, product by product (L-13). Capability `inventory`, which **a grant has only when
it names it**.

```json
{"data": {
  "market": "SA", "generated_at": "2026-11-17T09:00:00Z",
  "recorded": {"holds": true, "pools": false}, "reason": null,
  "products": [{"product_id": 3, "stock": 5, "holds": 2, "reserved_units": 4, "pools": null, "short_units": null}],
  "attribution": {"rule": "product_market", "via": "products.storefront_country"}
}, "meta": {"page": 1, "per_page": 25, "has_more": false, "condition": null, "id": null}}
```

* **It is the counts' own list, on both halves.** Only `reserved` holds count -- `committed` and `released` are the two correct ends of a hold's life -- which
  is what the overview's reservation figures count; and the shortfall is `inventory_pools.deficit`, the allocator's own record rather than a second opinion
  about it, which is what the allocation figures count.
* **A row is here only because it holds or divides something.** A product with no reserved hold and no pool is not in the list: this answers "what is
  promised", and the shortage list is `GET /products`.
* **An absent table is SAID, never shown as a zero.** The two inventory tables are the dormant half of the inventory stack. `recorded` says which halves this
  installation keeps, the members of an unrecorded half are `null` rather than `0`, and when NEITHER is kept the list is empty and `reason` is
  `inventory_not_recorded` -- because "no pool is short" and "nothing divides a stock here" are different facts about a market, and a zero would read as the
  first while meaning the second.
* **No window**, for the reason the products list has none. Ordered by product id: which figure is worth sorting by differs by which half is recorded, and a
  list an operator pages through has to be stable before it is clever -- every row carries its own figures, so a page can be arranged by the app.

### `GET /sellers?market=SA&condition=&id=&page=&per_page=`

ONE market's shops, the catalogue each holds there, and how many people may work in it (L-13). Capability `sellers`, which **a grant has only when it names
it**.

```json
{"data": {
  "market": "SA", "generated_at": "2026-11-17T09:00:00Z",
  "sellers": [{"seller_id": 10, "shop_id": 2, "shop_name": "Approved shop", "status": "approved", "live_products": 2}],
  "in_house_products": 4,
  "allowed_staff": {
    "admin": {"recorded": true, "enforced": false, "scoped_to_this_market": 1, "without_a_scope": 2, "reason": "scopes_are_not_enforced_so_every_principal_reaches_every_market"},
    "seller": {"recorded": false, "enforced": false, "shops_granted_this_market": null, "staff_granted_this_market": null, "reason": "not_recorded"}
  },
  "attribution": {"rule": "product_market", "via": "products.storefront_country"}
}, "meta": {"page": 1, "per_page": 25, "has_more": false, "condition": null, "id": null}}
```

* **A country is never equated with a seller.** A shop is in this market because its PRODUCTS are, read from the same population the stock figures and the
  products list use, so a shop that sells in three markets is in three lists and a market's shops and its product count cannot disagree.
* **The platform's own products are not a seventh shop.** They are `in_house_products`, apart, because the platform is not one of the market's vendors and
  giving it a seller id of nothing would make it read as one.
* **The shop is named, the person behind it is not.** `shops.name` is the trading name the storefront publishes to every shopper, as a product's name is; the
  account holder's own first name is neither shown nor read. An operator follows `seller_id` into the desktop panel for the rest.
* **The rows are read through the marketplace area, not this one.** Naming a shop means naming the column that ties it to its account, which the platform-admin
  code may not mention at all (`ReverseIsolationTest` scans it for the seller world, the session guards and the credentials, because that guard is what keeps the
  platform principal from acquiring a seller credential by accident). So `MarketShopFigures` reads them and is handed the platform's own population query --
  the same indirection, and for the same reason, as the settlement totals.
* **`allowed_staff` counts and never names.** How many employees hold this market (`admin_country_scopes`) and how many of the shops' owners and staff were
  granted it (`seller_market_scopes`), with `without_a_scope` for the employees who reach every market. No name, no e-mail, no id of a person.
* **`enforced` is in the answer because a count cannot carry it.** Both scopes ship dormant: while a switch is off, or before its table exists, every
  principal reaches every market. "Nobody is scoped to Kuwait" and "scopes are off here, so everybody reaches Kuwait" are opposite facts that look identical
  in a number, so the switch is said; and an installation with no table at all answers null rather than zero.
* **Largest holding first**, then by seller id, so the market's biggest vendor is the first row and a page cannot drop or repeat one.

### `GET /logistics?market=SA`

Whether ONE market can get a parcel to a customer, and what it would ship with (L-13). Capability `logistics`, which **a grant has only when it names it**.

```json
{"data": {
  "market": "SA", "generated_at": "2026-11-17T09:00:00Z",
  "delivery": {
    "methods_kept_per_market": false, "has_methods_of_its_own": null,
    "can_quote_a_delivery_charge": true,
    "reason": "shipping_methods_are_not_kept_per_storefront_yet_so_every_market_reads_the_one_set",
    "asked_before_a_market_may_sell": false
  },
  "fulfillment_sources": {"in_house": 3, "aramex": 2, "unknown": 1}
}}
```

* **The verdict is the selling gate's own** (`StorefrontShippingReadiness`), never a count of rows, because the two readings a count gets wrong are both
  markets that deliver perfectly well: a platform that charges delivery per product quotes nothing out of the method table, and a platform before the
  shipping migration reads the one set of methods it has always had. The gate's own `reason` says which case a market is in.
* **A method is a market's own or it is nobody's.** Local shipping rules belong to a storefront and are never inherited, so `has_methods_of_its_own` asks
  about the rows that NAME this market; the unmarked rows are the default storefront's and count for it alone. Null while the table carries no market.
* **`fulfillment_sources` is the products' own answer**, by the same reading as the products list: in house, a carrier this installation knows, or `unknown`
  for a carrier it has forgotten while products still name it -- which is exactly the state an operator should see, and reading it as in-house would hide it.
  An installation that records no source answers null rather than claiming the whole market ships in house.
* **No window and no page**: whether a market can deliver is a state, not something that happened between two dates.

### `GET /configuration?market=SA`

What ONE market is configured to be (L-13). Capability `configuration`, which **a grant has only when it names it**.

```json
{"data": {
  "market": "SA", "generated_at": "2026-11-17T09:00:00Z",
  "settings": {"path": "sa", "currency": "SAR", "active": true, "storefronts_enabled": false,
               "legal_entity": {"id": 1, "name": "Lavkoo Arabia", "trade_name": null},
               "lifecycle": {"state": "active", "stop_mode": null, "changed_at": null, "implicit": true}},
  "campaigns": {"recorded": true, "kept_per_market": true, "coupons_of_this_market": 2, "reason": null},
  "policies": {"legal_ready": true, "grandfathered": true, "required_documents": 4, "next_text_takes_effect_at": null},
  "theme": {"ready": true, "reason": "not_asked", "asked_before_a_market_may_sell": false},
  "customer_service": {"recorded": false, "reason": "customer_service_is_not_kept_per_market_on_this_installation"},
  "integrations": {
    "marketplace": {"recorded": true, "kept_per_market": true, "accounts": 1, "enabled_accounts": 1, "reason": null},
    "accounting": {"recorded": true, "connected": true, "own_connection": false, "reason": null}
  }
}}
```

* **Every verdict is read from the code that decides it**, never worked out again here: the activation state is `StorefrontLifecycle`'s own record, the legal
  verdict is `StorefrontLegalReadiness`, the theme verdict is `StorefrontThemeReadiness`, which rows belong to a market is `StorefrontMarketRows`, and the
  books are `OdooConnections`. A drill-down that recomputed any of them would eventually disagree with the thing it describes, and nothing would say which
  half was lying.
* **An absent record is said, never shown as a zero.** Each block carries `recorded`, and an unrecorded block's figures are null: a market with no campaigns
  of its own and an installation whose campaign table carries no market at all are different facts, and only one of them is a problem.
* **`customer_service` says that support is not kept per market on this installation.** That is a fact about the platform, not an omission in this answer:
  there is one help desk, and a market has no support configuration of its own to report.
* **Nothing a person wrote, no person, no credential.** Not the operator who paused a market, not the message written for its shoppers, not an integration's
  keys. A configuration read needs none of them to say whether a market is set up.
* **No window and no page**: this is a state.

### `GET /health?market=all|SA|...&from=YYYY-MM-DD&to=YYYY-MM-DD`

Whether the MACHINERY of a market is working, where the overview says what it sold (L-09). Capability `health`, which **a grant has only when it names it**: these are payment and
integration failures, and whether a particular operator should see them is a decision rather than an inheritance.

```json
{"data": {
  "scope": "all", "market": "all", "generated_at": "2026-11-17T09:00:00Z",
  "window": {"from": "2026-10-19", "to": "2026-11-17", "days": 30, "clamped": false, "timezone": "Asia/Riyadh"},
  "freshness": {"mode": "live", "cached": false},
  "means": {"payments.stuck_attempts": "started, never confirmed, and older than 30 minutes; ...", "...": "..."},
  "markets": [{
    "market": "SA", "legal_entity": null,
    "payments": {"stuck_attempts": 2, "stuck_attempts_of_an_order": 1, "reconciliation_breaks": 0},
    "integrations": {
      "channels": {"accounts": 1, "failing_resources": 0, "late_resources": 1, "last_success_at": "2026-11-16T21:00:00Z"},
      "carriers": {"connections": 2, "failing_capabilities": 1, "late_capabilities": 0, "last_success_at": "2026-11-17T05:00:00Z"},
      "books":    {"queued_postings": 4, "postings_needing_a_person": 1, "overdue_postings": 2, "last_posted_at": "2026-11-15T03:00:00Z"},
      "webhooks": {"failed_events": 3, "failed_carrier_events": 1, "failed_payment_events": 1, "failed_shop_deliveries": 1, "failed_events_of_an_order": 2}
    },
    "issues": {"open_shop_issues": 3, "pending_approvals": 1}
  }],
  "unattributed": {"market": null, "...": "...", "reason": "no_market_recorded"}
}}
```

* **Counts and timestamps only: no credential, no customer, no amount and no gateway reference.** That is the limit that makes the capability safe to give an operator who is not
  trusted with money, and it is why there is no figure here for what a gateway took.
* **Every figure is sent with a sentence saying what it means**, in `means`, keyed by its own path. A stuck payment attempt is not a failed one -- a shopper who closed the tab leaves
  the same row -- so the number is one to watch for a CHANGE in, and the answer says so rather than leaving the app to invent a label.
* **A stuck payment is in the market whose storefront it was started in**, or in the market of its order when it pays what an edited order still owes. `stuck_attempts_of_an_order` is
  how many are of the second kind, and so name an order that already stands: the order of a checkout is made when its money arrives. A top-up of a wallet is for no sale and is not
  counted, and a payment that records no storefront is in `unattributed`.
* **`webhooks` counts the events of the window that came to nothing**, by what each part of the platform itself wrote down about them, and never the ones that were only late:
  `failed_carrier_events` is a carrier's event that failed, that the carrier contradicted when it was asked, or that is still unmatched or unconfirmed past the 24 hours it is tried
  again in; `failed_payment_events` is an event of MyFatoorah whose payment was not the one asked for (`mismatch`) or was verified as paid and could not be settled
  (`settle_failed`); `failed_shop_deliveries` is an event a shop asked to be told about and whose endpoint never accepted it, given up on after the last attempt. `failed_events` is
  the three together, and `failed_events_of_an_order` how many of the first two name an order.
* **An event is in the market of its order.** A carrier's event that names no order is in the country its connection names, a payment's in the storefront the payment was started in,
  and a shop's in the shop's one market. An event of none of these is in `unattributed`, and is **never put in a market by a guess**.
* **A window figure and a backlog are different things and the answer says which.** The payment attempts, the webhook events and the sync figures are of the window; the reconciliation breaks, the open
  shop issues, the pending approvals and the accounting postings are backlogs and are deliberately NOT bounded by it, because none of them stops being true because time passed and a
  figure that fell by itself when the window moved would read as the problem going away.
* `last_posted_at` is the latest entry that reached the books, whenever it was, for the same reason.
* **A table that has not been created answers zero rather than failing**, so a Saudi installation whose sales-channel tables are empty reads zeros -- which is the truth about it.
* **Nothing here names the seller world.** `open_shop_issues` and `pending_approvals` are counted by `App\Services\Marketplace\ShopIssueCounts`, which this service ASKS for counts;
  the first version of this endpoint read `seller_sla_breaches` directly and tripped `ReverseIsolationTest`, and the answer was to move the read rather than to exempt the file. A shop
  granted several markets belongs to no single one of them and is counted in `unattributed`.
* **Staff issues and escalations are not in these figures and are not sent at all**: the platform keeps no record of either, and a zero would read as "none open". `means` says so.
* Rows whose market is not recorded are in `unattributed` and **never counted as the default market**.

### `GET /devices`, `POST /devices`, `DELETE /devices/{id}`

The phones of **this session** that alerts are pushed to (L-16). Capability `alerts`: a device is only a way of receiving what the alerts endpoint already answers.

```
GET    /devices          -> {"data": {"generated_at": "...", "devices": [{"id": 4, "platform": "android", "topics": ["lavkoo_pa_level_1","lavkoo_pa_sa"], "registered_at": "..."}]}}
POST   /devices          <- {"platform": "android"|"ios", "push_token": "<=512 characters"}
                         -> {"data": {"id": 4, "platform": "android", "topics": ["lavkoo_pa_level_1","lavkoo_pa_sa"]}}
DELETE /devices/{id}     -> {"data": {"removed": true}}
```

* **The topics are the SERVER's.** A device cannot ask for one. The server names them from the grant and the level (`lavkoo_pa_<market>` for each market the grant allows,
  `lavkoo_pa_<market>_health` beside it for a grant that holds `health`, and `lavkoo_pa_level_<n>`), so a device cannot subscribe to a market its grant does not allow, nor to a topic
  of the seller app. The answer says which it was subscribed to. An alert raised from a health figure goes to the market's health topic and to no other: a push has to withhold from a
  grant what `GET /alerts` withholds from it.
* **The push token is never answered back.** A device is identified by an id of its own; `GET /devices` gives the platform, the topics and the moment it was registered, and no token.
* **A device belongs to the session, not to the admin**, and goes when the session does: signed out, revoked from another device, or evicted to make room. Registering the same device
  again in the same session REPLACES its topics, which is what a grant changed since needs.
* `DELETE` ends the registration and then unsubscribes the token, **in that order**, so a push service that cannot be reached still leaves nothing registered: the device is in no list and
  the answer is the same. The end of a session does so too, and never fails by it. The server keeps the row, with the topics it names, until the phone is off them. A device of
  another session is `404 device_not_found`.
* A platform that is not `android` or `ios` is `422 invalid_device_platform` (carrying `valid`); a missing, empty or over-long token is `422 invalid_push_token`.
* **A notification carries market, code and count and NO deep link to an entity**, deliberately: it is read on a lock screen by whoever is holding the phone. What the app does when
  one is opened is ask for the platform sign-in, check that the admin may see that market, select it and open its alerts; the entity is then `GET /alerts/{id}`. For anybody else, and
  for a session that has ended, it opens nothing.
* **What sends one is `gcc:platform-admin:alerts:push`** (sections 2 and 3), which ships off. Each alert of the severities the owner named is told **once while it stands and not once
  per run**, however its count or its severity moves; one that was over and is raised again is told again, at most once in a day. A run that dies between taking an alert and sending it
  has told nobody of that alert, and nobody is told twice; one the push service refused is tried again by the next run.
* **Before anything is sent every phone is brought up to date**, because a push reaches whoever is on a topic and there is no request at which the session and the grant would be asked
  again: a phone is taken off the topics its grant has lost since it registered and put on the ones it has gained, and one whose session a request would be refused with is forgotten.
  A grant that no longer holds `alerts` hears of none. So a phone hears alerts for as long as its session is open and its grant would show them, and no longer.
* **A phone counts as moved only when the push service has taken it.** Until then its row names every topic the phone may be on (`unsettled_at`, and `ended_at` for one whose registration is
  over), `GET /devices` shows those, and every run tries again; the phones beside it are brought up to date all the same. **An alert is not told while a phone that may not hear it may be on
  its topic**: it is held back, and told by the first run that finds the phone off. A run that left any of this to the next one ends with exit 1 and says how much.
* Audited as `devices.list`, `devices.register` (context: `device_id`, `platform`, `topics`) and `device.forget` (context: `device_id`, `removed`). No business data is read or written
  by any of the three, which is why they are in `RoutesTest`'s list of writing routes with a reason beside them rather than left to look like an exception.

### `GET /reports?market=SA&from=YYYY-MM-DD&to=YYYY-MM-DD`

ONE market's own summary over a window: its orders, its returns, what it sold, what it TOOK, the TAX it recorded and what was settled with its shops (L-13, L-14). Capability `reports`,
which **a grant has only when it names it**.

```json
{"data": {
  "market": "SA", "generated_at": "2026-11-17T09:00:00Z",
  "window": {"from": "2026-10-19", "to": "2026-11-17", "days": 30, "clamped": false, "timezone": "Asia/Riyadh"},
  "legal_entity": {"id": 3, "name": "...", "trade_name": "..."},
  "orders": {"total": 41, "by_status": {"pending": 4, "delivered": 30, "...": 7}},
  "returns": {"refund_requests": 3, "pending": 1},
  "sales": {"by_currency": [{"currency": "SAR", "legal_entity_id": 3, "legal_entity": "...", "orders": 30, "gross": "4210.00"}],
            "unpriced": {"orders": 2, "reason": "order_currency_not_recorded"}, "combined": null, "reason": "..."},
  "payments": {"by_method": [{"method": "mada", "currency": "SAR", "orders": 30, "paid_orders": 28, "unpaid_orders": 2, "paid": "4100.00"},
                             {"method": null, "currency": "SAR", "orders": 1, "paid_orders": 1, "unpaid_orders": 0, "paid": "40.00"}],
               "marketplace_orders_counted": false, "reason": null},
  "tax": {"by_currency": [{"currency": "SAR", "legal_entity_id": 3, "legal_entity": "...", "orders": 30,
                           "charged": "630.00", "included": "0.00", "tax_included_orders": 0, "included_not_recorded": 0}],
          "included_recorded": false, "reason": null},
  "settlements": {"by_currency": [{"...": "..."}], "reason": null}
}}
```

* **ONE market.** `market` is required and `all` is `422 one_market_only`. An unknown market is `invalid_market` (422) and a market outside the viewer's is `market_not_allowed` (403) --
  the same `MarketSelector` as every other read, so the refusal and the audited market are in one place.
* **No figure is ever added across two currencies.** Each row of `sales.by_currency` is one currency and one selling company. A combined figure exists ONLY when the owner has recorded
  a conversion rate, its source and its date, and is then sent with all three; otherwise `combined` is null and `reason` says why.
* **A market with nothing to say says so with a reason rather than a number**: no selling company recorded for the market (`legal_entity.reason`), orders that record no currency
  (`sales.unpriced.reason`), an absent settlement ledger (`settlements.reason`). A zero would read as "nothing was sold".
* `settlements` counts only what was **approved or paid** (`PlatformSettlementFigures`), by the company that settled it and in that company's own currency.
* **`payments` is what the market TOOK, by the method it arrived through.** `paid` sums `order_amount`, what the sale cost, over the orders whose payment status is `paid` and
  nothing else: an order part-paid or still waiting on a gateway is in `unpaid_orders` and carries no amount, because a figure that mixed money received with money expected would be
  neither. **It is not `orders.paid_amount`**: a checkout never writes that column, and a till writes the cash that was handed over into it, change included. An order that is edited
  after it was paid keeps its `order_amount` until the difference is paid or given back, so the figure moves when the money does; the difference is under the method the order was paid
  by. The figure is **before refunds**: goods sent back are in `returns` and in the refund's own records, and never change what the order took. A method the
  order does not record is its OWN row with `"method": null` -- never folded into the commonest one and never renamed `unknown`, since which methods a market actually takes money
  through is the question the figure is read for. `by_method` is null with `reason: order_payment_not_recorded` where the columns are not there.
* **`marketplace_orders_counted` says whether an order a marketplace sent can be in these rows at all.** Such an order records its market only while
  `gcc.sales_channels.dispatch.stamp_market` is on, and it ships off: until then it is in no market's rows of `payments`, `sales` or `tax`, which go by the market an order records,
  and is never counted as Saudi. (`orders` counts by the lines, and has it.) It is said beside the figure because a reader will compare the figure with the marketplace's own statement. It is a fact about the installation and not a count: how many
  such orders there are, over every market, is not for an admin of one.
* **`sold`, `took`, `tax` and `settled` are four figures and are never reconciled here.** What was billed, what arrived, what the authority is owed out of it, and what then left for
  the shops answer different questions; an order billed inside the window and paid after it makes the first two differ legitimately, and a reader who needs them to agree needs the
  dates, not a sum.
* **`tax` is a SUMMARY, not a compliant tax return**, which stays desktop work ([GCC-20-MOBILE-OR-DESKTOP](GCC-20-MOBILE-OR-DESKTOP.md)); no tax CONFIGURATION is in this API at all.
  `charged` is tax put ON TOP of the price (`orders.total_tax_amount`); `included` is tax that was already INSIDE a tax-included price (`orders.included_tax_amount`, D1-07). The two
  are **never added**: `total_tax_amount` is part of the order total and the included amount is not, so a sum would double the tax of a store running both models.
* **A tax-included sale is never read as carrying zero tax.** `included_not_recorded` counts the orders `tax_model` says were sold tax-included whose included amount nothing has
  written -- which is every one of them while `gcc.tax.record_included_amount` ships off -- and `tax_included_orders` is how many were sold that way at all, so "4 of 4" and "4 of 200"
  are different readings. An ordinary tax-on-top sale has no included tax to record and is NOT counted as a gap. Without `tax_model` there is no way to tell the two apart, so both
  counts are `null` rather than `0`, and `included_recorded` says whether the column exists at all.
* Audited as `reports.view`, whose context carries the market and the window.

### `GET /exports/orders?market=SA&from=YYYY-MM-DD&to=YYYY-MM-DD`

Takes ONE market's orders of a window OFF the platform as a CSV (L-14). Capability `export` **and** a second factor proved within the last few minutes
(`platform_admin_step_up`, L-15): it is the one route of the whole API that asks for both.

```
HTTP/1.1 200
Content-Type: text/csv; charset=UTF-8
Content-Disposition: attachment; filename=lavkoo-orders-sa-2026-10-19-to-2026-11-17.csv

# LAVKOO platform export
# operator: 7 Platform Owner
# market: SA
# window: 2026-10-19 to 2026-11-17
# taken_at: 2026-11-17T09:00:00Z
order_id,placed_on,status,market,legal_entity_id,currency,amount
```

* **Every file says who took it.** The first lines are a watermark -- the operator's id and name, the market, the window and the moment it was taken -- so a file found on a laptop names
  the person who asked for it. They are written as comment lines so that a spreadsheet still reads the header row, and the operator's name is stripped of commas and newlines and
  clipped, so the watermark cannot break the file it labels.
* **No customer is in it**: no name, no address, no telephone number, no e-mail. The columns are exactly the seven above.
* **The file is streamed and stored nowhere on the server.** Rows are read in chunks of 500.
* `all` is `422 one_market_only`, because what left the platform has to be one named market. An installation where an order records no market answers `409 order_market_not_recorded`
  rather than exporting rows it cannot attribute.
* **One operator may take a few an hour**: `GCC_PLATFORM_ADMIN_EXPORTS_PER_HOUR` (3 by default, **20 whatever is configured**), answered `429 platform_admin_throttled` with
  `Retry-After`. Counted per admin, not per address.
* The audit line (`exports.orders`) is written **before a single row is sent**, and says how many rows left the platform: `rows`, `file`, `from`, `to`. For a streamed answer the
  middleware runs before the body, so the count is taken in the controller on purpose rather than read off the response.

### `GET /audit-logs?page=&per_page=`

`{"data": [{"id", "admin_id", "action", "market", "token_id", "ip", "user_agent", "context", "created_at"}], "meta": {"scope", "page", "per_page", "has_more"}}`. Newest first, 25 to a
page, at most 100, and the page number is at most 1000. The **platform owner reads every line; a restricted admin reads only their own.** It never counts the table. `action` is one
of `auth.login` (a session was opened; its context says how: `mfa` is `totp` or `recovery_code` when the second factor was passed), `auth.login_failed`, `auth.logout`, `auth.mfa_challenge` (a good password, a challenge given),
`auth.mfa_failed`, `auth.mfa_locked`, `mfa.recovery_code_used` (its context holds `recovery_codes_left`), `me.view`, `sessions.list`, `session.revoke`, `sessions.end_others`, `session.evicted`, `session.idle_ended`, `session.grant_expired`, `markets.view`, `overview.view`, `figures.view`, `orders.view`, `returns.view`, `products.view`, `inventory.view`, `sellers.view`, `logistics.view`, `configuration.view`, `alerts.view`, `alerts.entities`,
`audit_logs.view`, `health.view`, `reports.view`, `exports.orders` (its context holds `rows`, `file`, `from`, `to`), `devices.list`, `devices.register` (context: `device_id`, `platform`, `topics`),
`device.forget` (context: `device_id`, `removed`), `auth.step_up` (context: `method`, `fresh_minutes`), the daily-operations actions of section 5a -- `support_issues.view`, `support_issues.assign` (context: `issue_id`, `from`, `to`, and `before` and `after` as on every act), `stock_reviews.view`, `stock_reviews.ask` (context: `review_id`, `product_id`, `seller_id`), `alerts.acknowledge` (context: `acknowledgement_id`, `alert_code`, `severity`), `market_notes.view`, `market_notes.write` (context: `note_id`, `note_length` -- never the text), `market_settings.view`, `market_settings.write` (context: `change_id`, `setting`, `cleared` -- never a value), `seller_task_approvals.view`, `seller_task_approvals.decide` (context: `approval_id`, `seller_id`, `task`, `decision` -- never the note), the actions of section 5b (`market_readiness.view`, and the names in its table with the ids they are about) -- `grant.created`, `grant.updated`, `grant.reactivated`, `grant.revoked`, `tokens.revoked`, and the console's `mfa.enrolled`, `mfa.confirmed`, `mfa.confirm_failed`, `mfa.reset`, `mfa.status`, `audit.pruned`. The hashes of the chain are not part of a line as the API shows it.
`context` of a request holds the status and the few parameters the API takes (`id`, `market`, `period`, `from`, `to`, `severity`, `condition`, `page`, `per_page`; `ended` for `sessions.end_others`) and, for an act of section 5a, what stood `before` it and what stands `after`; a `grant.*` line of a grant above level 1 holds `owner_approval`, where the owner's approval is written; never a password, a token, a challenge, a code, an e-mail or
any other value the request carried. `ip` is as sent; `user_agent` is cut at 255 characters. A line of the console carries `operator` (`user`, `host`) in its context, which only the platform owner is shown. **The keys of a `context` are sorted at every depth**, and a list inside it keeps its order: the stored value is the one part of a line that no presenter builds, and MySQL 8's `json` type gives an object's keys back ordered by length and then bytewise, so sorting them is what makes the answer the same bytes whichever engine the platform runs on. It is the same canonicalisation the line's own hash is taken over.

## 5a. Daily operations (level 2)

**Authorised by the owner on 2026-12-20 — «المستوى 2 فقط» — and recorded in [`DECISIONS.md`](DECISIONS.md). Level 3 is NOT authorised and no route below reaches one of its seven
actions.** These are the only routes of this API that change business data. Each carries three things no read above carries:

| | |
|---|---|
| `platform_admin_level:2` | The CLASS of act. The grant's level must be **one that may be granted** (`PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED`) and at least 2 — so a row carrying level 3, which only a restored dump or a SQL client could have written, is REFUSED rather than read as "higher than 2". The answer is `403 level_not_allowed`, with `level_required` and `level_held`. It is asked FIRST, so an operator whose class does not reach the action is never asked to prove a second factor for something they may not do at any freshness |
| a capability of its own | One per action, none of them given to a grant that names no capability (`PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT`). A write never reuses a read's key: a grant naming no capability holds every key that is not withheld, so a key folded into a read would be handed to every such grant retroactively |
| `platform_admin_step_up` | On every route that WRITES. The second factor was proved within the last few minutes, the same freshness the export asks for, answered `403 step_up_required` with `within_minutes` |

**Every act that writes and its line of the audit trail are ONE transaction.** A line that cannot be written undoes the act, so nothing is ever changed without a record of it; an act
that is refused leaves the one line every request leaves. The act holds the end of the trail from before its first read to its last write (`PlatformAdminActs`), so two operators who
act at the same moment take turns, and what the second one's line says stood before is what the first one left.

**The line says the market, the capability's own action, and what stood before and after**, in the same members on both sides, null where nothing stood. They are ids and states, and
never a value or a text the request carried: the line says which row to read, and the row says what was written.

| Act | `before` and `after` |
|---|---|
| `support_issues.assign` | `assigned_to`: the employee the issue was with, and the one it is with now |
| `stock_reviews.ask` | `open_review_id`: null before, since an ask is refused while one is open, and the ask that is open now |
| `alerts.acknowledge` | `acknowledgement_id`: the acknowledgement the list showed until then, or null for the first, and this one |
| `market_notes.write` | `note_id`: null before, since a note replaces nothing, and this note |
| `market_settings.write` | `change_id`: the change that was in force, or null when the setting had never been set, and this one. Neither value is on the line |
| `seller_task_approvals.decide` | `decision`: the one that stood for this market, shop and task, or null, and this one |

**None of them grants a permission, changes who may do what, moves money, publishes legal text, releases stock or alters whether a market may sell.**

### `GET /support-issues?market=SA&page=&per_page=`, `POST /support-issues/{id}/assignee`

Capability `support_assignment`. ONE market (`market`, required; `all` is `422 one_market_only`).

`{"data": [{"id", "market", "subject", "type", "priority", "status", "assigned_to", "assigned_by", "assigned_at", "created_at", "updated_at"}], "meta": {"scope", "market", "generated_at", "page", "per_page", "total", "has_more"}}`.
Newest first, 25 to a page, at most 50. **What the customer wrote is not in it, and neither is the customer**: no name, no address, no telephone number, no e-mail, and not the message either. An operator
deciding who takes an issue needs its kind and its age; what personal data a phone may show is the owner's decision and has not been taken. An issue that records no market is the **default market's**, the
rule every market-bearing table of this platform follows, so the default market reads its own and the unmarked ones and no other market reads an unmarked one.

`POST /support-issues/{id}/assignee` takes `assignee_id` and answers `{"data": {"id", "market", "from", "to"}}`. **The market is the issue's and is never sent**, so there is nothing for a caller to claim.
Three refusals besides the three above: `404 support_issue_not_found` for an issue that is not there; `403 market_not_allowed` for an issue of a market this operator may not see; `422 assignee_not_available`
for an employee who does not exist or whose account is switched off (one answer for both, so a list of ids cannot be sorted into "exists" and "does not" from a phone); and `422 assignee_not_in_market` for an
employee whose own country scope does not include the issue's market — **so one market's work cannot be put on another market's employee by an operator who may see both.** It writes who, when and by whom, and
nothing else. Until the migration that gives an issue a market has run, every one of these answers `503 support_issues_not_migrated`, as the API's own gate answers before its tables exist.

### `GET /stock-reviews?market=SA&page=&per_page=`, `POST /stock-reviews`

Capability `stock_reviews`. ONE market for the read (`market`, required; `all` is `422 one_market_only`); the ask sends no market at all.

`{"data": [{"id", "product_id", "seller_id", "market", "legal_entity_id", "requested_by", "requested_at", "note", "open", "closed_at"}], "meta": {"scope", "market", "generated_at", "page", "per_page", "total", "has_more"}}`.
Open asks first, newest first within each, at most 50 to a page. **Nothing of the stock itself is in it**: what the shelf says is the seller's answer and
is read through `inventory` and `products`, each behind its own capability.

`POST /stock-reviews` takes `product_id` and optionally a `note` of at most 2000 characters, and answers
`{"data": {"id", "product_id", "seller_id", "market", "legal_entity_id"}}`. **It writes no stock** -- not `products.current_stock`, not a variation, not
a hold, not a pool: the row records that the platform asked, and the seller still decides. The market and the company are COPIED from the product onto
the row, because a product may be moved to another market afterwards and the ask was made about the market it was in.

Its refusals, besides the three the class carries: `404 product_not_found`; `403 market_not_allowed` for a product of a market this operator may not
see; `422 product_has_no_seller` for an in-house product, a pending or deleted shop, or a seller id that names nobody -- **one answer for all four**, so
the state of a particular shop cannot be read off a phone; and `409 stock_review_already_open`. That last is **this action's rate limit**, and it is
stricter than a count per hour: one open ask per product stands until somebody closes it, whoever asks, which needs no clock and cannot be released by
emptying a cache. Until the migration that holds the asks has run, both routes answer `503 stock_reviews_not_migrated`.

### `POST /alerts/{id}/acknowledgement`

Capability `alert_acknowledgement`. It takes NO market: the alert's market is the alert's own.

The body may carry a `note` of at most 2000 characters. It answers `{"data": {"id", "alert_id", "alert_code", "market", "severity", "acknowledged": {"id", "by", "at", "note"}}}`.

**It silences nothing.** The alert keeps its severity and its place in `GET /alerts`, and gains the member `acknowledged` -- `{"id", "by", "at", "note"}`
for the latest acknowledgement of that condition in that market, or `null`. The member is on EVERY alert, null included, and null where the migration has
not run, because a client that has to ask whether a key exists reads two questions as one. Deciding that an alert does not MATTER is a different power of
a higher class and is not built; nothing of this one may be read as that decision.

**The row records the CONDITION, not the id.** An alert's id is `substr(sha1("{code}|{market}"), 0, 16)`, a presentation key derived from the code and the
market; the thing an operator acknowledged is "the pending-order backlog of Kuwait", which is those two columns.

**The id is resolved against the alerts of the markets you may see, as they are right now** -- which is the whole of the isolation, because a caller can
only name an alert they are being shown. So `404 alert_not_found` is the ONE answer for: an id that was never an alert; an alert of a market this operator
may not see; a health alert asked for by somebody who does not hold `health` (the same `PlatformAlertHealthFigures` rule the list uses, in one place for
exactly this reason -- an id over two public strings is a moment's work to guess); and a condition that was raised and has since cleared. Saying which
would answer, to a caller who may guess an id, whether a market they cannot see has a legal problem.

**Acknowledging a second time is NOT refused**, which is the opposite of `POST /stock-reviews` and for a reason: an ask is a request made of a seller, so
asking twice pesters somebody; an acknowledgement is a note to one's own team, so a second operator saying a day later that they have seen the same thing
is a fact worth keeping. Every acknowledgement is a row and the list shows the latest. It also lets a condition that clears and is raised again be
acknowledged again, which no one-row rule could manage here: nothing stores an alert's history, so there is no episode to scope such a rule to.

Until the migration that holds the acknowledgements has run, this route answers `503 alert_acknowledgements_not_migrated`.

### `GET /market-notes?market=SA&page=&per_page=`, `POST /market-notes?market=SA`

Capability `market_notes`. ONE market for both halves (`market`, required; `all`, and no `market` at all, are `422 one_market_only`), because a note is
ABOUT a market and there is no row to take the market from.

`{"data": [{"id", "market", "written_by", "written_at", "note"}], "meta": {"scope", "market", "generated_at", "page", "per_page", "total", "has_more"}}`.
Newest first, 25 to a page, at most 50.

`POST /market-notes` takes `note`, of at most 2000 characters and never empty, and answers the note as the list gives it. **It changes nothing anybody
acts on**: not a setting, not a figure, not a gate, not a notification, and the storefront of the market it names cannot see it. It is the handover note
one operator leaves the next.

**The log is append-only.** Nothing in this API edits or deletes a note, because a handover log that can be rewritten is not a record of what was known
at the time.

**The audit line holds the note's id and its LENGTH and never its text.** The trail's `context` has always held the status, the few parameters the API
takes and the identifiers an act names, and never a value the request carried; a note is a value the request carried. That rule is why this slice has a
table of its own rather than writing into the trail, which is where the candidate list pointed: the alternative was to rewrite the rule, and the rule is
a safety property rather than a wording.

An empty note, a note that is not text, and one past the limit are each `422 invalid_field` on `note` -- refused rather than filed as a blank line or
silently cut in half. Until the migration that holds the notes has run, both routes answer `503 market_notes_not_migrated`.

### `GET /market-settings?market=SA`, `POST /market-settings?market=SA`

Capability `market_settings`. ONE market for both halves (`market`, required; `all`, and no `market` at all, are `422 one_market_only`).

**THE SCOPE IS A LIST OF THREE AND NOT A CLAUSE**, because the candidate row's "selected local operational settings" is the phrase that can quietly
become anything -- `business_settings` is where this platform keeps settings that are not operational as well:

| setting | what it is for | longest |
|---|---|---|
| `support_telephone` | the number this market shows a customer who needs help | 32 |
| `delivery_window` | what this market tells a customer about when an order arrives, as TEXT -- not a charge and not a carrier rule | 120 |
| `order_note_template` | the wording an order note starts from in this market | 2000 |

**None of the three moves money, opens or closes a market, publishes legal text or alters tax.** The read's meta carries both lists: `settings_in_scope`
and `not_in_scope`, the second naming the currency, the activation state, the lifecycle, the legal entity, tax, commission, the payment gateways and the
theme, each with the reason it is somebody else's. Every key outside the scope is `422 invalid_field` on `setting` **with the three in the answer**, so a
caller never has to guess.

`{"data": [{"setting", "means", "limit", "set", "value", "changed_by", "changed_at"}], "meta": {..., "settings_in_scope", "not_in_scope"}}`. Every
setting of the scope is answered whether or not it has ever been set. **`set: false` and a null value means nobody has ever set it; `set: true` with a
null value means an operator CLEARED it** -- two different facts, and a screen that showed them alike would be lying about one.

`POST /market-settings` takes `setting` and `value` (null, or absent, or an empty string, all CLEAR the setting) and answers
`{"data": {"id", "market", "setting", "from", "to"}}`. **The log is append-only**: every change is a row and the newest row of a pair is the current
value, which is how `from` is known without the audit trail having to carry either value. The line carries `change_id`, `setting` and `cleared`, and
neither the old value nor the new one -- the rule the trail has always followed. A value past that setting's own limit is `422 invalid_field` on
`value`.

**Nothing on the storefront reads these values yet.** A Saudi shopper sees exactly what they saw before: the three keys are recorded and answered here
and nowhere else, and wiring a market's shop front to them is a separate change behind a switch that ships off. Until the migration has run, both routes
answer `503 market_settings_not_migrated`.

### `GET /seller-task-approvals?market=SA&page=&per_page=`, `POST /seller-task-approvals?market=SA`

Capability `seller_task_approvals`. ONE market for both halves (`market`, required; `all`, and no `market` at all, are `422 one_market_only`), and the
shop must SELL in that market.

**A DECISION HERE GRANTS NOTHING, and that is the whole of this route.** The three tasks in scope are already keys of the shop's own permission
catalogue. An approval lets a permission the SHOP'S OWNER already delegated go on applying; withholding one, or never deciding at all, only narrows. So
the platform's decision becomes necessary and the owner's delegation stops being sufficient -- a requirement added, which is the opposite of granting,
and the reason this act is of level 2 rather than of the class above it. No row of its table, and no value of its switch, gives a member of a shop's team
a task their own role does not list, and **the shop's owner is never held to it**, because an owner is not a delegate and is answered before any
permission is read.

| task | what it is |
|---|---|
| `payouts.request` | a member of the shop's team asking for the shop's money to be paid out |
| `promotions.manage` | a member of the shop's team creating or changing the shop's discounts and coupons |
| `staff.manage` | a member of the shop's team adding, changing or switching off another member of it |

A task is in scope only if all three hold: it is already a key of the shop's catalogue, so no new power is invented; a decision about it can only
narrow; and it is a WRITE the owner delegated to somebody else. The read's meta carries both lists -- `tasks_in_scope` and `not_in_scope`, the second
naming the four reads of the catalogue and `products.manage`, `orders.manage`, `inventory.manage` and `shop_settings.manage`, each with its reason -- so
a missing task can be told from a forbidden one. Every key outside the scope is `422 invalid_field` on `task` **with the three in the answer**.

`{"data": [{"id", "market", "seller_id", "task", "means", "decision", "decided_by", "decided_at", "note"}], "meta": {"scope", "market", "generated_at",
"page", "per_page", "total", "has_more", "tasks_in_scope", "decisions", "not_in_scope", "enforced"}}`. Newest first, 25 to a page, at most 50. It is the
WHOLE log and not only what is in force, because a decision that was reversed is what a reader most wants to see. **`enforced` says whether a decision
bites today**: the switch `gcc.seller.task_approvals` ships OFF, and off means a shop's team is held to exactly what its owner delegated and to nothing
else.

`POST /seller-task-approvals` takes `seller_id`, `task`, `decision` -- `approved` or `withheld`, and there is no third value -- and an optional `note`
of at most 2000 characters, and answers `{"data": {"id", "market", "seller_id", "task", "from", "to"}}`. **The log is append-only**: a reversal is a
second row and the newest row of a (market, shop, task) triple is the decision in force, which is how `from` is known without the audit trail having to
carry the note. The line carries `approval_id`, `seller_id`, `task` and `decision`, and **not a word of the note** -- the rule the trail has always
followed, and the reason this slice has a table of its own.

A shop that does not sell in the market is `404 shop_not_in_market`, and that is ONE answer for four situations -- the id is nobody, it is not a shop, it
is no longer approved, or it trades elsewhere -- because telling them apart would let the standing of a particular shop, or the membership of another
market's shop list, be read off a phone. "Sells in the market" is the market's own vendor list narrowed to one shop, so a shop that may be decided about
in a market is exactly a shop that market's card lists.

**With the switch on, silence refuses.** A task with no decision recorded is not approved, so turning it on before any decision has been taken takes
those three tasks off every shop's team until an operator decides; that is deliberate, because a requirement that failed open would be a gate that
refuses nothing. It is inert until its table exists. Until the migration has run, both routes answer `503 seller_task_approvals_not_migrated`.

## 5b. Daily management and theme drafts (level 2)

**Asked for by the owner on 2026-12-25** (sections 13 to 16 of the directive "Complete beauty platform experience, theme content and mobile admin expansion") and recorded in
[`DECISIONS.md`](DECISIONS.md), and widened by the owner on 2026-12-26 (section 5c). What each function the directive lists has become -- there already, added, or waiting for the owner -- is in
[GCC-20-DAILY-MANAGEMENT-AUDIT.md](./GCC-20-DAILY-MANAGEMENT-AUDIT.md). **Nothing here is of level 3**, and what this section leaves out by name is the end of an order (delivered,
cancelled, returned, failed) and switching a campaign on. A price, a stock, switching a coupon on and **publishing a theme** are in section 5c, each behind a capability of its own.

Every route below carries what section 5a says of an act, in the same order, and three things more:

| | |
|---|---|
| `platform_admin_act_limit` | On every route that WRITES: `GCC_PLATFORM_ADMIN_ACTS_PER_HOUR` (240 as it ships, at most 1000) acts of this section in an hour for one admin, whichever they are, and then `429 platform_admin_throttled` with `Retry-After`. It is asked last, so a request that was refused for another reason is not counted. |
| The employee's own role | The admin's role in the PANEL has to hold that part of it in that market, as it does when they sit at the panel: `403 panel_permission_missing`, with `module`. What the phone may do is the narrower of the two answers, the capability and the role. Where the countries of an employee name roles of their own (`gcc.staff.country_roles`), a theme asks the role of the market it is of, and a row that several markets share -- an offer, a banner, a set, the theme other markets are served -- asks the role of every one of them. |
| The panel's own service | Each act is done by the service, the action or the model the panel does it with. What the panel refuses is `409 not_possible` with its sentence in `reason`, and nothing is kept. |

The line of each act says the market and what stood before and after, as in section 5a: ids, states and codes, the NAMES of the fields that were rewritten, and never a word that was written.

| Act | Capability | `before` and `after` |
|---|---|---|
| `own_products.draft` | `product_drafts` | `state`: null, `hidden`; `code` |
| `own_products.words` | `product_words` | `rewritten`: none, the fields |
| `own_products.picture` | `product_pictures` | `main`: the file it was, the file it is; or `gallery`: how many there were and are |
| `own_products.visibility` | `product_visibility` | `state` |
| `order_steps.move` | `order_steps` | `status` |
| `support_issues.status` | `support_status` | `status` |
| `banners.draft`, `banners.visibility` | `banner_drafts`, `banner_visibility` | `state` |
| `banners.words` | `banner_words` | `rewritten` |
| `banners.picture` | `banner_pictures` | `picture`, `mobile_picture` or both: the file it was, the file it is |
| `coupon_drafts.write` | `coupon_drafts` | `state`: null, `draft`; `code` |
| `campaign_drafts.write` | `campaign_drafts` | `state`: null, `draft` |
| `theme_draft.start` | `theme_drafts` | `draft_id` |
| `theme_draft.step` | `theme_drafts` | `stamp` |
| `theme_starts.begin` | `theme_starts` | `draft_id` |
| `theme_parts.add` | `theme_additions` | `stamp` |
| `theme_section.words` | `theme_words` | `stamp` |
| `theme_pictures.keep` | `theme_words` | `picture_id` |
| `theme_draft.order`, `theme_section.visibility` | `theme_arrangement` | `stamp` |
| `theme_look.write` | `theme_look` | `stamp` |

`own_products`, `banners` and `themes` only read: they open the lists, and `order_steps`, `coupon_drafts` and `campaign_drafts` open both the reading and the act, as the
keys of section 5a do. `market_readiness` is a read of level 1. All twenty-two, and the nineteen of section 5c, are in `NOT_GIVEN_BY_DEFAULT`, so no grant that exists gained any of them.

### `GET /market-readiness?market=KW`

Capability `market_readiness`, any level. ONE market. `{"data": [{"requirement", "is_met"}], "meta": {"market", "generated_at"}}`: every requirement the panel asks before a market can be
sold in, in the order it asks them (`App\Services\Storefront\StorefrontPreflight`). It opens and closes nothing.

### `GET /own-products?market=KW&state=&search=&page=&per_page=`, `GET /own-products/{id}`

Capability `own_products`. The platform's OWN products of one market, newest first, 25 to a page and at most 50: `{"id", "name", "code", "state", "picture", "updated_at"}`. `state` is `visible` or
`hidden`; `search` is part of a name or a whole code. A seller's product is not in it, and asked for by its id it is `404 product_not_found`, as is one of a market this operator does not see. `meta` adds what a form needs: `locales`, the languages a
product can be written in, `categories`, and `guide`, what fits a picture of a product. One product adds `market`, `words` (`locale`, `name`, `description` for every language), `pictures`, `most_pictures`, `guide`, `has_price`, `details` (`code`, `category_id`, `unit`,
`minimum_order_qty`) and `units`, the ones the platform sells in. **No price, stock, tax or cost is in either answer**: the price and the stock are read with a capability of their own (section 5c).

### `POST /own-products?market=KW`

Capability `product_drafts`. A form (`multipart/form-data`): `words[en][name]` (required) and the other languages beside it with `name` and `description`, `code` (6 to 20 letters and digits,
of no other product of the market), `category_id` and `picture`. The product is physical, hidden, **without a price and without stock**, whatever else the form names: somebody at the panel finishes it.

### `POST /own-products/{id}/words`, `POST /own-products/{id}/pictures`, `POST /own-products/{id}/visibility`

Capabilities `product_words`, `product_pictures`, `product_visibility`. The market is the product's and is never sent.

* `words`: `locale` and `name`, `description` or both. Only that language changes.
* `pictures`: a form with `picture` and `place`. `main` takes the place of the main picture, `gallery` adds one at the end, up to `most_pictures`. No picture is removed from here, and the file that was replaced is kept.
* `visibility`: `state`. A product that has no price (`product_has_no_price`) or is not approved (`product_is_not_approved`) is not shown.

**A `guide` says what fits a picture before it is sent**: `width`, `height`, `ratio`, `least_width`, `least_height`, `largest_kb`, `aim_kb`, `formats` and the rest of an entry of `config/media-specifications.php`, the one
place those figures stand and the one the forms of the panel are read from. The door still decides.

### `GET /orders/{id}/step`, `POST /orders/{id}/step`

Capability `order_steps`. `{"id", "market", "status", "next"}`: where the order stands and the steps ahead of it, out of `pending`, `confirmed`, `processing` and `out_for_delivery`. `next` is empty from the
last of them on. An order of a market this operator does not see is `404 order_not_found`, like one that is not there. The body of the act is `from`, the status the operator was looking at, and `to`. It is the panel's own action with every guard and every message it sends to the customer. An order that
somebody moved meanwhile is `409 not_possible` with `order_status_changed_meanwhile` and its `status`. **Delivered, cancelled, returned and failed are not here**: each of them settles money, points or stock. Delivered and cancelled have addresses and capabilities of their own (section 5d).

### `POST /support-issues/{id}/status`

Capability `support_status`. `status` is `open` or `close`. The customer is written nothing.

### `GET /banners?market=KW&page=&per_page=`, `POST /banners?market=KW`

Capabilities `banners` and `banner_drafts`. The banners customers of the market can be shown, and in `meta` the `places` a new one can be for and the `guides`: for a banner of every place, what fits its `picture` and its
`mobile_picture`. `mobile_picture` of a row is null when phones show the other one. `may_change` is false for a banner that also runs in a
market this operator does not see. The pictures a theme minted for itself are not in the list. A new one is a form: `place`, `url` (http or https), `picture`, and `title`, `sub_title`, `button_text` and
`mobile_picture` when wanted. It is hidden, and of this market alone.

### `POST /banners/{id}/words?market=KW`, `POST /banners/{id}/visibility?market=KW`

Capabilities `banner_words` and `banner_visibility`. The words are `title`, `sub_title` and `button_text`, and only the ones that are named change. `state` is `shown` or `hidden`. A banner that also runs
elsewhere is `409 not_possible` with `banner_also_runs_in_another_market`. A popup stands another popup down, so only an operator who sees every market shows one.

### `POST /banners/{id}/picture?market=KW`

Capability `banner_pictures`. A form with `picture`, `mobile_picture` (the one phones and the apps show) or both, held to the rules of a new banner's; the one that is not sent stays. A banner that is
shown goes on being shown, with its new picture. A banner that also runs elsewhere is refused like its words. **The file that was replaced is deleted once the change and its line are kept, and only when no other
banner, no theme and no campaign names it** (`App\Utils\BannerFileHolders`): a banner copied for another market or for a draft names the file of the one it was copied from.

### `GET /coupon-drafts?market=KW&page=&per_page=`, `POST /coupon-drafts?market=KW`

Capability `coupon_drafts`. The platform's coupons of the market that are switched off. A new one is one kind, a discount for everybody that the platform bears: `title`, `code`, `discount_type`
(`percentage` or `amount`), `discount`, `min_purchase`, `max_discount` (for a percentage), `limit`, `start_date` and `expire_date`, in the money of the market and by the panel's own rules of the figures.
**It is stored switched off, and a customer who types its code is answered as if there were none** until somebody switches it on, at the panel or with `POST /coupons/{id}/state` (section 5c).

### `GET /campaign-drafts?market=KW&page=&per_page=`, `POST /campaign-drafts?market=KW`

Capability `campaign_drafts`. `name`, `page` (one of `meta.pages`), `starts_at` and `ends_at`. A draft that changes no page: what it shows, and starting it, are the panel's.

### `GET /themes`

Capability `themes`. Every market of the grant in which the employee's role holds the themes, **whichever they are**: `{"market", "can_be_edited", "theme", "published", "draft"}`. `theme.is_own` is false
where a market is served another one's theme. A market added to the platform is in this answer without a change of the app.

All the reads of a theme answer their labels in the language of the `Accept-Language` header, which the app sends with every request.

### `GET /theme-versions?market=KW`

Capability `themes`. The versions of the market's theme, newest first: `{"id", "label", "state", "created_at", "published_at"}`. Bringing one back is in section 5c.

### `GET /theme-draft?market=KW&page=home`, `POST /theme-draft?market=KW`

Capabilities `themes` and `theme_drafts`. One page of the draft: `draft_id`, `stamp`, `steps` (`undo`, `redo`), `draft`, `pages`, `page` and `sections` in their order, each with `label`, `is_visible`,
`is_scheduled`, `cards` and `picture`. `404 theme_draft_not_found` when there is none; the `POST` starts one from the version customers see, and `409` with `theme_draft_is_there_already` while there is one.

**The stamp is the check of the web editor.** Every change of a draft is sent with the `stamp` it was read with. A draft that somebody changed meanwhile is `409 theme_draft_changed` with the `stamp` it
has now, and nothing is written. Every change answers `{"draft_id", "stamp", "steps"}`, and is one step of the undo the web editor has.

### `GET /theme-starts?market=QA`, `POST /theme-starts?market=QA`

Capabilities `themes` and `theme_starts`. For a market that has no theme of its own, which `POST /theme-draft` answers with `404`. The read answers `has_its_own`, `starters` (the ready-made themes: `key`, `name`,
`about`, `picture`, `pages`, `sections`, and in `left_out` the kinds of category the shop has nothing on sale for, whose sections it would leave out) and `themes`: what customers of the operator's OTHER markets see, and
only of the markets in which their role holds the themes. The act takes `starter` or `from_market`, and answers `draft_id`, `stamp`, `steps`, `left_out` and `not_brought` (how many products, pictures and banners could
not come along). It is the panel's library (`StarterThemeLibrary`) and the panel's copier (`ThemeCopyToMarket`). **The theme it makes is not in use, and customers of the market go on seeing what they saw**; a
banner a copied theme draws is copied as a theme's banner, which has no place of its own on the site. A market that has a theme is `409` with `market_has_a_theme_of_its_own`.

### `GET /theme-parts?market=KW&page=home`, `POST /theme-parts?market=KW`

Capabilities `themes` and `theme_additions`. The ready-made sections of the web editor's library that can stand on that page: `key`, `name`, `about`, `picture` and `cards`. The act takes `stamp`, `page`, `part` and, when
wanted, `after` (the section it comes after; last without it), and answers the draft's new `stamp` and `section_id`, whose words and pictures are then changed like any other section's. One step of undo takes it away.

### `POST /theme-draft/step?market=KW`, `POST /theme-draft/order?market=KW`

Capabilities `theme_drafts` and `theme_arrangement`. `step` takes `stamp` and `direction` (`undo` or `redo`). `order` takes `stamp`, `page` and `sections`: every section of the page once, in the order it is to have.

### `GET /theme-sections/{id}?market=KW`

Capability `themes`. The form of a section and of each of its cards. **The fields come from the registry of the web editor**, so the app holds no list of components: `key`, `type` (`text`, `textarea`, `image`,
`link`, `boolean`, `select`, `number`, `color`), `label`, `hint`, `value`, `options`, `min`, `max`, `step`, `languages` and, for a picture, its `guide` as the section is set now. A picture that has a version for phones (`image_mobile`) or for the app (`image_app`) is followed by a field for each, because that one is what a phone goes on showing when only the first is changed. `only_on_the_web` counts the fields that need the web editor and are not in the form.

### `POST /theme-sections/{id}/words?market=KW`, `POST /theme-sections/{id}/visibility?market=KW`

Capabilities `theme_words` and `theme_arrangement`. `words` takes `stamp`, `fields` (keys of the form with their new values) and `card` for one card. A key the form does not have, or a value its field does
not take, is `422 invalid_body` with `fields`, and nothing of the change is kept. `visibility` takes `stamp`, `state` (`visible` or `hidden`) and `card`.
**A banner customers see is never changed by it**: a card that shares one is given a row of its own in the draft (`ThemeBannerLink::DRAFT_ONLY`).

### `GET /theme-look?market=KW`, `POST /theme-look?market=KW`

Capabilities `themes` and `theme_look`. The colours of the brand's roles in light and dark, four settings of the glass and three of the motion, each with its value and its limits, and in `contrast` the
pairs that cannot be read now. The act takes `stamp` and `look`, only the settings that change. **A colour that makes something unreadable is refused** (`colours_cannot_be_read_on_each_other`, with the pairs in
`contrast`), by the check the web editor shows as a warning. The other settings of a look are the web editor's.

### `GET /theme-pictures?market=KW&page=`, `POST /theme-pictures?market=KW`

Capabilities `themes` and `theme_words`. The pictures kept for the market's theme (`{"items", "more"}`), and a form with `picture` and `label` that adds one. It is shown nowhere until a draft names it.

### `GET /theme-preview?market=KW&version=`

Capability `themes`. `{"url", "expires_in"}`: the link the web editor gives for the draft, or for the version named. It ends by itself, and the trail does not keep it.

## 5c. Prices, stock, offers, sets, coupons and the publication of a theme (level 2)

**Allowed by the owner on 2026-12-26** ([`DECISIONS.md`](DECISIONS.md)): from the phone the platform's own products may be given a price and a stock, offers, sets of products and coupons may be made, changed and switched, and a
theme may be published and brought back. It is not an approval of level 3: the end of an order, refunds, permissions, keys, legal text, opening a market and messages to customers have no route.

Every route carries what sections 5a and 5b say of an act, in the same order. What is new:

| | |
|---|---|
| A capability for each act | None is in a grant that exists: all nineteen are in `NOT_GIVEN_BY_DEFAULT`, and `platform-admin:grant` has to name them. |
| `platform_admin_step_up:weighty` | A price, a stock, publishing and bringing a version back ask for a proof of the second factor made within `GCC_PLATFORM_ADMIN_WEIGHTY_STEP_UP_MINUTES` (2 as it ships, never longer than the ordinary minutes). |
| What the person saw | Each act names it: `seen` for a price, a stock and the live versions, `stamp` for an offer, a coupon, a set and a draft, `draft_id` for a restoration. When it is not what stands, nothing is written and the answer is 409 with `current`. |
| A repeat | An act that finds the row as it was asked to be answers 200 and writes nothing twice. |

A stamp is an opaque text: it is sent back as it was read.

| Act | Capability | `before` and `after` |
|---|---|---|
| `own_products.details` | `product_details` | the members that changed |
| `own_products.price` | `product_prices` | `price`, `discount`, `discount_type`, and in `variants` the price of each variant that changed, by its key |
| `own_products.stock` | `product_stock` | `stock` |
| `offers.draft`, `offers.switch` | `offer_drafts`, `offer_switch` | `state`; the offers that were switched off with it are in `stood_down` |
| `offers.change` | `offer_changes` | `start_date`, `end_date`; the languages that were rewritten are in `rewritten` |
| `offers.products` | `offer_products` | `products`: how many there were and are; which are in `added` and `removed` |
| `coupons.change` | `coupon_changes` | the `code`, the figures and the days that changed; `title` is named under `rewritten` |
| `coupons.switch` | `coupon_switch` | `state` |
| `product_sets.draft`, `product_sets.switch` | `product_set_drafts`, `product_set_switch` | `state` |
| `product_sets.change` | `product_set_changes` | `rules`, `sort_by`; `name` is named under `rewritten` |
| `theme_versions.keep` | `theme_versions` | `draft_id` |
| `theme_publication.publish` | `theme_publication` | `web`, `app`: the version each serves |
| `theme_versions.restore` | `theme_restoration` | `draft_id` |

`product_figures`, `offers`, `coupons` and `product_sets` only read; what a publication would change is read with `themes`.

### `POST /own-products/{id}/details`

Capability `product_details`. One or more of `code`, `category_id` (a main category), `unit` and `minimum_order_qty`, by the rules of the panel's form. A digital product has no unit (`product_has_no_unit`).

### `GET /own-products/{id}/figures`

Capability `product_figures`. `{"id", "name", "market", "state", "currency", "decimals", "price", "discount", "discount_type", "stock", "held", "variants", "price_is_not_set_here", "stock_is_not_set_here", "reasons"}`. Amounts are text in the money of
the market with its decimals. `held` is what is promised to orders. A variant has `key`, `price`, `stock` and `held`. `price_is_not_set_here` and `stock_is_not_set_here` are null, or the reason the act would answer. `reasons` are the ones a change of stock can give.

### `POST /own-products/{id}/price`

Capability `product_prices`, second factor of the weighty kind. `price`, `discount`, `discount_type` (`percent` or `flat`), `variants` (`[{"key", "price"}]`) and `seen`, which holds the same members as they were read. An amount with more
decimals than the money of the market has is refused and never rounded. The rules are the panel's: a price of nothing (`price_is_zero`) and a discount that is not below the price (`discount_is_not_below_the_price`) are refused, and a digital product
that is priced by its files is priced on the web (`product_is_priced_by_its_files`). An order that was placed keeps its price: it holds its own.

### `POST /own-products/{id}/stock`

Capability `product_stock`, second factor of the weighty kind. `stock`, `seen`, `reason` (one of `reasons`), `note`, and `variant` for a product that has them. It is one movement of the inventory ledger, by the service the panel's stock screen uses.
**A stock below what is held for orders is refused** (`stock_is_below_what_is_held`, with `held`, the least there may be). Units held under a key no variant has any more count too: what the other variants have to spare covers them, and the variant that is being set covers the rest. **A change that cannot be written in the ledger is not made** (`stock_change_could_not_be_written_down`). A product that is not counted (`product_is_not_counted`) and one whose stock the warehouse sets (`stock_is_set_by_the_warehouse_sync`) are refused too.

### `GET /offers?market=KW&search=&page=&per_page=`, `GET /offers/{id}?market=KW`

Capability `offers`. The flash deals and featured deals that run in the market: `{"id", "title", "kind", "state", "words", "start_date", "end_date", "picture", "products_count", "may_change", "stamp"}`. `may_change` is false for an offer that
also runs in a market the operator does not see. `meta` holds `kinds`, `locales` and `guide`. One offer adds `products`, those of this market (`products_count` counts those of the other markets it runs in too), and, with `search`, `found`: what customers can buy in the market and is not in the offer.

### `POST /offers?market=KW`, `POST /offers/{id}?market=KW`

Capabilities `offer_drafts` and `offer_changes`. A form: `kind` (a new one only), `words[en]` and the other languages, `start_date`, `end_date`, `picture`; a change adds `stamp`. A new offer runs in this market alone and is switched off.

### `POST /offers/{id}/products?market=KW`, `POST /offers/{id}/state?market=KW`

Capabilities `offer_products` and `offer_switch`. `add` and `remove` are lists of ids; a product customers cannot buy in the market is refused (`product_is_not_sold_in_this_market`). `state` is `active` or `draft`, with `stamp`. As in the panel one offer of a kind is on
in a market, so switching one on switches the other off and says which in `stood_down`; that is refused while the other also runs in a market the operator does not see (`offer_would_replace_one_of_another_market`).
`offer_has_ended` and `offer_has_no_products` are refused too.

### `GET /coupons?market=KW&state=&page=&per_page=`, `POST /coupons/{id}?market=KW`, `POST /coupons/{id}/state?market=KW`

Capabilities `coupons`, `coupon_changes` and `coupon_switch`. The platform's coupons of the market, on and off, with their figures in its money, `may_change` and `stamp`. A change is `stamp` and every field of a new coupon; it does not switch one on, and an order that used the coupon keeps
the discount it was given. A coupon that names a seller or a customer is switched here and changed on the web (`coupon_is_changed_on_the_web`). Switching changes `status` and nothing else: who pays for a coupon a shop is asked to share is decided where an order is placed, from what the shop agreed to. A coupon whose days are over is not switched on (`coupon_has_ended`).

### `GET /product-sets?market=KW&page=&per_page=`, `GET /product-sets/{id}?market=KW`

Capability `product_sets`. The sets a section of a theme can be filled from: `{"id", "state", "name", "rules", "sort_by", "may_change", "stamp"}`, and in `meta` what a form needs (`fields`, `sorts`, `categories`, `brands`). One set adds `products`, the first ones its rules find in this market, whether or not it is switched on.

### `POST /product-sets?market=KW`, `POST /product-sets/{id}?market=KW`, `POST /product-sets/{id}/state?market=KW`

Capabilities `product_set_drafts`, `product_set_changes` and `product_set_switch`. `name`, `rules` (`[{"field", "operator", "value"}]`) and `sort_by`, with `stamp` for a change. **A set is one row for every market**, so only an operator who sees every market of the platform writes one
(`product_set_belongs_to_every_market`). A new one is switched off.

### `GET /theme-publication?market=KW`, `POST /theme-publication?market=KW`

Capabilities `themes` and `theme_publication`, the act with the second factor of the weighty kind. The read: `theme`, `draft` with its `stamp`, `live` (`web` and `app`, the version each serves), `markets` (the open markets that see this theme), `may_publish`, `surfaces`, and what the last check of the web editor says, `blocking` and `warnings`.
The act: `draft_id`, `stamp`, `seen` (`{"web", "app"}`, the ids that were live, null for none), `note`, and `surface` where the website and the apps are published apart (`website_and_apps_are_published_together`). A draft with something in `blocking` is not published (`theme_is_not_ready_to_publish`).
A market without a theme of its own is served the default market's, so a publish of that one changes them all: an operator who does not see every market in `markets` is refused (`theme_is_seen_in_markets_that_are_not_yours`). While the default market has no theme in use, `markets` holds every open market that is served none.
The employee's role at the panel has to hold `theme_publish` in each market of `markets`, which having the themes does not give.

### `POST /theme-versions?market=KW`, `POST /theme-versions/{id}/restoration?market=KW`

Capabilities `theme_versions` and `theme_restoration`, the second with the second factor of the weighty kind. Keeping: `draft_id`, `stamp` and `name`; the draft stays as it is under that name and work goes on in a copy. Bringing back: `draft_id`, the draft in use as it was read, or null. **An earlier version comes back as a new
draft**, as at the panel, so customers see it once it is published; the draft that stood stays among the versions.

## 5d. Ending an order, its rider, a transfer, and the answer to a customer (level 2)

Built on the owner's order for the package "running the shop from the phone" (SEL-04), each behind a capability of its own. **None is given to anybody as shipped**: all five are in `PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT`, so a grant has one only where somebody
wrote it into it, and the API itself ships switched off. Every act runs through the panel's own code, needs a second factor proved a short time ago, counts for the hourly limit and leaves its line in the trail with what stood
before and after. Delivering, cancelling and confirming a transfer are of the weighty kind (section 5c).

The market is the row's own and is never sent. An order or an issue of a market this operator does not see is `404`, like one that is not there. Every read says `is_possible` and, where it is not, `why_not`; the act refuses with
the same word as `409 not_possible`. A refusal of the panel's own code arrives as `409 not_possible` with the panel's sentence as its reason. **Refunds are not here**, and neither is anything that decides about one.

### `GET /orders/{id}/delivery`, `POST /orders/{id}/delivery`

Capability `order_delivery`. `{"id", "market", "status", "payment_method", "is_paid", "total", "is_possible", "why_not"}`; `total` is written by the shop's own money writer. The body of the act is `from`, the status the operator
was looking at. An order paid online or by transfer is `money_is_not_confirmed` until the payment gateway or the administration has confirmed the money; cash on delivery is as at the panel. An order that ended is `order_is_over`.

### `GET /orders/{id}/cancellation`, `POST /orders/{id}/cancellation`

Capability `order_cancellation`. The same answer and the same body. A paid order is `money_would_go_back`: cancelling it decides about a refund, which stays on the web.

### `GET /orders/{id}/rider`, `POST /orders/{id}/rider`

Capability `rider_appointment`. `{"id", "market", "status", "rider_id", "is_possible", "why_not", "riders": [{"id", "name"}]}`: the riders are those the panel offers for this order. The body is `rider_id` and `seen`, the rider
that stood there when it was read, `0` for nobody. `nothing_to_carry` for an order without a parcel, `a_company_carries_it` where a courier company does, `not_a_rider_of_this_order`, and `rider_changed_meanwhile`.

### `GET /orders/{id}/offline-payment`, `POST /orders/{id}/offline-payment`

Capability `offline_payments`. `{"id", "market", "status", "is_paid", "total", "said": [{"name", "value"}], "note", "stamp", "is_possible", "why_not"}`: what the customer wrote about the transfer. The body is `stamp`, which
stands for exactly what was read. `not_paid_by_transfer`, `already_confirmed`, and `has_a_balance_of_an_edit` for an order whose edit left money open, which is confirmed at the panel.

### `GET /support-issues/{id}/answers`, `POST /support-issues/{id}/answers`

Capability `customer_answers`. `{"id", "market", "subject", "status", "last_id", "longest", "lines": [{"id", "by", "text", "pictures", "at"}]}`, the oldest line first, `by` either `customer` or `desk`. Who the customer is, is not
said, and pictures are counted and not shown. The body is `text`, as long as `longest`, and `seen`, the `last_id` that was read: something written meanwhile is `409 support_issue_changed`. An answer opens the issue again, and
the customer reads it where they read those of the panel.

## 5e. The running costs of a shop (level 2)

Four capabilities, `expenses`, `expense_entry`, `expense_approval` and `expense_payments`, **given to nobody as shipped**. Everything here is `404` until the switch of the phone is opened in the settings of the expenses.
Each request names ONE `market`, which is the company. The roles of the settings of the expenses are asked besides the capability, so a key opens nothing its holder may not do at the panel. An expense of another company, or of a
colleague for an employee who reads their own alone, is `404 expense_not_found`. A refusal of the rules is `409 not_possible` with the sentence of the panel as its reason and its name as `rule`. What the app needs for it is in `docs/odoo/expenses.md`.

### `GET /expenses-desk`, `GET /expenses`, `GET /expenses/{id}`, `GET /expenses/{id}/papers/{paper}`

Capability `expenses`. The desk answers what the month cost (null for an employee who reads their own alone), the counts of each view, what this employee may do and what the form offers. The list takes `view` (`all`, `waiting`, `due`, `overdue`, `paid`,
`recurring`, `without_paper`, `over_budget`, `alike`, `unmatched`, `refused`), `q`, `category`, `nature`, `from` and `to`. One expense answers its division, papers, payments, history and `seal`. A paper is the file itself and is not to be stored.

### `POST /expenses`, `POST /expenses/{id}/papers`, `POST /expenses/{id}/submit`

Capability `expense_entry`. The body of the first holds the fields of the form of the panel, `papers[]`, and `request_key`, a UUID made once for each form: sent again it answers with the expense that stands. With `submit` it is handed in at once;
where that is refused the draft stays and `held_because` says why.

### `POST /expenses/{id}/decision`

Capability `expense_approval`, of the weighty kind. `decision` is `approve`, `send_back` or `refuse`, with `seal` for the first and `reason` for the others. Nobody decides on what they wrote, changed, handed in or are repaid by.

### `POST /expenses/{id}/payments`

Capability `expense_payments`, of the weighty kind. `amount`, `paid_on` and `reference`: a transfer that was made is written down, once for each reference. No money moves from here.

## 6. How a figure is put in a market, and what the schema cannot say

An order carries **no country and no currency** of its own (`docs/gcc/STOREFRONT_FLAG_RUNBOOK.md`: "Orders carry no country. It follows from their lines"). Each product row belongs to
one country, `products.storefront_country` (default `SA`), and never changes it. So:

* **Orders.** An order is in a market when it has at least one line, **every line is a product that still exists, and all of them are of one configured market.** Any other order
  goes to the `unattributed` bucket: no line, a line whose product has been deleted, lines of more than one market (a point-of-sale cart can mix them), or a product whose country is
  not a configured market (a typo). It is **never counted as Saudi** to make the numbers look whole.
* **Refund requests** are in the market of the product they were made for (`refund_requests.product_id`).
* **Stock** counts the live physical products of the market: `product_type = 'physical'`, `status = 1`, `request_status = 1`, and either added by the admin or by a seller whose
  status is `approved` and who is not deleted. How low is low is the rule of the seller's inventory screens (`InventoryService::stockLimitFor`): the seller's own `stock_limit` when
  it is a whole unit or more, otherwise the platform setting `stock_limit`, never below one; stock above zero and up to the limit is low. A test compares the SQL with
  `InventoryService` for six seller limits, fractions included. The brand and business-mode filters of `Product::active()` are not applied.
* **Held stock and a divided pool.** `stock.reserved` is the stock promised to orders and not yet shipped: how many holds and how many units, counted in
  `inventory_reservations` only while a hold is in state `reserved`, because `committed` and `released` are the two ends of a hold's life. `stock.allocation` is how the stock of a
  pooled product is divided between the channels that offer it: how many pools, how many of them could not give every channel its share (`inventory_pools.deficit > 0`) and how
  many units short those are -- the allocator's own record of what it could not satisfy, not a second opinion about it. Both are in the market of the product they are for, so a
  hold or a pool whose product has been deleted, or whose country is not a configured market, is in the `unattributed` bucket and is **never counted as Saudi**.
* **Both inventory tables are dormant and are reported as absent rather than as empty.** They arrive in two migrations of their own, so an installation can have run one and not
  the other. While a table does not exist its figure is `null`, not zero, and `attribution.inventory` names the half that is missing with the reason
  `inventory_stack_is_not_installed`: "nothing is held in this market" and "this platform does not record held stock" are different facts, and a zero would state the first while
  meaning the second. **`oversold` is not dormant**: `products.current_stock` is a signed integer and stock below zero is a real state of the data that the monitoring page already
  counts as a finding, so the figure is read from the same rows, in the same statement, as `zero` and `low`.
* **While `products.storefront_country` does not exist** (the products migration of the storefront stack has not run) every product belongs to the default storefront, which is what
  the storefront code itself assumes before that migration, and the answer says `products_country: "default_storefront"`. An order with no line or a deleted product is still
  unattributed.
* **Money is reported by currency and selling company.** Amounts of two currencies are added up only in `sales.combined`, and only when the owner has recorded the rates, their source and
  their day (`gcc.platform_admin.reports.conversion`, empty as shipped); until then it is `null` and `sales.reason` says what is missing. An order that records its currency and was priced in it (`currency_rate = 1`) counts in the row of
  its market, its company and its currency in `sales.by_currency`; an order whose currency cannot be honoured is counted in `sales.unpriced` with the reason
  `order_currency_not_recorded`, and its amount is written nowhere. On an installation whose `orders` keep no currency yet, `sales.by_currency` is `null` with the same reason and **no
  figure of money appears anywhere in the answer**: adding up amounts under a market's currency, or under any, would be a guess. `storefront_currency` is the configured currency of the
  storefront, not the currency of an order.
* Every figure is a **grouped aggregate in the database over a bounded range** (the window, or at most the last 92 days); nothing is loaded row by row, and the number of statements
  does not grow with the data (a test adds sixty of everything and counts again). An overview reads the orders twice, an alerts call once, and the figures of a period
  four times: its orders and its sales, and those of the period before it. The held stock and the pools cost one
  grouped read each, and nothing at all on an installation whose tables are absent, where the figure is a reason instead.

## 7. Isolation and what is never done

* **No storefront logic applies.** The routes are mapped under the `api` prefix but outside the `api` middleware group, so no telemetry row, no analytics, no response shape for
  the developer portal, no visitor cookie; and none of the storefront middleware. The market is only ever the validated `market` parameter. Nothing reads the product model, whose
  scopes would narrow a query to the storefront a request asks for. `StorefrontIsolationTest` asks every read route with 8 ways a storefront picks a country (`X-Storefront` for
  another country, `?storefront=`, `?country=`, a currency, a session value, a cookie, language and CDN country headers) and 5 market values, and the answers do not change (the platform it asks is read in one
  language, because the words of an answer and the day `this_week` begins on follow the language header); a control shows the header *would* narrow a product query on this very path.
* **No server-side cache.** A cache entry would need a key for the market and for who asks, and level 1 has none; a test scans the code. Two admins with different scopes,
  alternated three times over every route, only ever see their own answer. Everything the browser or a proxy might keep is forbidden by the headers.
* The developer portal lists every route as an internal admin endpoint with bearer authentication and **never to a partner** (`RoutesTest` builds the manifest).
* **Isolation is tested against the route table, not against a list somebody wrote** (`tests/Feature/PlatformAdmin/PlatformTokenIsolationTest`, `IdentityIsolationTest`, `PlatformSignInIsolationTest`): (a) for **every route of the application outside
  `/api/platform-admin/v1`** (2,112 of them today, read from the route table) a request that carries a live platform token answers exactly what the same request with a token of the same shape that was never issued answers (asking with no header at all would not do:
  the customer API's guest cart, for one, answers differently when any bearer header is there), and afterwards the time a session was last used has not moved and the platform trail has no line (three routes whose page carries a token of its own are compared by status and
  redirect, and a control route that does read the token shows the comparison can tell); (b) for **every route of the platform API** the credential of every other identity (a seller's token, a seller staff member's token, a seller's API key, a customer's token, a delivery
  man's token, a live challenge of the second step), put as a bearer token, as the whole `Authorization` header, in `X-Auth-Token` and `X-Api-Key`, in the query string and in a cookie, and the panel session of a seller and of an admin who holds a grant, get the uniform 401 and write
  nothing; (c) the platform sign-in does not accept the right password of a seller, a seller staff member, a customer, a delivery man or an admin who holds no grant, the sign-ins of the sellers (v2 and v3), the customers and the delivery men do not accept an admin's, and an e-mail that
  exists as an admin, a seller and a customer authenticates, at each place, only with the password of that place's own row (the success of the customer's and the delivery man's own sign-in needs the OAuth client tables, which the test database does not have, so only their refusals are
  exercised); (d) no foreign key joins a platform table to a table of another identity in either direction, no migration outside the platform's own mentions a platform table, the platform tables hold none of the credential columns the other identities use (`auth_token`, `password`,
  `remember_token`, `api_key`, ...), and no other credential has the shape of a platform token (`lkpa_`) or challenge (`lkpc_`). (The platform and the seller API keys both have a column called `token_hash`: what is kept apart is the table, the prefix and the code that reads it, not the name.)

## 8. What level 1 deliberately does not do, and what nobody can do here

* No write to any business data by any read of this API: orders, products, stock, settings, payments, wallets, sellers, markets. A test snapshots every table before and after a series of reads: only
  `platform_admin_tokens.last_used_at` and `platform_admin_audit_logs` change, and no statement that changes anything runs on another table.
* **No HTTP route to enrol, reset or change a second factor, and no passkeys, SMS or e-mail codes** (section 10). The factor is a TOTP app and recovery codes, managed from the console only.
* **Push topics, the export and the step-up are no longer among the things level 1 does not do** -- they were, when this was written. The three `devices` routes subscribe a phone to
  topics the SERVER names (L-16), `GET /exports/orders` takes one market's orders off the platform as a file (L-14), and `POST /auth/step-up` is what that file asks for (L-15). What
  is still true of the three is narrower and is said where each is described: a notification carries market, code and count and no deep link to an entity; an export is one market,
  watermarked, streamed, stored nowhere and rationed per operator; and the step-up guards that export and the acts of sections 5a, 5b and 5c, and nothing else, because nothing else writes.
* **No level 3** (store status, payment accounts, legal publication, stock release, permissions, integrations): it is not authorised, no route of it exists, and a grant of it cannot be
  made, with an approval or without. Level 2 is the acts of sections 5a, 5b and 5c and no more, for a grant of level 2 that names their capability; a grant of level 1 reaches none of them.
* Not in the OVERVIEW, and now answered by `GET /health` instead -- which is the "new read endpoint without changing these" this bullet predicted (L-09): stuck payment attempts,
  reconciliation breaks, channel and carrier sync, the accounting queue, open shop issues and pending approvals, each per market. **Two of the things named here are still absent and
  are absent on purpose:** STAFF issues and ESCALATIONS, because this platform keeps no record of either and a zero would read as "none open", so `means` says so rather than
  reporting one. Webhook incidents have figures of their own there (`integrations.webhooks`) and an alert of their own (`webhooks_failing`). They are not in the channel sync figures,
  which count orders, listings, inventory, returns and finances and know nothing of a webhook.

## 9. Assumptions and choices that could have gone another way

1. **Routes outside the `api` middleware group** (the way the webhooks are mapped): the group records a telemetry row, an analytics event and a response shape for every request and
   sets a visitor cookie. That would write outside the API's own tables, and record answers that are private.
2. **Foreign keys.** The repository has no schema for `admins` (it comes from the installation dump). The grants migration ties `admin_id` to `admins.id` with a foreign key
   (`ON DELETE CASCADE`) only after checking that it can: `BIGINT UNSIGNED` on an InnoDB table (MySQL, MariaDB), or SQLite, which does not tell the types apart. Otherwise, or if the
   database refuses the key for any other reason, it logs one warning and goes on: a feature that ships switched off must never fail the deploy of the whole application. The
   tokens table is always tied to the grants table (its types match by construction). What the key gave, that a reused admin id cannot inherit a grant, does not depend on it: the
   grant carries a fingerprint of the admin row it was made for (SHA-256 of the id and the row's `created_at`), and a grant whose fingerprint is not the row's is no grant, at
   sign-in and on every request. The creation time is used rather than the e-mail because an admin may change their e-mail. A row without a creation time (the first admin of an
   installation may have none) is told apart by its id alone, so for such a row the guard is as good as the id; a restored dump with the same ids and the same creation times is the
   same admin. Changing the formula would end every grant that exists, and a test pins it.
3. **Sign-in limits.** The same number for one address and for one address with one e-mail would make the second unreachable. One e-mail from one address gets the configured number;
   the address as a whole gets three times that. Distributed guessing from many addresses is not throttled by this, which is what MFA is for.
4. **Audit of requests is written before the answer is returned**, in the same request: if the trail cannot be written, the request fails instead of being served unrecorded. The line
   of an act of level 2 is written in the act's own transaction, so that a request that fails for want of its line has changed nothing either (section 5a). The audit
   of a *refused sign-in* is written after the answer, so a refusal costs the same whoever the caller claims to be.
5. **The dummy hash** used when there is no such admin is made once per process, with the configured cost. If the real admins' hashes were made with another cost, the time of a
   refusal for an unknown admin differs from one for a known admin by that ratio; the throttle bounds how often it can be measured.
6. **`token` storage.** A token is 64 random characters, so a fast SHA-256 is enough and a lookup is one indexed read. A bcrypt per request would add nothing against a random secret.
7. **`GET /sessions` and `DELETE /sessions/{id}` work on open sessions only** (not revoked, not expired), so what is listed is exactly what can be ended.
8. **`storefront_enabled`** is the platform switch repeated on each market; there is no separate per-market storefront switch in the configuration.
9. **`legal_entity` is the company of the market, not one name for the platform.** It was `gcc.storefronts.legal.legal_entity` repeated under every
   market until 2026-11-25; since then `GET /markets` reads it from `legal_entities` by the market's own country, and `/reports` and `/overview` carry
   the id of the company that SOLD a figure beside the figure. The section on `GET /markets` above says what the three members are and where they come
   from. This item said the old thing until 2026-12-19, which is the second place in this document that did; the rendered answers under
   `docs/gcc/platform-admin-fixtures/` are what a reader should believe over either, because they are the server's own.
10. **Day boundaries are in the process time zone, not in `app.timezone`.** Laravel stamps `created_at` with the wall clock of PHP's default zone, and `ConfigServiceProvider` sets that
    zone at boot from the merchant's `timezone` setting (`business_settings`), while `config('app.timezone')` stays at the repository's `Asia/Dhaka`. A window cut at `app.timezone`
    midnight would be hours away from the orders it counts, so the window is cut in the zone the rows are stamped in, and the answer reports it (`window.timezone`). It is the one
    zone of the platform, not that of a market: a Kuwaiti and a Saudi order are both counted in the day of the platform's setting. A test runs the overview with the zone set to `Asia/Kuwait`.
11. **Stuck orders** are looked for only within the last 92 days, and an alert is raised per market, so stuck orders that belong to no market raise none (they are in the overview's
    bucket).
12. **Table sizes.** `products` and `refund_requests` are read by one aggregate each. `refund_requests` has no index on `created_at` in the migrations of this repository, and the
    statuses and `request_status` of `products` may not be indexed; on a very large catalogue read the plans before enabling the flag.
13. **A grant has one level, and a level includes the one below it.** `level` was there from the start so that another could be added without a migration, and level 2 was, on
    2026-12-20. The levels that may be granted are a list (`PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED`, 1 and 2) and not a comparison, so that a row that says 3 is refused rather
    than read as more than 2. A grant above level 1 is written only with the owner's approval named (section 3).
14. **The monitoring that already counts every request** (route pattern and status, no body, no token) counts these routes like any other.
15. **Where the second factor hangs.** The tables of the factor and of the challenge have a foreign key to the grants table only, not to `admins`: a conditional key (point 2) for each would have been a second and a third place to get the
    types of a database one cannot see wrong. A factor remembers the admin row it was enrolled for exactly as a grant does (the same fingerprint), and a factor whose fingerprint is not the row's is no factor: so an `admins` id that is reused, with
    or without the key to `admins`, inherits neither the grant nor the secret.
16. **The code.** SHA-1, 6 digits, 30 seconds, what every authenticator app does; three steps are accepted (one either side), so a random guess is right three times in a million. The guesses are bounded at 5 a challenge and 10 an
    admin in 15 minutes (about a thousand a day at the most, before anyone notices the `auth.mfa_locked` lines). Each step is accepted once per admin; the check and the marking of the step are one transaction on the factor's row, so two
    requests with the same code cannot both succeed. A recovery code is single-use under the same lock.
17. **A challenge is not bound to an address or a device**: a phone moves between networks in the middle of a sign-in. What binds it is that it is random, short-lived, used once, and that every try on it is counted.
18. **The idle clock is coarse.** It reads the time of last use, which moves at most once a minute (section 5), so a session is ended up to a minute later than the exact idle time. It ends on its first use after: nothing sweeps the table.
19. **The counters of the limits live in the application cache**, like the sign-in's. Behind several servers they need a shared cache store (database or Redis); with a store that is not shared, or that is cleared, a limit starts again.
20. **Sessions without the second factor** are refused while it is required, however they were opened: turning the switch from false to true ends the staging sessions on their next request rather than letting them live out their eight hours.
21. **The operator identity** in the console's audit lines (user and host) is what the process says about itself, not an authenticated identity: it tells a reader which machine and account ran the command, which is what the server's own login and
    audit trail can then be asked about.
22. **Capabilities are named in the grant, and absent means the five that existed when capabilities did -- not every one.** A column that is SQL NULL is `overview`, `markets`, `alerts`, `audit` and `sessions` (so a grant made before capabilities existed keeps working); a value that cannot be read grants none. **This was once "NULL is every capability that exists", and that was changed on purpose**, because it meant a capability added later was given retroactively to every such grant the moment the code shipped -- an operator trusted with yesterday's API acquiring tomorrow's without anybody deciding. A new capability therefore goes in `PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT` and is given on purpose. `GET /me`, `POST /auth/logout` and `POST /auth/step-up` need none.
23. **A grant ends at the end of a calendar day** of the platform's time zone, because that is how an operator names it; there is no time of day to get wrong. The check is made at sign-in and on every request, so there is nothing to sweep, and the sessions of an expired grant are ended by
    the first request that meets it.
24. **The chain is serialised by one row, not by the table.** Locking "the last line" does not work on an InnoDB table (a second writer that waited for it still sees the line it waited on as the last); the writer takes the row of the tail, which always exists, reads the hash of the last line
    from it, writes the line, and moves the tail. The tail is part of what `audit:verify` checks.
25. **What is hashed** is everything of a line except its id (which the database gives after the line is written, and which the order of the chain already pins). The context is hashed with its keys sorted at every depth, so that a database that returns the members of a JSON column in another
    order (MySQL does) gives the same hash.
26. **A prune never cuts the newest lines** (it takes a run from the start of the trail, all older than the days given), **never runs on a trail that does not verify**, and its checkpoint is not itself chained (a person who can write the table can forge it): the record of the head hash that the operator keeps elsewhere is what answers that.

27. **Transactions that end by writing a line are done again on a deadlock.** The tail is a point every writer passes through, so two transactions that take the same rows in opposite orders can deadlock on it; the sign-in, the second step and the operator's grant, revoke and
    second factor commands are tried up to three times, and what a failed try did is rolled back (a code is not used up, a line is not written twice). A deadlock that goes on reaches the caller.
28. **The readiness check costs about twenty metadata queries per request while the API is switched on** (it asks for each table and for each column that a migration added). It is cheap on the databases this runs on and it is what makes a half-migrated deploy answer 503 instead of 500; if it ever shows up in a
    profile, cache a positive answer for a minute.

## 10. Open owner decisions

1. **MFA policy.** Built: TOTP at sign-in with recovery codes, required by default for everybody who holds a grant. Open: whether a restricted viewer (a country manager) is held to the same, a lighter or a different factor (the switch
   is global today); passkeys (WebAuthn) beside or in place of TOTP. SMS and e-mail codes are not offered, on purpose.
2. **Token lifetime.** 480 minutes (8 hours) at the most, 60 minutes idle, 5 open sessions, no refresh, a new sign-in when it ends. Other numbers, or a refresh token, are a product decision (the three numbers are configuration).
3. **Who holds a grant.** The platform owner (all markets) and, if wanted, country managers as restricted viewers. Should a restricted viewer ever see the unattributed bucket?
4. **GCC-05: record the market and the currency on every order.** That is what would let `sales` be reported per market and currency. Until then no sales figure is given.
5. **Alert thresholds** (zero stock 10 and 50, pending 24 hours, 1, 5 and 20, and 5 and 20 for every health signal, the failed webhooks included) are placeholders for a Saudi-sized
   catalogue. `payments_stuck` counts every checkout a shopper walked away from at the gateway's page, so its pair is the first to want a real number.
6. **An allow-list of addresses, or a separate host,** for the API (it is a bearer API reachable from the internet like every other).
7. **A panel screen** for an admin to see and end the sessions of an API (today: the console and the API itself).
8. **Retention** of `platform_admin_audit_logs`: how long to keep the trail. Built: nothing removes a line by itself; a period for each country in the operating rules of the panel, without end until one is written there; `audit:prune` exists, needs `--confirm`, refuses while a country keeps the trail without end or for longer, refuses a trail that does not verify and is never scheduled. Open: the number of days of each country, after somebody has read its law, whether the lines
   are exported before they go, and who writes down the head hash `audit:verify` prints, how often, and where.
9. **The alert push** is built and ships off: topics of its own, separate from marketing and seller topics (GCC-20), and a task that tells each alert once. Open: which severities are
   told, and through which push project (section 2); a transport that sends is bound for that project then. To be decided with them: a phone hears alerts only while its session is
   open, which is 60 minutes unused and 480 at the most (point 2).
10. **Recovery-code custody.** The ten codes are printed once, on the operator's terminal, and only a hash is kept. Who keeps them is the owner's to decide: the admin alone (the operator then sees them once, at enrolment), or the owner
    as well (a second holder of every admin's way in). Also whether the codes should be allowed at all for the platform owner's own account, given that a code defeats the factor.
11. **Lockout.** Ten wrong codes lock an admin's second step for 15 minutes, so somebody who knows the password can keep a real admin out. There is no `unlock` command (waiting out the window, or changing the password, is the way
    today). Whether the owner wants one, or wants a lockout that slows rather than stops, is open.
12. **Capability sets and ends of grants as policy.** The five capabilities are the surface of the API, not roles. Which set a country manager gets, whether `sessions` (the right to end one's own sessions) should always be included, and whether every grant of a restricted
    viewer, or of the owner, must carry an end date, are the owner's to decide; the commands make any of them possible and none of them a default.
13. **The staff country scopes (GCC-14c)** narrow what an admin who is also a restricted employee reaches here. The decisions it leaves are listed in section 12.
14. **What daily management leaves to the owner** (section 5b): delivering, cancelling, returning or failing an order; switching a campaign on; answering a customer; sending a notification. Publishing a theme, prices, stock and coupons were
    answered on 2026-12-26 (section 5c). Each is in [GCC-20-DAILY-MANAGEMENT-AUDIT.md](./GCC-20-DAILY-MANAGEMENT-AUDIT.md) with what it would need.

## 11. Review gates before merge and release

`AUTONOMOUS_DEVELOPMENT_CHARTER.md` section 5 requires a security review of GCC-20 privileged authentication before merge or release. This implementation is a draft for that review:
what to read first is `AuthenticatePlatformAdmin`, `PlatformAdminTokenService::principalFor`, `PlatformAdminAuthenticator`, `PlatformAdminSecondStep` (the check of a code), `PlatformAdminMfaVerifier`, `Totp`, `PlatformAdminGate` and the migrations of
the grants, tokens, factors and challenges tables. Not done here: no run against a real database, no production access, no migration on any real environment, no push, no merge. G0 remains open.

Tests, in `tests/Feature/PlatformAdmin` (run on SQLite, SQLite with `APP_DEBUG=true` and MySQL 8; CI runs them on SQLite with the whole suite, and on MySQL and MariaDB with the storefront
set): the authorization matrix (every route of the route table against every caller that is not the holder of a live token: no header, malformed headers, other schemes, a seller, a seller's
staff, an API key, a customer, a panel session, expired, ended, deactivated, changed password, revoked or foreign grant), the reverse isolation tests, the flag and dormancy tests, login,
sessions, request limit, markets, overview, alerts, audit logs, storefront isolation, read-only proof, routes and migrations (the grants migration against every shape of `admins`:
`BIGINT UNSIGNED`, `INT UNSIGNED`, signed `BIGINT`, MyISAM, partitioned, missing), the grant fingerprint, and the grant commands.

**Delivery 2.** Capabilities (every route against every capability set, in the route table's own order, and the middleware's 403 against the 401s), expiry (a grant that ends at the end of a day, at sign-in, on a request, at the second step, and the sessions it ends), the grant commands
(`--confirm-owner`, `--capabilities`, `--expires`, `list`, the operator on every line), the chain (the hash, the canonical JSON, the tail, writers taken in turn, a changed line, a removed line, an inserted line, an unhashed line after hashed ones, a missing tail, tampering with
the newest lines), the refusal of the model and of its builder to update or delete, `audit:verify` and `audit:prune` (what is cut, the checkpoint, the refusal on a broken trail and without `--confirm`, never scheduled), the retry of a transaction chosen as the victim of a deadlock, and the three tests of isolation described in section 7.

**The way behind an alert, the push, and the acts of level 2.** One test for each kind of alert, which raises it with real rows, follows its link and reaches exactly what was counted, with the refusals
beside them (`AnAlertLeadsToWhatItCountedTest`); the five lists under a condition and an id (`AListTakesTheConditionOfAnAlertTest`); the failed webhook events, each through the code that writes its
outcome (`AWebhookThatCameToNothingIsCountedInItsMarketTest`); the push on the clock, once per alert (`AnAlertIsToldToThePhonesOnceTest`); the approval a grant above level 1 names
(`AGrantAboveMonitoringNamesTheOwnersApprovalTest`, and over the tree `OnlyTheConsoleMakesAPlatformAdminGrantTest`); market, capability, before and after of each act, and the one transaction it shares with
its line (`EveryActIsScopedAndAuditedWithBeforeAndAfterTest`); and the money of a market against the paid orders the checkouts and a till wrote (`TheMoneyAMarketTookIsItsPaidOrdersTest`,
`AMarketplaceOrderIsInNoMarketsFigureUntilItRecordsItsMarketTest`). Two operators or two runs at once need a real engine: `PlatformAdminActsConcurrencyTest` and `PlatformAlertPushConcurrencyTest`.

**How the tests of this revision sign in.** The tests of level 1 (login, throttles, sessions, the matrix, read-only proof) run with `gcc.platform_admin.mfa.required` set to `false` by their test base, `PlatformAdminTestCase`,
because what they pin is the one-step sign-in and the behaviour of a session, which MFA does not change; that is the staging mode of section 2 and it is also tested as such. Everything about the second factor is in its own
tests, which switch it on: `Totp` and `Base32` against the vectors of RFC 4226 and RFC 6238 appendix B and RFC 4648 (`tests/Unit/PlatformAdmin`), and in `tests/Feature/PlatformAdmin` the migrations of the factor, the challenge and the session
column, the console commands, the two-step sign-in (every refusal, the attempts, the replay, the lockout, the limits, what is stored and what is never stored), the session rules (idle, the number of sessions, ending the others, the
refusal of a session without the factor), and the shape of every answer that changed. The test base provides `enrolFactor()` and `totpFor()` so that a test can sign in the way the app does.

## 12. The staff country scopes (GCC-14c): what an admin who is also an employee reaches

An admin who signs in to this API may also be an employee of the admin panel whose work is limited to some countries (`gcc:staff-country:assign`,
[GCC-14C-STAFF-COUNTRY-SCOPES.md](./GCC-14C-STAFF-COUNTRY-SCOPES.md)). The owner decided that the two lists are intersected: **through a platform token nobody reaches a market that their staff
scope forbids them in the admin panel.** The platform app reads the countries of a row and never its role: its own capabilities decide what may be done. This section is the rule, what it does to each part of the principal, what the seller app sees, what the console says, what it costs, the decisions it
leaves and what must be true before both switches are on.

**There is no switch of its own.** The staff switch (`GCC_STAFF_COUNTRY_SCOPES`, `gcc.staff.country_scopes`, default off) decides for both. The change adds no migration, no route, no setting, no
error code and no member of any answer. While `GCC_PLATFORM_ADMIN_ENABLED` is off nothing here is reached.

### The rule

The markets an admin reaches are **the markets their grant names that their staff scope also leaves them** (the grant's markets intersected with the staff countries), in the order of the
configuration:

| Grant | Staff scope (admin panel) | Reaches | `scope` |
|---|---|---|---|
| every market (the platform owner) | none: the master admin, an employee with no row, the staff switch off, or its table or the products column missing | every market | `all` |
| every market | KW, SA | SA, KW | `restricted` |
| every market | all six countries | all six, and still **not** the platform owner (below) | `restricted` |
| KW, AE | KW, SA | KW | `restricted` |
| KW | SA | no market: the admin signs in and sees nothing | `restricted` |
| any | only values that are no country (`zz`, `kw` in lower case, an empty value) | no market | `restricted` |
| any | the master admin, whatever rows it has | what the grant names | as the grant says |

Who the staff scope restricts is its own rule and is not repeated here: the master admin (`admin_role_id` 1) never is, an employee with no row is not, and an employee with rows is restricted to the
rows that name a configured country (rows that name none leave them restricted to nothing, never to everything).

**When the staff scope is read.** On every request, and at every step of a sign-in that opens a session, from the rows as they are then. Nothing is kept from one request to the next, so a scope
that is given, changed or taken back, and the staff switch turned on or off, applies to the next request made with the same token. **No session ends** when a scope changes.

### What it does to each part of the principal

* **Markets.** The intersection above, worked out in one place: `PlatformEffectiveMarkets`, called by `PlatformAdminTokenService` when it builds the principal. Everything that reads the markets of a
  principal reads that: `GET /me` and the `me` of both steps of the sign-in, `GET /markets`, and the `market` parameter and the markets answered for by `GET /overview` and `GET /alerts`. The console
  `list` and `grant` ask the same service. No reader holds a copy of the rule. The staff scope itself is asked of `StaffCountryScope::countriesOfAdmin()`, the one place that knows its switch, its
  table and how rows become countries.
* **The platform owner (`scope: all`).** An admin the staff scope restricts is **not** the platform owner of this API, even when their grant names every market and their scope names all six
  countries: the staff scope hides the orders that belong to no country from every restricted employee (GCC-14c, slice 2), and this API does the same. The flag is read in two places, and `scope` of
  every answer follows it: the bucket `unattributed` of `GET /overview` (shown only to the platform owner asking for all markets, so never to a restricted employee), and `GET /audit-logs` (the platform
  owner reads every line and the operator of the console lines; everyone else reads only their own lines, without the operator).
* **Capabilities, level, expiry and sessions** are unchanged: the intersection is about markets only. A narrowed admin who is not granted `alerts` still gets `403 capability_not_allowed`.
* **An empty intersection** is a principal with no market, as a grant that names none is today: it signs in, `GET /me` says `markets: []`, the readers answer with empty lists, and a named market is a
  403. It is not a failure to sign in.
* **The `market` parameter.** A market outside the markets the admin reaches is `403 market_not_allowed` with the same body whichever list forbids it, so it is no oracle for the staff scope. The
  spelling of a code (case, spaces), `market=all` (all of theirs), a list, a keyed list or two codes in one value are what they always were (a 200 for theirs, a 403 for a market outside, a 422 for
  what is not a market); a body, another header or a parameter of another name never names a market.
* **Audit lines** have the format they had, and no line is written about the staff scope, per request or otherwise.

### What the seller app sees

A value, never a shape. `GET /me` and the `me` of the sign-in say `markets` (shorter than the grant, possibly `[]`) and `scope` (`restricted` for an employee the staff scope restricts, even when
their grant names every market). No member, header or error code is added, so an app that handles a restricted viewer already handles this admin. The app is **not told why** the list is shorter
(owner decision 5 below). What it must already do for any restricted viewer applies: an admin whose `scope` was `all` and becomes `restricted` loses the bucket of orders without a market
(`unattributed` is `null`) and the whole audit trail (only their own lines are read).

### The console

Both commands only read; the staff scope is for the staff commands to change.

* `gcc:platform-admin:list`, while the staff scope is on and enforced (its switch is on, and its table and `products.storefront_country` exist), adds two columns: `Staff countries` (what the staff scope
  restricts the admin to: `-` when it does not, `none` when it restricts them to nothing) and `Effective markets` (the markets of the grant that this leaves them; for an admin it does not restrict, the
  markets of the grant). Otherwise the table is the one it always was.
* `gcc:platform-admin:grant`, in the same state, prints one warning after it succeeds when the staff scope of the admin leaves them fewer markets than the grant gives: it says what the staff scope
  restricts them to, what they will see, and that the grant is as given. It prints nothing otherwise.

### What it costs, and when it is dormant

| State | What the API asks about the staff scope |
|---|---|
| The staff switch is off | **Nothing.** The same statements run, whether or not the staff table exists (a test compares them), no statement names the staff table or the role of the admin, and the answers are those of the grant alone (the six-country tests check every grant against six kinds of staff scope, and compare the whole answers of the readers body for body with the grant that has no row) |
| On, and the table or the products column missing | The schema, to find that out, and then it acts as off: nothing is narrowed and nothing fails |
| On, the master admin | **No statement more on a request:** the statement that reads the admin reads the role as one more column, and the staff table and its schema are not touched. A sign-in that opens a session reads the role with one statement of its own |
| On, an employee | The schema and one read of the rows, for each request (and for the step of a sign-in that opens a session) |
| On, a request refused at authentication (the uniform 401) | Nothing: the staff scope is asked only after every check of the token has passed |

Nothing is cached, in a static, in the container or in the application store, so a scope that changes takes effect at once. The API only reads the staff table: a test compares it before and after a series of
requests.

### Decisions the owner is left

Each was decided on the safest reading that can be reversed (turning the staff switch off restores the answers of the grant alone, at the next request, with nothing to clean up). None is financial or legal.

1. **Whether this API should follow the staff scope at all, and with which switch.** Built as the recorded decision says: the stricter of the two lists wins, with no switch of its own, so the staff switch decides for
   both. Open: a switch of its own for this API.
2. **A restricted employee is not the platform owner of this API.** No bucket of orders without a market, only their own audit lines, no operator on the lines: also when their grant names every market and their
   staff scope names all six countries, consistent with the staff scope hiding the orders that belong to no country from every restricted employee. Open: whether such an admin should still read the whole audit
   trail (the lines of other admins say which market somebody asked about, and nothing else) or the bucket; each is one condition (`PlatformAdminPrincipal::isPlatformOwner()`).
3. **Who may hold a grant for every market.** An employee who is not the master admin and holds no staff row is the platform owner of this API when their grant names every market: `gcc:platform-admin:grant
   --confirm-owner` has never asked for the master role, and the staff scope restricts nobody until a country is assigned. Open: whether a grant for every market should need the master role, or a staff scope.
4. **No market is not a refusal.** An admin whose staff scope leaves them no market (their staff countries are not in their grant, or damaged) signs in and sees nothing, which tells nobody what the staff scope
   is. Open: whether such a sign-in should be refused (the uniform 401), which would tell the admin that something is wrong at the cost of saying more.
5. **The seller app is not told why `markets` is shorter than the grant.** Open: a member that appears only when the staff scope narrows the list, so that the app can say why. It would be a contract change for
   the app.
6. **A change of the staff scope ends no session.** It narrows (or widens) the next request. Open: ending the sessions of an admin whose staff scope changes, which needs the staff commands to write to this API's
   tables (they do not, and the two features are kept apart).
7. **A staff scope that is on but not enforced narrows nothing** (the table or the products column is missing: the staff scope's own rule, kept here). An operator who switches it on before the migrations have run
   has not restricted anybody, and `gcc:staff-country:list` and the two extra columns of `gcc:platform-admin:list` are how they find out.

### Before both switches are on

1. Deploy with both switches off. Nothing changes.
2. Run the migrations of both features: the nine of this API (section 3), `2026_11_28_100000_create_admin_country_scopes_table` and the products migration of GCC-14a (`products.storefront_country`).
3. Give the grants (`gcc:platform-admin:grant`) and the staff scopes (`gcc:staff-country:assign`, with `--granted-by` and `--reason`), then read both back: `gcc:staff-country:list` says what is stored and whether it is enforced, and once the staff
   switch is on `gcc:platform-admin:list` says what each admin reaches.
4. **Switch the staff scopes on before, or together with, this API** when employees hold grants: an employee whose grant names every market reaches every market through this API for as long as the staff
   switch is off.
5. Take the decisions above, at least 2 and 3.
6. Tell the seller app team that `scope` can be `restricted` for an admin whose grant names every market, and that `markets` can be shorter than the grant or empty.
7. Check, as a restricted employee with a platform token: `GET /me` (their markets only, `restricted`), `GET /overview?market=<a market of another country>` (403, the same body as for a market outside the
   grant), no bucket of orders without a market and only their own lines in the trail; and, as the master admin, that nothing changed.
8. To go back, turn the staff switch off: the answers are those of the grant alone at the next request.

### The tests

`tests/Feature/PlatformAdmin`: `StaffScopeEffectiveMarketsTest` (the rule for each part of the principal, a scope that changes after the sign-in, the market parameter in 25 spellings, the shapes, the trail),
`StaffScopeSixCountryMatrixTest` (the six countries of the configuration: every grant against every staff scope, the staff switch on and off, over `/me`, `/markets`, `/overview`, `/alerts` and `/audit-logs`,
the unattributed bucket, a market at a time, and the answers with the switch off compared with the grant alone), `StaffScopeDormancyTest` (no statement about the staff scope while it is off or for the master
admin, one read of the rows otherwise), `StaffScopeOtherIdentitiesTest` (sellers, customers and the panel session are unaffected), `StaffScopeMfaSignInTest` (the second step) and `StaffScopeConsoleTest`; and
`tests/Feature/StaffScope/StaffCountryOfAdminTest` for `StaffCountryScope::countriesOfAdmin()`. The expected answers are worked out in the tests as set logic from the two lists and from the description of the world.
