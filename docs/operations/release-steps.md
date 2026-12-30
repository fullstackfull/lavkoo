# Bringing a release to a shop

For whoever puts a release on the server of a shop. One shop after the other, the next one when the first is well. A release of the program files alone does not bring the libraries (`vendor/`) or the rules of the web server (`.htaccess`): these are the steps for them.

## Before

- [ ] Does the domain point at the folder `public/`, or at the folder above it?
- [ ] As which user do the website, the clock (cron) and the queue worker run? It should be one and the same.
- [ ] PHP 8.2 or newer with `mbstring`, `sodium`, `openssl`, `gd` and `zip`.
- [ ] A copy of the database **and** of the files, taken with `scripts/deploy/backup.sh` of the release.
- [ ] A quiet hour, and somebody who can place a test order.

## 1. The libraries, made beside the shop

The new folder is made next to the running shop and changed over only when it is whole. A source that does not answer then stops the preparation and not the shop.

1. Put the whole program of the release (not only the package of the changed files) into a new folder beside the shop, for example `../shop-libraries`. No `.env` belongs there.
2. In that folder, as the user of the website:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-scripts      # never "composer update"
echo $?                                                                         # go on only when this is 0
```

Use a present composer (2.7 or newer), with the same version of PHP the website runs on.

## 2. The change

```bash
php artisan down
cp composer.lock ../composer.lock.before
# the program files of the release, by its own tool or by hand
mv vendor ../vendor-before && mv ../shop-libraries/vendor vendor
cp ../shop-libraries/composer.lock composer.lock
php artisan package:discover
php artisan migrate --force
php artisan optimize:clear                                       # then config:cache, where it was used before
php artisan queue:restart
```

- `vendor/mpdf/mpdf/tmp` has to be writable for the website, or no invoice is made as a PDF.
- Restart PHP (PHP-FPM, or PHP in the hosting panel): it keeps the old program in its memory.

**The way back:** `php artisan down`, put `../vendor-before` and `../composer.lock.before` back in their places, take the program files back, `php artisan optimize:clear`, restart PHP, `php artisan up`. Keep `../vendor-before` for a week.

## 3. The rules of the web server, merged by hand

There are two files: `.htaccess` and `public/.htaccess`. Do not simply write over them.

1. Copy both files of the running shop aside.
2. Compare them with the files of the release. Keep every line the host or the owner wrote: the PHP version (`AddHandler`, `SetHandler`), the way to https, blocks of cPanel or LiteSpeed, rules of this shop alone. Put the rules of the release below them.
3. Does another site live in a folder below the shop, a blog for example? It needs a `.htaccess` of its own that begins with `RewriteEngine On`. Look before the change.
4. Ask from outside at once:

| Address | Answer |
|---|---|
| `/` | 200 |
| `/composer.json` | 403 or 404 |
| a style of the page | 200, with `Content-Encoding: gzip` |
| the picture of a product | 200 |

A 500 on every address means that the host does not allow one of the lines: put the old file back and ask the host which kinds of rule (`AllowOverride`) it allows. The rules need `FileInfo`, `Limit` and `Options`.

5. Empty the store of the host or of Cloudflare once, where there is one.

nginx reads neither file: [the web server of a shop](web-server.md).

## 4. The clock and the worker

- **One** line in the clock, as the user of the **website** and not as root:

  ```
  * * * * * cd /path/to/shop && php artisan schedule:run >> /dev/null 2>&1
  ```

  Take older lines of the same shop out, or its tasks run twice.
- A worker that is started again by itself (Supervisor, or the tool of the host): the line and the names of the queues stand in [the operations of the integrations](../integrations/operations.md). In `.env`: `QUEUE_CONNECTION=database`.

## 5. The copies

1. A folder outside the website, one for each shop: `/home/<account>/shop-backups/<shop>`, `chmod 700`, owned by the user of the clock.
2. The owner writes `BACKUP_KEY` into `.env` once and keeps the line in a second place ([copies](recovery.md)).
3. Panel, Monitoring, Backups: the folder, how many days, and **another hour for each shop** of the same server.
4. `php artisan shop:backup` once by hand. On the same day put that copy back into an empty database, look at it, and delete that database.
5. The uploaded files (`storage/app/public`, `storage/app/private`) are listed in the copy and not in it: let the host copy them.

## 6. Open the shop and look

`php artisan up`, then: the front page, the basket, a sign-in of the administration, an export, an invoice as a PDF, the upload of a picture, a sign-in in the app, a test order.

`php artisan shop:status --lang=ar` (or `en`) says what is still missing on the server. A point about a key is for the owner: a release changes no key ([the keys of a shop](keys.md)).
