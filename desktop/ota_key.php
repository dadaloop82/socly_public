#!/usr/bin/env php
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

/**
 * Public key of the OTA update channel.
 *
 * `update.php` checks the `SHA256SUMS.sig` asset of every release against this key before it
 * downloads anything: the SHA-256 alone proves the archive arrived intact, not that socly.it
 * published it (the digest sits in the same release). Without the signature an attacker able to
 * replace a release asset could replace the checksum with it.
 *
 * Generate the pair with `php desktop/build/ota-keys.php`: the private key goes in the repository
 * secret `SOCLY_OTA_SIGNING_KEY` (the release workflow signs `SHA256SUMS` with it), the public key
 * is pasted here. An empty string disables the check (download integrity only).
 *
 * @return array{public:string}
 */

return [
    'public' => '',
];
