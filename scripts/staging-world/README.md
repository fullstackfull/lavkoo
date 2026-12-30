# The test world: a whole LAVKOO on one machine, with nothing real in it

These scripts stand up an isolated staging server on `127.0.0.1` and fill it with eight invented markets, so that a scenario, a load test, a fault or an attack can be tried
against the whole platform and then undone. Everything in it is made up: people, shops, numbers, addresses, money.

## Start

```bash
export WORLD_HOME=/some/empty/folder      # logs, storage, snapshots, settings
export WORLD_DATABASE=lavkoo_world        # lavkoo_ and a word: anything else is refused
export WORLD_TREE=/path/to/the/code
export WORLD_PORTS=8420                    # the first of ten ports that are this world's alone

scripts/staging-world/up.sh               # writes $WORLD_HOME/world.env the first time, with a password made up on the spot
scripts/staging-world/status.sh
```

It needs nginx, php-fpm 8.3, redis, MariaDB, python3, zstd, rsync and iptables, and root (for the wall below). The database needs a full schema first: the platform's migrations
do not begin from an empty database (`CLAUDE.md`), and its first dump is not in the repository. A structure whose column types were
inferred from the code needs a few of them corrected as well; that list is not in the repository either.

A snapshot keeps the settings of the code it was taken with. After a change of them (`PlatformWorld::settings()`), run `w artisan world:build --markets=` and `w snapshot NAME` once.

| Script | What it does |
|---|---|
| `up.sh`, `down.sh [workers]`, `status.sh` | Start, stop, look. |
| `deploy.sh` | Copies the code of `WORLD_TREE` into the world. The world never runs from a working tree. |
| `snapshot.sh NAME`, `reset.sh NAME` | Keep the database and the files, and go back to them. `clean` is the name when none is given. |
| `work.sh` | The two queue workers and the scheduler alone. |

## Worlds side by side

Each world has its own folder, database, ten ports, redis, workers, stand-ins, firewall chain and system group, so one can be broken while the others work.

```bash
WORLD_HOME=/worlds/e1 WORLD_DATABASE=lavkoo_e1 WORLD_PORTS=8440 WORLD_TREE=/some/tree scripts/staging-world/new.sh /home/of/a/world/that/stands
WORLD_TREE=/another/tree /worlds/e1/w deploy   # puts another tree into it, migrates and restarts; from then on it is that tree the world runs
/worlds/e1/w reset                             # back to `clean`, on that tree
/worlds/e1/w status | down | up | snapshot NAME | artisan world:reconcile | js what-is-charged.js KW
```

It is a copy of the other's snapshot, so the two have the same accounts, the same password and the same rows. The ports in this file are those of 8420: take the world's own first port
in its place. Four php processes serve a world (`WORLD_WORKERS`).

## Fill

```bash
php artisan world:build --size=small                       # the platform and the six markets it ships
node tests/Browser/validation/add-the-two-markets.js       # Egypt and Syria, added in the panel as an operator adds them
php artisan world:build --markets=EG,SY --size=small
node tests/Browser/validation/states-of-the-markets.js     # opens every market, and proves that a closed one sells nothing
php artisan world:reconcile                                # the money, the stock and the owners: `Differences: 0`
scripts/staging-world/snapshot.sh clean
```

A shop that sells in one country fills the world of that country alone (`world:build --markets=` and its code, which `config/home.php` names). The build itself wants the switches of
`world.env.template`; the shop is then served with its own, so that the pages are those of a shop of one country.

The journeys walk such a shop when its country is named. The shop is prepared once, by its owner, in its panel:

```bash
export WORLD_COUNTRY=KW                                    # one country: no market is chosen, and the money and the numbers are those of the shop
node tests/Browser/validation/a-shop-of-one-country.js     # the wallet, the points, the verification of orders and the ways to pay, switched on in the panel
node tests/Browser/validation/e2-purchase.js               # a guest, a new customer with a coupon, the wallet, a transfer: basket, checkout, order, invoice, database
node tests/Browser/validation/e2-two-shops.js              # two shops in one basket, each with its own courier or the platform's
node tests/Browser/validation/e2-giving-back.js            # called off, a part and the rest given back into the wallet, points and what they are worth
node tests/Browser/validation/e3-at-the-counter.js         # the till: cash with a change, a card with a discount, the wallet, the receipt, a sale called off
node tests/Browser/validation/e3-a-shop-earns.js           # a product in two sizes is written, approved, bought; commission, balance, payout
node tests/Browser/validation/e3-the-platforms-staff.js    # an employee who may see the orders alone: the menu, and every address of the panel
```

`WORLD_SCALE=2` takes the pictures for a person: twice as sharp, the whole page at once. `WORLD_DOMAIN` is the address the foot of an invoice names. `WORLD_WAIT` is how long a page may
take, in milliseconds, on a loaded computer. `WORLD_OUTSIDE` is not needed: these walks ask no gateway.

`--size=full` is 20 shops, 2,000 products, 5,000 customers and 3,000 orders a market. The same `--seed` with the same `--as-of` makes the same world, to the last amount. `world:empty`
takes out what was done and leaves the platform, its markets and their settings. `world:build` and `world:empty` refuse to run unless `LAVKOO_TEST_WORLD` names the database that is connected, that database is called
`lavkoo_...`, and the environment is `staging`, `testing` or `local`.

A full build takes minutes, and nobody can use the shop meanwhile: give it a `WORLD_HOME` and a `WORLD_DATABASE` of its own, and take its snapshot over.

The scripts of `tests/Browser/validation` that ask one question of a world that stands. Each takes its orders for real, so reset the world afterwards:

| Script | What it asks |
|---|---|
| `states-of-the-markets.js [--only-open]` | Every state of every market over HTTP: what is refused, what is sold. With `--only-open`, it opens them all and asks nothing |
| `default-market.js` | The default moves to EG, KW and SY, and no row changes its owner (`world:owners` compares them) |
| `what-is-charged.js [MARKETS]` | The figure of the basket, the payment page, the provider's request, the order, the invoice and the app, side by side for one order |

`world:reconcile` names an amount finer than the coin of its currency on a line of its own, with how many there are and how far they are off. It is not a difference between
two books, and it is not hidden.

`world:build` never adds a market: Egypt and Syria come from the panel or not at all.

## Accounts

Every account has the password `LAVKOO_TEST_WORLD_PASSWORD` of `$WORLD_HOME/world.env`.

| Who | Address | Signs in at |
|---|---|---|
| The owner | `owner@world.test` | `/login/admin` |
| Head office: opens markets, writes legal texts, approves them, designs | `markets`, `markets2`, `legal`, `approver`, `designer` `@world.test` | `/login/employee` |
| Staff of a market (every tenth one is disabled) | `staff1.kw@world.test` | `/login/employee` |
| A seller (the last one of each market is suspended) | `seller1.kw@world.test` | `/vendor/auth/login` |
| A customer | `customer1.kw@world.test` | the shop, or `/api/v1/auth/login` |

## What stands in for the world outside

| Port | What |
|---|---|
| 8420 | The shop, its panels and its API |
| 8421 | Mail: every message is written to `$WORLD_HOME/outside/mail` |
| 8422 | What was received: `GET /received?kind=mail|push|sms|whatsapp|payment|shipping|other&limit=20`. `POST /behave` makes the next answers of a kind fail or wait |
| 8423 | Redis |
| 8424 | The card provider (the PayTabs stand-in of `tests/Support`) |
| 8425, 8426 | Every other address of the internet, and the name server that says so |

The programs of the world run under a group of their own, and the firewall lets that group reach these ports and the database and nothing else. A call to a real provider ends at
the stand-in, over TLS, with a certificate only the world trusts. No key of a real service is in `world.env`, and none belongs there.

## What is switched on here and nowhere else

`world.env` turns on what the platform ships switched off: the markets, their money, their balances, the legal gate. `gcc-overrides.php` in `$WORLD_HOME` is laid over
`config/gcc.php` for the keys that no variable sets. Neither touches a default of the platform.
