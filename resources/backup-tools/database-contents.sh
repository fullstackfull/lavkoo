#!/usr/bin/env bash
#
# What a database holds, one line each: its tables, views, sequences, routines, events and triggers by name, and every line of its
# `migrations` table. backup.sh writes it beside the dump, restore-backup.sh compares a database with it before and after a restore.
# verify-backup.sh reads the live database with it. Sourced by the three; it runs nothing on its own.
#
#   database_contents <mysql option file> <database>

database_contents() {
  local defaults="$1" database="$2" objects migrations=""
  local client=(mysql --defaults-extra-file="$defaults" --default-character-set=utf8mb4 -N -B)

  objects="$("${client[@]}" -e "
    SELECT CASE table_type WHEN 'VIEW' THEN 'view' WHEN 'SEQUENCE' THEN 'sequence' ELSE 'table' END, table_name FROM information_schema.tables WHERE table_schema = DATABASE();
    SELECT LOWER(routine_type), routine_name FROM information_schema.routines WHERE routine_schema = DATABASE();
    SELECT 'event', event_name FROM information_schema.events WHERE event_schema = DATABASE();
    SELECT 'trigger', trigger_name FROM information_schema.triggers WHERE trigger_schema = DATABASE()" "$database")" || return 1

  # Asked of the text itself and not through a pipe into `grep -q`: that leaves at the first match, and under `pipefail` a writer which has
  # not finished the list then turns the answer into "no", so the migrations would be missing from one reading and not from the next.
  if [[ $'\n'"$objects"$'\n' == *$'\ntable\tmigrations\n'* ]]; then
    migrations="$("${client[@]}" -e "SELECT 'migration', migration, batch FROM migrations" "$database")" || return 1
  fi

  # `sort` in one fixed order, because the two sides are compared line by line and may be read by two different accounts.
  printf '%s\n%s\n' "$objects" "$migrations" | sed '/^$/d' | LC_ALL=C sort
}
