# The keys of a shop

`php artisan shop:status` and the security page of the monitoring say whether the shop runs on keys of its own. Neither ever shows a key.

## The key of the shop (`APP_KEY`)

It locks cookies, signed links and the stored access data of payment, shipping and message services. A shop never runs on the key of the example file.

To change it on a running shop, at a quiet hour and with a fresh copy of the database:

1. In `.env`, write the present value of `APP_KEY` behind `APP_PREVIOUS_KEYS=`. What is stored already stays readable with it.
2. `php artisan key:generate --force`, then `php artisan config:cache` where the configuration is cached.
3. Open the settings of the payment, shipping and message services and save each one once, so that it is locked with the new key.
4. Take `APP_PREVIOUS_KEYS` out again after that, and only after `php artisan shop:status` and a test order are well.

## The sign-in key of the apps

`php artisan shop:signing-key` makes a new pair and writes it into `.env` as `PASSPORT_PUBLIC_KEY` and `PASSPORT_PRIVATE_KEY`. The shop takes the pair from there before it looks at `storage/oauth-*.key`, so a release that brings such files changes nothing. The files are left as they are.

Everybody who is signed in to the apps signs in once more after it. Choose an hour for that. Where the configuration is cached, run `php artisan config:cache` afterwards.

## The key of the backup copies

`php artisan shop:backup-key` writes `BACKUP_KEY` once and never replaces it, because older copies open only with the key they were locked with. Keep that line in a second safe place, not on the same server and not beside the copies.
