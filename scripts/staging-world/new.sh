#!/usr/bin/env bash
# Another world beside one that stands: WORLD_HOME=... WORLD_DATABASE=lavkoo_e1 WORLD_PORTS=8440 new.sh HOME_OF_THE_OTHER [SNAPSHOT]
# It gets a copy of the snapshot, and its own ports, database, redis, workers, stand-ins and wall. Afterwards `$WORLD_HOME/w COMMAND` is all it takes.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"
other="${1:?the home of the world to copy}" snapshot="${2:-clean}"
[ -s "$other/snap/$snapshot.world/database.sql.zst" ] && [ -f "$other/world.env" ] || stop "'$other' has no snapshot '$snapshot'."
[ ! -e "$HOME_OF_WORLD/world.env" ] || stop "a world lives in '$HOME_OF_WORLD' already."
[ -z "$(mariadb -Ne "SELECT 1 FROM information_schema.tables WHERE table_schema = '$DATABASE' LIMIT 1")" ] || stop "the database '$DATABASE' has tables already."
! ss -ltnH "( sport >= :$PORT and sport <= :$((PORT + 9)) )" | grep -q . || stop "something listens between $PORT and $((PORT + 9)) already."

mkdir -p "$HOME_OF_WORLD"/{etc,snap,storage}
printf ': "${WORLD_DATABASE:=%s}" "${WORLD_PORTS:=%s}" "${WORLD_WORKERS:=%s}"\n' "$DATABASE" "$PORT" "${WORLD_WORKERS:-4}" > "$HOME_OF_WORLD/world.conf"
cp "$other/etc/pay.key" "$HOME_OF_WORLD/etc/pay.key"
cp "$other"/storage/oauth-{private,public}.key "$HOME_OF_WORLD/storage/"
[ ! -f "$other/gcc-overrides.php" ] || cp "$other/gcc-overrides.php" "$HOME_OF_WORLD/gcc-overrides.php"
cp -a "$other/snap/$snapshot.world" "$HOME_OF_WORLD/snap/$snapshot.world"
word="$(openssl rand -hex 16)"
mariadb -e "CREATE OR REPLACE USER '$DATABASE'@'127.0.0.1' IDENTIFIED BY '$word'; CREATE OR REPLACE USER '$DATABASE'@'localhost' IDENTIFIED BY '$word'; GRANT ALL ON \`$DATABASE\`.* TO '$DATABASE'@'127.0.0.1'; GRANT ALL ON \`$DATABASE\`.* TO '$DATABASE'@'localhost'"
# The key of the application stays: what the copied database keeps encrypted was written with it.
sed -e "s|$other/|$HOME_OF_WORLD/|g" -e "s|^APP_URL=.*|APP_URL=http://127.0.0.1:$PORT|" -e "s|^LAVKOO_TEST_WORLD=.*|LAVKOO_TEST_WORLD=$DATABASE|" -e "s|^LAVKOO_TEST_WORLD_PAYMENTS=.*|LAVKOO_TEST_WORLD_PAYMENTS=http://127.0.0.1:$PAY_PORT|" \
    -e "s|^DB_DATABASE=.*|DB_DATABASE=$DATABASE|" -e "s|^DB_USERNAME=.*|DB_USERNAME=$DATABASE|" -e "/^DB_PASSWORD=/d" -e "s|^REDIS_PORT=.*|REDIS_PORT=$REDIS_PORT|" -e "s|^MAIL_PORT=.*|MAIL_PORT=$MAIL_PORT|" \
    "$other/world.env" > "$HOME_OF_WORLD/world.env"
printf '%s=%s\n' DB_PASSWORD "$word" >> "$HOME_OF_WORLD/world.env"
chmod 0600 "$HOME_OF_WORLD/world.env"

cat > "$HOME_OF_WORLD/w" <<END
#!/usr/bin/env bash
# w deploy | reset [NAME] | snapshot [NAME] | status | up | down | artisan ... | js SCRIPT ...   (WORLD_TREE=/your/tree w deploy: from then on this world runs your tree)
export WORLD_HOME="$HOME_OF_WORLD" ; command="\${1:-status}"; shift || true
case "\$command" in
  deploy) exec "$HERE/up.sh" ;;
  artisan) source "$HERE/lib.sh"; artisan "\$@" ;;
  js) source "$HERE/lib.sh"; cd "\$TREE/tests/Browser/validation"
      export WORLD_URL="http://127.0.0.1:\$PORT" WORLD_OUTSIDE="http://127.0.0.1:\$OUTSIDE_PORT" WORLD_PASSWORD="\$(sed -n 's/^LAVKOO_TEST_WORLD_PASSWORD=//p' "\$HOME_OF_WORLD/world.env")" \
        WORLD_SHOTS="\${WORLD_SHOTS:-\$HOME_OF_WORLD/shots}" WORLD_PAYMENTS="\$HOME_OF_WORLD/outside/payments"
      export PLAYWRIGHT="\${PLAYWRIGHT:-\$(npm root -g)/playwright}" WORLD_ARTISAN="\$HOME_OF_WORLD/artisan"
      mkdir -p "\$WORLD_SHOTS"; exec node "\$@" ;;
  *) exec "$HERE/\$command.sh" "\$@" ;;
esac
END
printf '#!/bin/sh\nexec "%s/w" artisan "$@"\n' "$HOME_OF_WORLD" > "$HOME_OF_WORLD/artisan"
chmod 0755 "$HOME_OF_WORLD"/{w,artisan}

"$HERE/reset.sh" "$snapshot"
# The addresses of its own mail and of its own card provider are settings, and settings are in the copied database.
artisan world:build --markets= --no-interaction >/dev/null
"$HERE/snapshot.sh" "$snapshot"
echo "world: '$DATABASE' stands beside '$other'. $HOME_OF_WORLD/w"
