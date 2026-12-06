#!/bin/bash
# Chunk 5 of 5 of the comprehensive MariaDB gate on the frozen code: 1669 tests.
# The suite is split because a background command here is killed at 2 hours and the whole set needs about 4.
# The five chunks together are every test in phpunit.mysql.xml exactly once (25,256), partitioned by top-level path.
cd /home/user/wt/r215
export APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=pharmacy_testing_r215b DB_USERNAME=root DB_PASSWORD="${DB_PASSWORD:?the throwaway test server password, set it in the shell}"
export DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql EXPECT_DB_VERSION='^10\.11\.' GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1
exec php vendor/bin/phpunit -c phpunit.mysql.xml --display-skipped \
  tests/Feature/Pos \
  tests/Feature/Concurrency \
  tests/Unit/PlatformAdmin \
  tests/Unit/Accounting \
  tests/Feature/Checkout \
  tests/Unit/Security \
  tests/Feature/Loyalty \
  tests/Unit/Customer \
  tests/Feature/Referral \
  tests/Feature/Inventory \
  tests/Feature/Catalogue \
  tests/Feature/Refund \
  tests/Unit/Payments \
  tests/Unit/Money \
  tests/Feature/Localization \
  tests/Feature/Coupon \
  tests/Feature/Customer \
  tests/Feature/Payment \
  tests/Feature/DeepLink \
  tests/Unit/Http \
  tests/Feature/CustomerApi \
  tests/Unit/Wallet \
  tests/Feature/Permissions \
  tests/Feature/Api \
  tests/Unit/MyFatoorah \
  tests/Feature/Cart \
  tests/Feature/Retention \
  tests/Feature/Theme \
  tests/Feature/Seeders \
  tests/Feature/Money \
  tests/Feature/Migrations \
  tests/Feature/Auth \
  tests/Feature/Web \
  tests/Feature/Currency \
  tests/Unit/Marketplace \
  tests/Unit/Localization \
  tests/Feature/Blog
