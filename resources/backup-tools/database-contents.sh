#!/usr/bin/env bash
#
# What a database holds, one line each: its tables, views, sequences, routines, events and triggers by name, and every line of its
# `migrations` table. backup.sh writes it beside the dump, restore-backup.sh compares a database with it before and after a restore.
# verify-backup.sh reads the live database with it. Sourced by the three; it runs nothing on its own.
#
#   database_contents <mysql option file> <database>
#   rows_in_dump <db.sql.gz>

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

# How many rows a dump of mysqldump holds of each table, "<table><tab><rows>", in the order of the dump: read from its own lines, so that it can be
# told whether a restore brought back what the copy holds. mysqldump writes a line break inside a value as \n, so a line never ends within one;
# what stands between quotes is taken out first, and each parenthesis that is left opens one row. Bodies of routines and triggers are passed over.
rows_in_dump() {
  gunzip -c "$1" | php -d memory_limit=-1 -d pcre.backtrack_limit=2000000000 -r '
    $name = "`((?:[^`]|``)+)`";
    $rows = [];
    $table = null;
    $isBody = false;
    while (($line = fgets(STDIN)) !== false) {
        if ($table === null) {
            if (strncmp($line, "DELIMITER ", 10) === 0) { $isBody = trim(substr($line, 10)) !== ";"; continue; }
            if ($isBody) { continue; }
            if (preg_match("/^CREATE TABLE (?:IF NOT EXISTS )?{$name} \(/", $line, $found)) { $rows[$found[1]] ??= 0; continue; }
            if (!preg_match("/^INSERT\s+INTO {$name}(?: \((?:`(?:[^`]|``)+`(?:, )?)+\))? VALUES/", $line, $found)) { continue; }
            $table = $found[1];
            $line = substr($line, strlen($found[0]));
        }
        $bare = preg_replace("/\x27[^\x27\\\\]*+(?:\\\\.[^\x27\\\\]*+)*+\x27/s", "", $line);
        if ($bare === null) { fwrite(STDERR, "a line of the dump cannot be read: " . preg_last_error_msg() . "\n"); exit(1); }
        $rows[$table] = ($rows[$table] ?? 0) + substr_count($bare, "(");
        if (str_ends_with(rtrim($bare), ";")) { $table = null; }
    }
    if ($table !== null) { fwrite(STDERR, "the dump ends within the rows of a table\n"); exit(1); }
    foreach ($rows as $table => $count) { echo str_replace("``", "`", $table), "\t", $count, "\n"; }'
}

# Tables that had rows when they were counted beside the dump and have none in it: "<table><tab><rows counted>". The dump is one reading of a
# moment just before, so a shop that is open explains a few rows more or less and never this. The tables of the queue are left out: they do empty.
emptied_in_dump() {
  LC_ALL=C awk -F'\t' 'NR == FNR { held[$1] = $2; next } $1 != "jobs" && $1 != "failed_jobs" && ($1 in held) && held[$1] == 0 && $2 > 0 { print $1 "\t" $2 }' "$1" "$2"
}
