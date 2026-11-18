=== SMCstylus Docker Loopback TLS ===
Contributors: smcstylus
Tags: docker, localhost, mkcert, tls, development
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A must-use plugin (mu-plugin) for WordPress in Docker: lets WordPress call https://*.localhost sites on the Docker host with certificate verification kept on, against your mkcert development CA.

== Description ==

SMCstylus Docker Loopback TLS is a must-use plugin (mu-plugin): a single PHP file with no settings screen.

When WordPress runs in a Docker container and calls a site such as https://myapp.localhost on the same machine, the request goes to the container's own loopback and the development certificate is not trusted. This plugin routes localhost and *.localhost requests to the Docker host gateway and trusts your development CA (for example mkcert's rootCA.pem) for them. Certificate and hostname verification stay on; sslverify is never set to false.

* Only localhost and *.localhost are affected (extendable with a filter).
* Constants SMC_LOOPBACK_TLS_CA_FILE and SMC_LOOPBACK_TLS_GATEWAY (or environment variables) set the CA file and the host gateway.
* Without a CA file TLS settings are not touched.

== Installation ==

1. Copy smcstylus-docker-loopback-tls.php to wp-content/mu-plugins/ (or bind-mount the single file in Docker Compose).
2. Mount your mkcert rootCA.pem (see `mkcert -CAROOT`) read-only at /etc/ssl/certs/mkcert-rootCA.pem in the container, or point SMC_LOOPBACK_TLS_CA_FILE to it.
3. Make host.docker.internal resolve (extra_hosts: "host.docker.internal:host-gateway") or set SMC_LOOPBACK_TLS_GATEWAY.

== Changelog ==

= 2.1.1 =
* Licence changed from MIT to GPLv2 or later, the licence of WordPress. No change in behaviour.

= 2.1.0 =
* New: constants / environment variables SMC_LOOPBACK_TLS_CA_FILE and SMC_LOOPBACK_TLS_GATEWAY, filters smc_loopback_tls_match_host, smc_loopback_tls_ca_file and smc_loopback_tls_gateway.
* New: the Docker host is detected from the default route when host.docker.internal does not resolve (inside a container only).
* Changed: nothing is hardcoded to one machine; without a CA file TLS settings are left alone.
* Changed: functions are prefixed smc_loopback_tls_.

= 2.0.0 =
* Routing of localhost and *.localhost to the Docker host with verification against a mounted CA.
