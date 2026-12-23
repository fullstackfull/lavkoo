# The staging shop — how to start one, open it and throw it away

`scripts/staging` builds a whole staging shop from a checkout, on any machine with Docker: a database, the shop, a queue worker and a door with a password in front of every
page and every API. What a staging has to be, its data and the scenarios to walk on it are in [STAGING_PLAN.md](STAGING_PLAN.md). This page is the commands.

**Two hosts, never one.** This shop holds invented data only and may stay up. A copy of the real database is another thing: it lives on a machine of its own, is deleted after
use, and has its own page, [E01-REHEARSAL-RUNBOOK.md](E01-REHEARSAL-RUNBOOK.md). Never give a file with real rows to `start.sh`.

## What a person has to bring

| What | Why it is not here |
|---|---|
| A small server with Docker, and the name people will open | the owner's to choose, with who may reach it |
| The platform vendor's installation database (`installation/backup/database.sql` of the purchased package) | about seventy tables of the platform are made by its installer and by no migration; the file is not in the repository |
| The platform's Gateways add-on, put in `Modules/Gateways` of the checkout | bought, and ignored by git; `--without-gateways` starts without it, and then no payment page can be tried |
| A certificate for the name, on a web server in front of the door | the door listens on `127.0.0.1` and speaks plain HTTP |

## Start it

```bash
bash scripts/staging/start.sh --shop-database=/path/to/database.sql --url=https://staging.example
```

It makes a new key, a new database password and a new password for the door, and then goes in this order: the installation database, the migrations of the checkout, the
sanitization plan, the six invented shops, the audit. **The worker starts and the door opens only when `fulfillment:outbound-audit` answers 0.** If any step fails it stops there,
and nothing of the shop can be reached. The audit's answer stays beside the secrets, in the state directory (`~/.lavkoo-staging`, readable by its owner alone).

No container but the door has a route out. A credential somebody types into the panel by mistake cannot reach its provider. The sandbox of a payment gateway cannot be reached
either: to try one, that is a decision of the day, written in the log of the rehearsal.

## Open it

The name and the password are in `~/.lavkoo-staging/door-password`. A test build of the two apps cannot type a password, because it sends its own `Authorization`; it sends the
word of `~/.lavkoo-staging/door.env` in a header, `X-Staging-Door`.

Nobody can sign in to the panel yet: the sanitization plan replaces every password, and the invented accounts have none that anybody knows. Give the administrator one, on the server:

```bash
STAGING_STATE=~/.lavkoo-staging docker compose -f scripts/staging/compose.yml exec -u www-data shop php artisan tinker
```

and in it `$admin = App\Models\Admin::find(1); $admin->password = bcrypt(readline('password: ')); $admin->save();`.

## Look at the door alone

```bash
bash scripts/staging/check-the-door.sh /tmp/a-directory-that-does-not-exist
```

CI runs this on every change of the code (`staging-door`). It starts the door and the application on an empty database, asks for pages and API addresses without the password, with
a wrong one and with the right one, tries to leave from inside, reads the settings with the audit, throws it away, and starts another to see that no secret is the same. It says
nothing about the shop itself, which needs the installation database.

## Rehearse a release on it, and throw it away

The release runbook and its rollback are rehearsed with `docs/gcc/tools/rehearse_release_runbook.sh`, on an empty database whose name contains `rehearsal`; it writes its own log.
CI walks it on MySQL 8 and MariaDB 11.4.2 when it is asked to (`rehearse_release_stages`).

```bash
bash scripts/staging/stop.sh
```

This deletes the containers, the database, the files and the secrets of that staging. The next start is a new one.
