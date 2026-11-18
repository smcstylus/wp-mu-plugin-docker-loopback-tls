<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# SMCstylus Docker Loopback TLS (mu-plugin)

**A must-use plugin (mu-plugin) for WordPress in Docker: lets WordPress call https://*.localhost sites on the Docker host with certificate verification kept on, against your mkcert development CA.**

[![WordPress](https://img.shields.io/badge/WordPress-5.0%20to%207.1-21759b?logo=wordpress&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.0%2B-777bb4?logo=php&logoColor=white)](#requirements)
![Type](https://img.shields.io/badge/type-must--use%20plugin-555)
[![License: GPL v2 or later](https://img.shields.io/badge/License-GPLv2%20or%20later-2ea44f)](LICENSE)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Configuration](#configuration) · [Verify](#how-to-verify-it-works) · [Troubleshooting](#troubleshooting) · [Uninstall](#uninstall)

</div>

---

## What it does

| | |
| --- | --- |
| **Routes to the host** | A request from WordPress to `localhost` or `*.localhost` goes to the Docker host (`host.docker.internal`, or the container's default gateway) instead of the container's own loopback, where nothing listens. The URL and the `Host` header do not change. |
| **Keeps TLS on** | For those hosts the development CA you mount (mkcert's `rootCA.pem`) is used as the trust store. Certificate and hostname verification stay **on**; the plugin never sets `sslverify` to `false`. |
| **Only local hosts** | Every other URL is left alone. Extending the match is opt-in, through a filter. |
| **No-op without a CA** | If no CA file is present, TLS settings are not touched at all. |

## Why and when you need it

You run WordPress in a Docker container and a second site on the same machine at `https://myapp.localhost`, served by a reverse proxy on the host with an [mkcert](https://github.com/FiloSottile/mkcert) certificate. From inside the container two things go wrong whenever WordPress calls that site (REST API, loopback and cron requests, a headless front end, webhooks, a plugin that fetches a feed from the other site):

1. libcurl resolves every `*.localhost` name to `127.0.0.1`, which in the container is the container itself, so the connection is refused.
2. Even when it connects, the mkcert certificate is not trusted, and the usual "fix" (`sslverify => false`) switches verification off.

This plugin fixes both with one file and no change to WordPress or to your sites.

## Requirements

- WordPress 5.0 or newer (tested up to 7.1).
- PHP 8.0 or newer, with the cURL extension (WordPress's default transport).
- WordPress running in a Docker (or Podman) container that can reach the host: `host.docker.internal` (see below) or the default bridge gateway.
- A development CA in PEM format, for example mkcert's `rootCA.pem`, mounted into the container.
- The web server on the host must listen on an address the container can reach (not only `127.0.0.1`).

## Install

Pick one way. The plugin is one PHP file and has no dependencies.

**1. Copy the file** into the `mu-plugins` folder of the container (create the folder if it does not exist):

```bash
cp smcstylus-docker-loopback-tls.php wp-content/mu-plugins/
```

**2. Bind-mount the single file in Docker Compose** (nothing to copy, updates with the repository):

```yaml
services:
  wordpress:
    volumes:
      # the plugin, as one file
      - ./wp-mu-plugin-docker-loopback-tls/smcstylus-docker-loopback-tls.php:/var/www/html/wp-content/mu-plugins/smcstylus-docker-loopback-tls.php:ro
      # the mkcert root CA, at the path the plugin looks at by default
      - ${HOME}/.local/share/mkcert/rootCA.pem:/etc/ssl/certs/mkcert-rootCA.pem:ro
    extra_hosts:
      # makes host.docker.internal work on Linux too
      - "host.docker.internal:host-gateway"
```

**3. Composer.** The package type is `wordpress-muplugin`, so with [composer/installers](https://github.com/composer/installers) it lands in your `mu-plugins` folder:

```bash
composer config repositories.smcstylus-docker-loopback-tls vcs https://github.com/smcstylus/wp-mu-plugin-docker-loopback-tls
composer require smcstylus/wp-mu-plugin-docker-loopback-tls
```

WordPress only loads PHP files that sit directly in `mu-plugins/`, not in sub-folders, so a Composer install needs a one-line loader, for example `wp-content/mu-plugins/smcstylus-loader.php`:

```php
<?php
require_once WPMU_PLUGIN_DIR . '/wp-mu-plugin-docker-loopback-tls/smcstylus-docker-loopback-tls.php';
```

### Find and mount the mkcert CA

mkcert keeps its CA in a folder that it prints:

```bash
mkcert -CAROOT        # for example /home/you/.local/share/mkcert
ls "$(mkcert -CAROOT)/rootCA.pem"
```

Mount that `rootCA.pem` (read-only) into the container. The default path the plugin checks is `/etc/ssl/certs/mkcert-rootCA.pem`; any other path works if you set `SMC_LOOPBACK_TLS_CA_FILE`. If the site certificates were not made by mkcert, mount your own development CA the same way. Never mount `rootCA-key.pem`.

## Configuration

Settings are optional. Define a constant in `wp-config.php` (or set an environment variable of the same name in the container; the constant wins).

| Constant / environment variable | Default | Meaning |
| --- | --- | --- |
| `SMC_LOOPBACK_TLS_CA_FILE` | first readable of `/etc/ssl/certs/mkcert-rootCA.pem`, `/usr/local/share/ca-certificates/mkcert-rootCA.crt` | Path of the development CA (PEM) inside the container. An empty string means "no CA": TLS settings are left alone. |
| `SMC_LOOPBACK_TLS_GATEWAY` | `host.docker.internal`; if it does not resolve and the plugin runs inside a container, the container's default gateway from `/proc/net/route` | Host name or IPv4 address of the Docker host. An empty string disables routing. |

```php
// wp-config.php
define( 'SMC_LOOPBACK_TLS_CA_FILE', '/etc/ssl/certs/48cdc96f.0' ); // CA mounted under a hashed name
define( 'SMC_LOOPBACK_TLS_GATEWAY', '172.17.0.1' );                // a fixed host address
```

| Filter | Arguments | Default behaviour |
| --- | --- | --- |
| `smc_loopback_tls_match_host` | `bool $match, string $host, string $url` | `true` for `localhost` and `*.localhost`. Return `true` to include more hosts. |
| `smc_loopback_tls_ca_file` | `?string $file` | The CA file found above. Return `null` or `''` to leave TLS settings untouched. |
| `smc_loopback_tls_gateway` | `string $ip` | The detected IPv4 address of the host. Return `''` to disable routing. |

```php
// Also route and verify https://myapp.test (the certificate must be signed by the development CA).
add_filter( 'smc_loopback_tls_match_host', static function ( bool $match, string $host ): bool {
	return $match || 'myapp.test' === $host;
}, 10, 2 );
```

### What stays safe

- Verification is never switched off. For a matching host the plugin sets `sslverify` to `true` and `sslcertificates` to your CA file, so only certificates signed by that CA are accepted for it (the system bundle is not used for those hosts).
- Only `localhost`, `*.localhost` and hosts you add yourself are affected. `localhost.example.com` or `example.com/?x=a.localhost` do not match.
- Without a readable CA the plugin does not touch TLS settings. Routing to the host still applies (it also serves plain `http://` sites); a TLS request then fails verification instead of being accepted.

## How to verify it works

From the host, run a request through WordPress inside the container (adjust the service and the URL):

```bash
docker compose exec wordpress wp eval --allow-root '
  $r = wp_remote_get( "https://myapp.localhost/" );
  echo is_wp_error( $r ) ? "ERROR: " . $r->get_error_message() : "HTTP " . wp_remote_retrieve_response_code( $r );
  echo PHP_EOL;'
```

With the plugin and the CA in place you get `HTTP 200` (or whatever status your site returns). Without the plugin the same command prints a cURL error 7 (connection refused) or 60 (certificate).

To check each part by hand from inside the container:

```bash
docker compose exec wordpress sh -c 'getent hosts host.docker.internal; ls -l /etc/ssl/certs/mkcert-rootCA.pem'
docker compose exec wordpress wp plugin list --status=must-use --allow-root
```

The plugin appears in the must-use list as "SMCstylus Docker Loopback TLS".

## Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| cURL error 7, "Failed to connect" | The host's web server listens only on `127.0.0.1`, or a firewall blocks the Docker bridge. Make it listen on `0.0.0.0` (or the bridge address). Check with `curl --resolve myapp.localhost:443:<gateway> https://myapp.localhost/` inside the container. |
| cURL error 60, "SSL certificate problem" | No CA is mounted at the expected path (check `SMC_LOOPBACK_TLS_CA_FILE`), the mounted CA did not sign the site certificate, or the certificate does not list the host name. Re-run `mkcert myapp.localhost` and restart the web server. |
| Still connects to the container itself | `host.docker.internal` does not resolve and no default route was found: add `extra_hosts: ["host.docker.internal:host-gateway"]`, or set `SMC_LOOPBACK_TLS_GATEWAY` to the host's IPv4 address. |
| Nothing changes | The plugin is not in `wp-content/mu-plugins/` (not in a sub-folder), or the request does not use the WordPress HTTP API (code that calls cURL or Guzzle directly is not covered). |
| Wrong CA path after moving the mount | A constant defined in `wp-config.php` beats the environment variable; check both. |

## Uninstall

Delete `smcstylus-docker-loopback-tls.php` from `wp-content/mu-plugins/` (and the bind-mount line or Composer package). The plugin stores nothing: no options, no database tables, no files, no scheduled events. After deleting it WordPress behaves as before.

## Links

- Repository: <https://github.com/smcstylus/wp-mu-plugin-docker-loopback-tls>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/wp-mu-plugin-docker-loopback-tls/issues>

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

© Mihai Calin Simion · [simion.mihai.calin@gmail.com](mailto:simion.mihai.calin@gmail.com) · [smcstylus.com](https://smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
