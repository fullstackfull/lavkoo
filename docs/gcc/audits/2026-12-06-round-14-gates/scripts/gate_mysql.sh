#!/bin/bash
cd /home/user/wt/r215
export APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=pharmacy_testing_r215b DB_USERNAME=root DB_PASSWORD="${DB_PASSWORD:?the throwaway test server password, set it in the shell}"
export DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1
exec php vendor/bin/phpunit -c phpunit.mysql.xml --display-skipped
