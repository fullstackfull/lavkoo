#!/bin/bash
cd /home/user/wt/r215
export APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=pharmacy_testing_r215b DB_USERNAME=root DB_PASSWORD="${DB_PASSWORD:?the throwaway test server password, set it in the shell}"
export DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql EXPECT_DB_VERSION='^10\.11\.' GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1
echo "### the case that lost a worker, 12 times on MariaDB"
for i in $(seq 1 12); do
  printf 'attempt %2d: ' "$i"
  php vendor/bin/phpunit -c phpunit.mysql.xml \
    --filter 'test_four_processes_buying_and_dividing_in_two_markets_never_show_a_market_more_than_it_holds' \
    tests/Feature/Concurrency/CountryPoolPublishTest.php 2>&1 | grep -E "^(Tests:|OK)" | tail -1
done
echo "### the whole concurrency class, and the deterministic retry test"
php vendor/bin/phpunit -c phpunit.mysql.xml --display-skipped \
  tests/Feature/Concurrency/CountryPoolPublishTest.php \
  tests/Feature/SalesChannels/AMarkLostToADeadlockIsNotLostTest.php 2>&1 | tail -20
