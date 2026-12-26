#!/usr/bin/env bash
# Copies the code of the tree into the world, as a release: the words and files the running shop writes never reach the repository.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"
mkdir -p "$RELEASE" "$HOME_OF_WORLD"
echo "$TREE" > "$HOME_OF_WORLD/tree"
rsync -a --delete --exclude=/.git --exclude=/vendor --exclude=/node_modules --exclude=/storage --exclude=/public/storage --exclude=/.env --exclude=/bootstrap/cache --exclude=/graphify-out "$TREE/" "$RELEASE/"
[ -d "$RELEASE/vendor" ] || cp -al "$TREE/vendor" "$RELEASE/vendor" 2>/dev/null || cp -a "$TREE/vendor" "$RELEASE/vendor"
mkdir -p "$RELEASE/bootstrap/cache" "$HOME_OF_WORLD/cache"
[ ! -d "$TREE/storage/data" ] || rsync -a "$TREE/storage/data" "$HOME_OF_WORLD/storage/"
ln -sfn "$HOME_OF_WORLD/storage" "$RELEASE/storage"
ln -sfn "$HOME_OF_WORLD/storage/app/public" "$RELEASE/public/storage"
# What `config/gcc.php` keeps in the file and in no variable of the environment is changed in this copy alone, by $HOME_OF_WORLD/gcc-overrides.php.
[ -f "$HOME_OF_WORLD/gcc-overrides.php" ] || cp "$HERE/gcc-overrides.php.template" "$HOME_OF_WORLD/gcc-overrides.php"
mv -f "$RELEASE/config/gcc.php" "$RELEASE/bootstrap/gcc.shipped.php"
printf '<?php\n\nreturn array_replace_recursive(require %s, require %s);\n' "'$RELEASE/bootstrap/gcc.shipped.php'" "'$HOME_OF_WORLD/gcc-overrides.php'" > "$RELEASE/config/gcc.php"
git -C "$TREE" rev-parse HEAD > "$HOME_OF_WORLD/release.sha" 2>/dev/null || true
[ -z "$(git -C "$TREE" status --porcelain -uno 2>/dev/null)" ] || echo '+ uncommitted changes' >> "$HOME_OF_WORLD/release.sha"
echo "world: the code of $(tr '\n' ' ' < "$HOME_OF_WORLD/release.sha")is in place"
