# When something goes wrong: copies, and getting the shop back

A plan for the owner of a shop and whoever looks after the server. Print it, or keep it where it can be read while the shop is down.

## Before: what has to be ready

- [ ] The names and telephone numbers of the hosting company, of the person who looks after the server, and of the one who decides.
- [ ] A sign-in to the hosting panel and to the address (DNS), with two people who have it.
- [ ] A daily copy of the database, and one outside the server.
- [ ] A copy of the folder `storage/app/public` (pictures and other uploaded files), as often as you can bear to lose them.
- [ ] A copy of the `.env` file, or at least of `APP_KEY`, `APP_PREVIOUS_KEYS` where it is there, `BACKUP_KEY`, `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY`, in a password store. Not beside the copies.
- [ ] A visitor from outside: a free service that asks for the front page every few minutes and writes to you when it does not answer. The shop's own monitoring stands on the same server and is silent when the server is.
- [ ] Every three months: put a copy back into an empty database (below) and note how long it took.

## The daily copy

1. Make a folder outside the website, for example `/home/<account>/shop-backups`, that the user of the shop may write to and nobody else may read. Shops of one account may share a folder, because each copy carries the name of its database; a folder and an hour of its own for each shop is still easier to read.
2. Write a line `BACKUP_KEY="base64:…"` into `.env`, once: 32 random bytes in base64, for example from a password store or `openssl rand -base64 32`. Keep that line in a second place: without it no copy can ever be opened. Where the configuration is cached, run `php artisan config:cache`.
3. Panel, Monitoring, Backups, "Let the shop copy itself": the folder, the hour, how many days a copy is kept. The same can stand in `.env`: `BACKUP_DIRECTORY`, `BACKUP_HOUR`, `BACKUP_KEEP_DAYS`.
4. `php artisan shop:backup` takes one at once. The planned tasks of the server take the others.

The server needs `bash`, `mysqldump`, `mysql`, `tar`, `gzip` and `sha256sum`, and PHP has to be allowed to start programs (`proc_open`).

**What is in it:** the whole database in one consistent reading, without a table being locked, and the names, sizes and dates of the uploaded files. **What is not:** the uploaded files, the program and `.env`.

**A copy outside the server** goes to any storage that speaks S3. Take a private bucket of its own and a key that may only use that bucket. In `.env`: `BACKUP_S3_KEY`, `BACKUP_S3_SECRET`, `BACKUP_S3_BUCKET`, `BACKUP_S3_REGION`, `BACKUP_S3_ENDPOINT`; then switch it on in the panel, or with `BACKUP_OUTSIDE=true`. When that storage does not answer, the copy on the server is good all the same: the monitoring says that it stands here alone, and the shop sends the same copy again every hour. The same holds while the access is not written into `.env` yet.

The monitoring warns when the newest good copy is older than 36 hours and is red after 72, or at once when one fails.

## Trying a copy, any day

1. Make an empty database in the hosting panel and let the database user of the shop use it.
2. `php artisan shop:restore-backup /path/to/shop-backup-….sealed --database=<that database>`
3. The command compares every table, every migration and the number of rows of every table with what the copy holds, and says how many uploaded files are missing. Then delete the database.

The rows are counted in the copy itself. When a table comes back with fewer or more rows, is empty although the shop had rows in it, or is missing, the command says `DIFFERS` or `EMPTY` with the numbers, ends with an error, and the monitoring turns red: take a new copy at once and try that one. Where the shop was open while the copy was taken, a table can have moved on by a few rows ("the shop was open"). That is said and is normal.

It writes only into a database that is empty, so it cannot touch the running shop.

## When the shop is down

1. **Look.** Does the front page answer? Does the hosting panel? `php artisan shop:status` says what is wrong on the server itself, first of all whether the database and the cache answer.
2. **Say it.** Tell the people on the list. Write down the time and what was seen.
3. **Keep it as it is.** Before anything is repaired, take a copy of the database and of the files as they are.
4. **Close it** if orders could be lost or harm could go on: `php artisan down`.
5. **Bring it back**, by what is the matter:

| What happened | What to do |
|---|---|
| A release broke it | take the release back (`deploy.php rollback`) |
| The disk is full | free room, then look at the logs and at how many days copies are kept |
| The database is damaged or a table is gone | put the last good copy into a new empty database, name that one in `.env`, `php artisan config:cache` |
| The server is gone | a new server, the program, `.env` from the password store, an empty database, the last good copy from outside, the uploaded files |
| Somebody else was in it | see below |

6. **Compare.** The newest orders in the shop with the list of the payment service: whoever paid after the copy was taken has an order that is missing.
7. **Open it:** `php artisan up`, a test order, a sign-in in the app, a message sent.
8. **Write it down:** what happened, from when to when, what was lost, what is changed so that it does not come again.

## When somebody else was in it

1. Close the shop and keep a copy of everything as it is, for whoever looks into it.
2. Put the program back from its source into a new folder. Do not clean the old one and go on with it.
3. Change every password and key: hosting, database, staff, payment, shipping, message and store accounts, `APP_KEY` and the sign-in key of the apps ([the keys of a shop](keys.md)).
4. Take a copy of the database from before it happened, and compare staff accounts and account numbers with what you know.
5. Ask somebody who knows the law of your country whether customers or an authority have to be told, and by when.
