<?php
// SPDX-License-Identifier: Apache-2.0
//
// leftovers.php: files in the download folder that no torrent in rTorrent uses
//
// WHY THIS EXISTS: a torrent dropped from the list without its data leaves the files on disk,
// where nothing points at them any more.
//
// Needs no root. It only reads: it lists, and deletes or moves nothing.
//
// The article that explains it:
// https://vainamoinenpulsedmedia.substack.com/p/disk-still-full-after-delete-data

// leftovers.php: show what lies in the download folder that no torrent in rTorrent uses.
// It only reads. Usage: php leftovers.php [download folder] [rTorrent socket]
$home = getenv('HOME');
$data = realpath($argv[1] ?? "$home/data") ?: exit("no such folder\n");
$sock = $argv[2] ?? "$home/.rtorrent.socket";

$xml = '<?xml version="1.0"?><methodCall><methodName>d.multicall2</methodName><params>';
foreach (['', 'main', 'd.directory=', 'd.name=', 'd.is_multi_file='] as $p)
    $xml .= "<param><value><string>$p</string></value></param>";
$xml .= '</params></methodCall>';
$head = "CONTENT_LENGTH\0" . strlen($xml) . "\0SCGI\0" . "1\0";
$s = stream_socket_client("unix://$sock") ?: exit("cannot reach rTorrent\n");
fwrite($s, strlen($head) . ":$head,$xml");
$reply = stream_get_contents($s);

preg_match_all('~<(?:string|i4|i8)>(.*?)</(?:string|i4|i8)>|<string/>~s', $reply, $m);
$rows = array_chunk($m[1], 3);
if (strpos($reply, '</methodResponse>') === false || !$rows || count(end($rows)) !== 3)
    exit("rTorrent gave no complete list, so nothing can be judged\n");

$used = $parents = [];
foreach ($rows as [$dir, $name, $multi]) {
    $path = html_entity_decode($dir, ENT_QUOTES | ENT_XML1);
    if ($multi === '0') $path .= '/' . html_entity_decode($name, ENT_QUOTES | ENT_XML1);
    $path = realpath($path) ?: $path;
    $used[$path] = true;
    while (($path = dirname($path)) !== '/' && $path !== '.') $parents[$path] = true;
}
for ($path = $data; $path !== '/'; $path = dirname($path))
    if (isset($used[$path])) exit("a torrent uses $path itself, so what lies in it cannot be judged\n");
echo count($rows), " torrents in rTorrent. In $data, none of them uses:\n";

$look = function (string $dir) use (&$look, $used, $parents) {
    foreach (array_diff(scandir($dir), ['.', '..']) as $entry) {
        $path = "$dir/$entry";
        if (isset($used[realpath($path) ?: $path])) continue;
        if (isset($parents[$path])) $look($path);
        else passthru('du -sh -- ' . escapeshellarg($path));
    }
};
$look($data);
