#!/bin/bash
cd /home/user/wt/r215
export DB_STRICT_TESTS=1 GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1
exec php vendor/bin/phpunit --display-skipped
