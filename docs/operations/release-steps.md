# Bringing a release to a shop

For whoever puts a release on the server of a shop. One shop after the other, the next one when the first is well. The package of the changed files brings neither the libraries (`vendor/`) nor the rules of the web server (`.htaccess`): these are the steps for all of it.

**Not yet rehearsed on a server.** Go through it once on a copy of the shop before the first real one.

Every command is given in the folder of the shop (the one that holds `artisan`), as the user of the website, in one and the same window, because `$SIDE` below is known only there:

```bash
cd /path/to/shop
SIDE=/home/<account>/shop-release/<shop>          # outside every website, on the same disk, a folder of its own for each shop
mkdir -p "$SIDE" && chmod 700 "$SIDE"
```

## 1. The new program, made beside the shop

Nothing of the running shop is changed here. A source that does not answer then stops the preparation and not the shop.

1. Put the **whole** program of the release (not only the package of the changed files) into `$SIDE/new`. No `.env` belongs there.
2. Does the server have what the release needs? Ask with the same PHP the website runs on:

```bash
( cd "$SIDE/new" && composer check-platform-reqs --no-dev --lock )      # no line may say "failed" or "missing"
```

It asks for PHP 8.2 or newer and, among others, `bcmath`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `mysqli`, `openssl`, `simplexml`, `sodium`, `xmlreader`, `xmlwriter` and `zip`.

3. Fetch the libraries, with a present composer (2.7 or newer):

```bash
( cd "$SIDE/new" && composer install --no-dev --prefer-dist --optimize-autoloader --no-scripts ); echo $?      # never "composer update"
```

Go on only when the last line is `0`. One library, PhonePe, does not come from GitHub but from `phonepe.mycloudrepo.io`. When that does not answer: wait and try again later, do not go on without it.

4. Make the package of the changed files, **not on the server** but in a clone of the shop's repository. `<old>` is the commit the shop runs, `<release>` the new one:

```bash
git switch -c for-the-package <release>
git diff --no-renames --diff-filter=D --name-only <old> <release> -- . ':!docs' ':!tests' ':!scripts' ':!.github' > ../stays-with-the-shop.txt
git restore --source=<old> --staged --worktree --pathspec-from-file=../stays-with-the-shop.txt
git restore --source=<old> --staged --worktree -- composer.json composer.lock package.json package-lock.json .htaccess public/.htaccess \
    artisan robots.txt sitemap.xml public/robots.txt public/sitemap.xml firebase-messaging-sw.js public/firebase-messaging-sw.js
git commit -m "What the package does not carry"
php scripts/deploy/build-overlay.php --base=<old> --head=for-the-package --outside=Modules --outside=public --out=../package --archive
```

- The builder refuses a release that changes `composer.lock` or takes files away. That is why this branch, which is for the package only and is never joined, leaves those as the shop has them; the libraries, the rules of the web server and the old files have their own steps below. A file git does not know in `<old>` is left out of the command. When the builder still names a file (`artisan`, for example, when only its mode changed), put that one back in the same way and do it by hand.
- `stays-with-the-shop.txt` is for the builder only. It names the shop's own languages and pictures too: it is **never** used on the server.
- `Modules/` and `public/` go in only because `--outside` says so. When nothing changed in one of the two, the builder refuses its `--outside`: leave that one out. Read first what changes there (`git diff <old> <release> -- Modules public`), the taxes above all.
- A migration nobody tried on a copy stops the builder. Try it on a copy; `--unrehearsed="<why>"` only says in the package that nobody did.

Bring `package` to the server, into `$SIDE`.

## 2. Before the change

- [ ] Does the domain point at the folder `public/`, or at the folder above it?
- [ ] As which user do the website, the clock (cron) and the queue worker run? It should be one and the same.
- [ ] A quiet hour, and somebody who can place a test order.
- [ ] A copy of the database **and** of the files, with the tools of the new program:

```bash
bash "$SIDE/new/scripts/deploy/backup.sh" --app="$PWD" --to=/home/<account>/shop-backups/<shop>
bash "$SIDE/new/scripts/deploy/verify-backup.sh" --backup=<the folder it printed> --app="$PWD"
```

- [ ] The package fits. This changes nothing and names every file that is not as the release expects it. Look at each one before going on:

```bash
php "$SIDE/package/deploy.php" verify --app="$PWD"
php "$SIDE/package/tools/server-reading.php" --app="$PWD" --out="$SIDE/reading.json" --commit=<old>
```

`--commit` says which commit the shop runs. It is needed the first time, when no earlier release was brought by this tool; later the tool knows it.

## 3. The change

Go on to the next line only when the last one ended well.

```bash
php artisan down
php "$SIDE/package/deploy.php" apply --app="$PWD" --yes --reading="$SIDE/reading.json"      # write down the way back it prints

# the libraries
cp composer.json composer.lock "$SIDE/"
mv vendor "$SIDE/vendor-before" && mv "$SIDE/new/vendor" vendor
cp "$SIDE/new/composer.json" "$SIDE/new/composer.lock" .

# what the old program remembered of its libraries and its settings: first of all, or nothing below starts
mkdir -p "$SIDE/cache-before" && mv bootstrap/cache/*.php "$SIDE/cache-before/"
php artisan package:discover
php artisan optimize:clear
php artisan migrate --force
php artisan queue:restart
```

- A **queue worker** of the old program that still runs after `migrate` writes lines without a seal into the audit trail. Stop it before `php artisan down` and start it after `php artisan up` where the host lets you; `queue:restart` right after the migration is the least. If the first `php artisan gcc:audit:verify` names such lines: `php artisan gcc:audit:verify --begin-anew` once.
- Was there a `config.php` in `$SIDE/cache-before`? Then this shop keeps its settings in one file: `php artisan config:cache` after the migration. Otherwise leave that command alone.
- **Old files of the program that are not used any more** are laid aside, not deleted. What the shop has and the release has not is **not** the same thing: its own languages, pictures and pages are among that. So the list is made from the other side: [`old-files.sha256`](old-files.sha256) names the files the older program had and the new one has not, each with its checksum. Only a file that is still word for word the one of the older program, and that this shop's own new program does not have either, comes on the list. First the list alone, which changes nothing:

```bash
while IFS= read -r line; do
  file=${line:66}
  if [ -f "$file" ] && [ ! -e "$SIDE/new/$file" ] && [ "$(sha256sum < "$file" | cut -c1-64)" = "${line:0:64}" ]; then printf '%s\n' "$file"; fi
done < "$SIDE/new/docs/operations/old-files.sha256" > "$SIDE/lay-aside.txt"
wc -l "$SIDE/lay-aside.txt"; less "$SIDE/lay-aside.txt"
```

  **Read it.** It holds pages, scripts and styles of the older program and nothing else. Take out every line you do not know. An empty list is right too: then there is nothing to do. Then:

```bash
while IFS= read -r file; do
  case "/$file" in
    /storage/*|/public/storage/*|/Modules/*|/public/Modules/*|/vendor/*|*/lang/*|*/upload/*|*/uploads/*|*/.*|*AuthKey*|*oauth-*|*.p8|*.p12|*.pem|*.pfx|*.key|*.crt)
      echo "left where it is: $file"; continue ;;
  esac
  if [ -f "$file" ] && [ ! -e "$SIDE/new/$file" ]; then mkdir -p "$SIDE/gone/$(dirname "$file")" && mv "$file" "$SIDE/gone/$file"; fi
done < "$SIDE/lay-aside.txt"
```

  The second half refuses languages, uploads, add-ons, hidden files and keys by itself, whatever stands on the list. What becomes of a key is the owner's decision, and the new rules of the web server hand out none.

- `robots.txt`, `sitemap.xml` and `firebase-messaging-sw.js` the shop writes itself: they stay as they are.
- `vendor/mpdf/mpdf/tmp` has to be writable for the website, or no invoice is made as a PDF.
- Restart PHP (PHP-FPM, or PHP in the hosting panel): it keeps the old program in its memory.

The shop stays closed until step 7.

## 4. The rules of the web server, merged by hand

There are two files: `.htaccess` and `public/.htaccess`. Do not simply write over them.

1. `cp .htaccess "$SIDE/htaccess-before"; cp public/.htaccess "$SIDE/public-htaccess-before"`
2. Take the two files of the release (`$SIDE/new/.htaccess`, `$SIDE/new/public/.htaccess`) and put into them, **at the top**, what the host or the owner wrote into the old ones: the PHP version (`AddHandler`, `SetHandler`), the way to https, blocks of cPanel or LiteSpeed, rules of this shop alone.
3. **The old rules of the shop itself go out.** Above all, no old `RewriteRule ^ index.php [L]` may stand above the new rules: it answers first, and what is refused below it is never reached.
4. The Syrian shop has a block of its own at the top of `public/.htaccess`: it refuses `crt`, `zip` and other endings, and says `Options -Indexes`. The new rules refuse the same, but for a `zip` that was sent as an upload. Keep the block if that is not wanted there.
5. Does another site live in a folder below the shop, a blog for example? It needs a `.htaccess` of its own that begins with `RewriteEngine On`. Look before the change.
6. Ask from outside at once, while the shop is still closed:

| Address | Answer |
|---|---|
| `/` | 503: the shop is closed, and the rules are understood |
| `/.env` | 403 or 404 |
| `/composer.json` | 403 or 404 |
| a style of the page | 200, with `Content-Encoding: gzip` |
| the picture of a product | 200 |

A 500 on every address means that the host does not allow one of the lines: put the old file back and ask the host which kinds of rule (`AllowOverride`) it allows. The rules need `FileInfo`, `Limit` and `Options`.

7. Empty the store of the host or of Cloudflare once, where there is one.

nginx reads neither file: [the web server of a shop](web-server.md).

## 5. The clock and the worker

- **One** line in the clock, as the user of the **website** and not as root:

  ```
  * * * * * cd /path/to/shop && php artisan schedule:run >> /dev/null 2>&1
  ```

  Take older lines of the same shop out, or its tasks run twice.
- Did the clock run as root before? Then the logs belong to root and the website cannot write into them. Once, as root: `chown <website user> storage/logs/*`
- A worker that is started again by itself (Supervisor, or the tool of the host): the line and the names of the queues stand in [the operations of the integrations](../integrations/operations.md). In `.env`: `QUEUE_CONNECTION=database`.

## 6. The copies

1. The server needs `bash`, `mysqldump`, `mysql`, `tar`, `gzip` and `sha256sum`, and PHP has to be allowed to start programs (`proc_open`).
2. A folder outside the website, one for each shop: `/home/<account>/shop-backups/<shop>`, `chmod 700`, owned by the user of the clock.
3. The owner writes `BACKUP_KEY` into `.env` once and keeps the line in a second place ([copies](recovery.md)). Where the settings are kept in one file (step 3), `php artisan config:cache` after it, or the shop does not see the line.
4. Panel, Monitoring, Backups: the folder, how many days, and **another hour for each shop** of the same server.
5. `php artisan shop:backup` once by hand. On the same day put that copy back into an empty database, look at it, and delete that database.
6. The uploaded files (`storage/app/public`, `storage/app/private`) are listed in the copy and not in it: let the host copy them.

## 7. Open the shop and look

`php artisan up`, then:

| What | Answer |
|---|---|
| `/` | 200 |
| `/.env` | 403 or 404 |
| an invoice as a PDF | 200, and it opens |

Then the basket, a sign-in of the administration, an export, the upload of a picture, a sign-in in the app, a test order.

`php artisan shop:status --lang=ar` (or `en`) says what is still missing on the server. A point about a key is for the owner: a release changes no key ([the keys of a shop](keys.md)).

Keep `$SIDE` for a week.

## The way back

**First the database, and that is a decision of the owner:**

- **It stays as it is** (the usual way). The migrations remain and nothing that was ordered is lost. The older program lives with the new tables and columns.
- **The copy of step 2 is put back.** Only when the database itself is damaged: **everything ordered, paid and written since that copy is lost.** `RESTORE.txt` in the folder of the copy holds the line for it.

First wait until no payment is under way (Panel, Monitoring): a payment begun with the new program is finished by the new program.

After an **older copy of the database** was put back on purpose: `php artisan gcc:audit:verify --begin-anew` once, or every night reports the difference.

Then the program. When the new program does not even start, `php artisan down` ends with an error: go on with the next line, the shop does not answer anyway.

```bash
php artisan down
php "$SIDE/package/deploy.php" rollback --backup-dir=<the folder "apply" printed>
[ -d "$SIDE/gone" ] && cp -Rp "$SIDE/gone/." .
mv vendor "$SIDE/vendor-new" && mv "$SIDE/vendor-before" vendor
cp "$SIDE/composer.json" "$SIDE/composer.lock" .
cp "$SIDE/htaccess-before" .htaccess; cp "$SIDE/public-htaccess-before" public/.htaccess
mkdir -p "$SIDE/cache-new" && mv bootstrap/cache/*.php "$SIDE/cache-new/"
php artisan package:discover
php artisan optimize:clear                                      # then config:cache, where it was used before
php artisan queue:restart
# restart PHP
php artisan up
```

With the old `.htaccess` the web server hands out again what the new one refused: bring the new rules back as soon as the reason is found.

## For whoever makes the release: the list of the old files

`old-files.sha256` is written in the repository of the platform (the repositories of the shops do not hold its history) and goes into the release. `<first>` is the oldest program a shop may still run; run it once more for each other old one and join the lists.

```bash
git diff --no-renames --diff-filter=D --name-only <first> <release> -- . ':!docs' ':!tests' ':!scripts' ':!.github' ':!.claude' \
  | grep -vE '^"|^(storage|public/storage|resources/lang|Modules|public/Modules|vendor|bootstrap/cache|backup)/|/(lang|uploads?|\.well-known)/|(^|/)\.|AuthKey|oauth-|\.(p8|p12|pem|pfx|key|crt)$|(robots\.txt|sitemap.*\.xml|firebase.*\.js)$' \
  | while IFS= read -r file; do printf '%s  %s\n' "$(git show "<first>:$file" | sha256sum | cut -d' ' -f1)" "$file"; done \
  | LC_ALL=C sort -k2 | uniq > docs/operations/old-files.sha256
```
