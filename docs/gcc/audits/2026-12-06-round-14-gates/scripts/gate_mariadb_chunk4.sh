#!/bin/bash
# Chunk 4 of 5 of the comprehensive MariaDB gate on the frozen code: 5894 tests.
# The suite is split because a background command here is killed at 2 hours and the whole set needs about 4.
# The five chunks together are every test in phpunit.mysql.xml exactly once (25,256), partitioned by top-level path.
cd /home/user/wt/r215
export APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=pharmacy_testing_r215b DB_USERNAME=root DB_PASSWORD="${DB_PASSWORD:?the throwaway test server password, set it in the shell}"
export DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql EXPECT_DB_VERSION='^10\.11\.' GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1
exec php vendor/bin/phpunit -c phpunit.mysql.xml --display-skipped \
  tests/Feature/StaffScope \
  tests/Feature/Wallet \
  tests/Feature/Catalog \
  tests/Feature/Payments \
  tests/Feature/OperationalCosts \
  tests/Unit/Fulfillment \
  tests/Unit/Architecture \
  tests/Feature/MyFatoorah \
  tests/Feature/Marketplace \
  tests/Unit/Deploy \
  tests/Unit/Ci \
  tests/Feature/Accounting \
  tests/Unit/OperationalCosts \
  tests/Feature/Notifications \
  tests/Feature/Marketing \
  tests/Unit/Utils \
  tests/Unit/SalesChannels \
  tests/Feature/Queue
