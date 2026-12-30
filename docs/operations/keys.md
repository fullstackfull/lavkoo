# The keys of a shop

`php artisan shop:status` and the security page of the monitoring say whether the shop runs on keys of its own. Neither ever shows a key.

The shop never makes, changes, moves or deletes a key by itself, not at an update either. Changing one is a step the owner takes, at an hour the owner chooses.

## The key of the shop (`APP_KEY`)

It locks cookies, signed links, the stored access data of payment, shipping and message services, the accounts of the sales channels, the second factor of the platform's staff and the message addresses of their phones. A shop never runs on the key of the example file.

To change it on a running shop, at a quiet hour and with a fresh copy of the database:

1. In `.env`, write the present value of `APP_KEY` behind `APP_PREVIOUS_KEYS=`. What is stored already stays readable with it. Where values stand there already, put it in front of them with a comma between.
2. `php artisan key:generate --force`, then `php artisan config:cache` where the configuration is cached.
3. **Leave `APP_PREVIOUS_KEYS` where it is, for good.** The old value stays there: whatever was not written again since is still locked with it, and without it staff could not sign in and services would lose their access. New values are locked with the new key alone.
4. Look: `php artisan shop:status`, a sign-in of the staff, a test order. Then open the settings of the payment, shipping and message services and save each one once, so that they are locked with the new key.
5. Write both lines, `APP_KEY` and `APP_PREVIOUS_KEYS`, into the password store: an older copy of the database needs the old one.

## The sign-in key of the apps

The shop takes it from `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` in `.env`, and from `storage/oauth-*.key` only where these two lines are missing. A pair in `.env` stays when a release brings such files. Each half stands on one line, in double quotes, with `\n` where a line ends.

After a change everybody who is signed in to the apps signs in once more. Where the configuration is cached, `php artisan config:cache` makes the change count.

## The key of the backup copies

`BACKUP_KEY` in `.env`, written once by the owner ([copies](recovery.md)). A copy opens only with the key it was locked with, so the line stays as it is and is kept in a second safe place, not on the same server and not beside the copies.
