<?php
// SPDX-License-Identifier: Apache-2.0
//
// rdns.php: how long one reverse DNS lookup takes from PHP, address by address
//
// WHY THIS EXISTS: gethostbyaddr() can block a web request for many seconds on some
// addresses. Run this on addresses from your own access log to see whether yours do.
//
// Needs no root and changes nothing. It asks your DNS resolver about each address you give.
//
// The article that explains it:
// https://dev.to/vainamoinen/phps-gethostbyaddr-can-stall-20-s-on-mobile-ips-2iai

// php rdns.php <ip> [<ip> ...]  -- times one reverse lookup per address
foreach (array_slice($argv, 1) as $ip) {
    $t = microtime(true);
    $h = gethostbyaddr($ip);
    printf("%-15s %6.2fs -> %s\n", $ip, microtime(true) - $t, var_export($h, true));
}
