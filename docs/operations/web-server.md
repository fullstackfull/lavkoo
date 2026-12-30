# The web server of a shop

The domain of a shop points at the folder `public/` of the application. Where a hosting plan cannot do that, it may point at the folder above it: both work, and the rules below hold for both.

## Apache and LiteSpeed

Nothing to set up: `.htaccess` and `public/.htaccess` carry the rules. They need `mod_rewrite` and `AllowOverride All`, or at least `FileInfo Limit Options`. Two parts work only where their module is switched on, and are skipped where it is not:

| Part | Module |
|---|---|
| pages, styles, scripts and answers are sent compressed | `mod_deflate`, `mod_filter` |
| browsers keep pictures, styles and scripts | `mod_headers` |

`php artisan shop:status` says whether the pages of the shop arrive compressed.

A folder or a file of your own beside the application is served, unless it is a script, an archive, a copy of a database, a log, or carries the name of a folder of the application. A script other than `index.php` does not run: put a tool of your own under another domain.

## nginx

nginx reads no `.htaccess`, so its configuration carries the same rules. The `map` blocks stand beside the `server` block, not inside it.

```nginx
map $arg_v $shop_keeps_style   { "" "public, max-age=3600";   default "public, max-age=31536000, immutable"; }
map $arg_v $shop_keeps_picture { "" "public, max-age=604800"; default "public, max-age=31536000, immutable"; }

server {
    listen 443 ssl http2;
    server_name shop.example;
    root /var/www/shop/public;
    index index.php;
    client_max_body_size 64m;

    gzip on;
    gzip_vary on;
    gzip_proxied any;
    gzip_comp_level 5;
    gzip_min_length 512;
    gzip_types text/css text/plain text/xml text/javascript application/javascript application/json application/manifest+json application/ld+json application/xml application/rss+xml image/svg+xml font/ttf font/otf application/vnd.ms-fontobject;

    # Files with a leading dot, except the folder the certificate authorities and the app stores read
    location ~ (^|/)\.(?!well-known(/|$)) { return 404; }

    # index.php is the only script
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~* \.((php[0-9]*|phtml|pht|phps|phar)([./]|$)|(cgi|pl|py|shtml)(/|$)) { return 404; }

    # Never a page of the shop
    location ~* (\.(sql|mysql|dump|sqlite3?)(\.[a-z0-9]+)*|\.(db|rdb|wpress|log|bak|bk|old|orig|save|swp|swo|tmp|sh|bash|bat|cmd|ini|env|lock|inc|jks|keystore|ppk|kdbx|ovpn|key|pem|p8|p12|pfx|crt)|~)$ { return 404; }
    location ~* ^/(?!storage/).*\.(zip|rar|7z|tar|t?gz|bz2|xz)$ { return 404; }
    location ~* /(id_(rsa|dsa|ecdsa|ed25519)(\.pub)?|error_log|web\.config|composer\.json|routes\.json)$ { return 404; }

    # Until 2027 the key of the sign-in with Apple was kept among the uploads under an ending that is served
    location ^~ /storage/apple-login/ { return 404; }

    # A service worker that is kept is one that cannot be corrected
    location = /firebase-messaging-sw.js { add_header Cache-Control "no-cache"; try_files $uri /index.php?$query_string; }

    location ~* \.(css|js|mjs)$ { add_header Cache-Control $shop_keeps_style; try_files $uri /index.php?$query_string; }
    location ~* \.(svg|png|jpe?g|gif|webp|avif|ico|woff2?|ttf|otf|eot)$ { add_header Cache-Control $shop_keeps_picture; try_files $uri /index.php?$query_string; }

    # Everything else is a file of public/ or an address of the application, which says itself how long its answer may be kept
    location / { try_files $uri $uri/ /index.php?$query_string; }
}
```

The root is always `public/` here: with nginx the domain must not point at the folder above it.

## After a change

Open one page and one style from outside and read the headers:

```bash
curl -sI -H 'Accept-Encoding: gzip' https://shop.example/ | grep -iE 'content-encoding|cache-control'      # gzip, and "private" for the page
curl -s -o /dev/null -w '%{http_code}\n' https://shop.example/composer.json                                  # 403 or 404
```
