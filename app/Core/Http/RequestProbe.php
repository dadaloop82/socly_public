<?php
/*
 * SOCLY Project Header
 *
 *   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
 *   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
 *   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
 *   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
 *   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
 *   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
 *
 *   SOCLY — https://socly.it/
 *   Open-source project for association management.
 *   Independent project by Stimpfl Daniel. Free software.
 *   Repository: https://github.com/dadaloop82/socly_public
 *   License: Socly Source-Available License (Community / Base Edition)
 *   Copyright (c) 2026 Socly. All rights reserved.
 *
 *   This header is part of the project identity. Keep it in derived files.
 *
 */

declare(strict_types=1);

namespace Socly\Core\Http;

/**
 * Recognises the paths that automated vulnerability scanners ask every public
 * host for: WordPress endpoints (/wp-json/batch/v1), exposed configuration
 * dumps (/configuration.yml, /core/config/databases.yml, /core-cloud-config.yml),
 * .env/.git probes, phpMyAdmin and backup hunting.
 *
 * The router still answers 404 — the file really does not exist — but those
 * requests are logged at INFO instead of ANOMALY, so the anomaly log keeps
 * showing the failures an operator can actually act on.
 *
 * The list is deliberately conservative: a false positive only hides a path
 * from the anomaly log (it is still answered with a 404), it never serves or
 * blocks anything.
 */
final class RequestProbe
{
    /**
     * Case-insensitive expressions over the request path (query string excluded).
     *
     * @var list<string>
     */
    private const PATTERNS = [
        // WordPress core and its JSON/batch API: /wp-json/batch/v1, /wp-login.php, /wp/
        '#^/wp(?:-|/|$)#i',
        '#^/wordpress(?:/|$)#i',
        '#^/(?:xmlrpc|wp-config|wp-settings|wp-blog-header|wp-cron)\.php#i',

        // Configuration dumps: /configuration.yml, /core/config/databases.yml, /core-cloud-config.yml
        '#^/(?:configuration|credentials|secrets|parameters)(?:\.|/|$)#i',
        // Application directories that are never routed: /core/config/..., /app/..., /vendor/...
        '#^/(?:app|bin|bootstrap|config|core|database|etc|lang|resources|src|storage|vendor)(?:/|$)#i',
        // Exposed source, configuration and archive files
        '#\.(?:ya?ml|ini|env|sql|sqlite|db|bak|old|orig|save|swp|dist|conf|log|zip|tar|tgz|rar|7z)$#i',

        // Hidden files and directories: /.env, /.git/config, /.aws/credentials.
        // /.well-known/ stays legitimate (ACME challenges, carddav, security.txt).
        '#^/\.(?!well-known/)#i',

        // Database consoles, exposed backups, tooling endpoints
        '#^/(?:phpmyadmin[0-9]*|pma|myadmin|adminer(?:-[0-9.]+)?|mysqldumper|backups?|dumps?)(?:/|\.|$)#i',
        '#^/(?:actuator|server-status|server-info|cgi-bin|hnap1|boaform|telescope|_ignition|solr|jenkins|zabbix|grafana|nacos|druid)(?:/|$)#i',
    ];

    public static function isScannerPath(string $path): bool
    {
        $path = '/' . ltrim($path, '/');
        if ($path === '/') {
            return false;
        }
        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }
        return false;
    }
}
