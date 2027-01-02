<?php
// SPDX-License-Identifier: Apache-2.0
//
// feed-contract.php: check that a feed is the one your generator makes, not just valid XML
//
// WHY THIS EXISTS: a format check passes any well-formed feed, including the wrong one. This
// checks item count, size, link form and age. Change the numbers to your own contract.
//
// Needs no root and changes nothing. It fetches the one URL you give it.
// exit 0 = contract met, 1 = broken or not fetched, 2 = no URL given
//
// The article that explains it:
// https://dev.to/vainamoinen/976-kb-of-valid-xml-and-i-called-the-feed-healthy-e0c

// Usage: php feed-contract.php URL   (exit 1 when the feed breaks its producer's contract)
if (!isset($argv[1])) { fwrite(STDERR, "usage: php feed-contract.php URL\n"); exit(2); }
$url = $argv[1];
$body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 15]]));
if ($body === false) { echo "FAIL fetch\n"; exit(1); }

$lastModified = null;
foreach ($http_response_header as $header) {
    if (stripos($header, 'Last-Modified:') === 0) {
        $lastModified = strtotime(trim(substr($header, 14)));
    }
}
$bytes = strlen($body);
$items = substr_count($body, '<item>');
preg_match_all('#<link>([^<]*)</link>#', $body, $m);
$permalinks = preg_grep('#/announcements/\d+/#', $m[1]);
$noHtml = array_filter($permalinks, fn ($link) => !str_ends_with($link, '.html'));

$fail = [];
if ($items < 1 || $items > 20)          $fail[] = "items=$items (contract: 1-20)";
if ($bytes < 1024 || $bytes > 204800)   $fail[] = "bytes=$bytes (contract: 1 KB to 200 KB)";
if ($noHtml)                            $fail[] = count($noHtml) . " permalinks without .html";
if ($lastModified === null)             $fail[] = "no Last-Modified (not the generated file)";
elseif (time() - $lastModified > 172800) $fail[] = "Last-Modified older than 48 h (generator stopped)";

echo $fail ? 'FAIL ' . implode('; ', $fail) . "\n" : "OK items=$items bytes=$bytes\n";
exit($fail ? 1 : 0);
