# Address: what the customer writes, and whether a parcel can go there

Part "Address" of [PROGRAM.md](PROGRAM.md). Branch `claude/geo-address` here and in the two apps.

## Done

- The questions `/api/v1/address/countries`, `/form`, `/places`, `/places/{id}` and `/missing-places` (the website has the same under `/address`). `regions` and `cities` answer as before.
- The form by levels on every page that uses `_unified-address-fields`.

## First step for whoever goes on

Run `vendor/bin/phpunit tests/Feature/Geography/Address`, then read `app/Services/Geography/Address`.
