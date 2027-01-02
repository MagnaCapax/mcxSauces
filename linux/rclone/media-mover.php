<?php
// SPDX-License-Identifier: Apache-2.0
//
// media-mover.php: move old files from the local media folder to a storage box
//
// WHY THIS EXISTS: keeps the fast disk under its quota while the library stays in one place.
//
// Needs no root. Without --run it only lists. With --run it MOVES files: each one is deleted
// locally after its upload succeeds, and then exists once, on the remote.
//
// The article that explains it:
// https://wiki.pulsedmedia.com/wiki/Tiered_media_storage_with_rclone_and_mergerfs

// php ~/scripts/media-mover.php [--run] [--force]   (no --run: only list what would move; --force: ignore the quota threshold)
$home = getenv('HOME'); $hot = "$home/media-local"; $dest = 'storagebox:media'; $keep = ['torrents'];
$ageDays = 14; $percent = 85; $dir = "$home/mover"; $run = in_array('--run', $argv, true);
function note($m) { global $dir; file_put_contents("$dir/mover.log", gmdate('c') . " $m\n", FILE_APPEND); echo "$m\n"; }
@mkdir($dir, 0700, true);
if (is_file("$dir/mover.log") && filesize("$dir/mover.log") > 5000000) rename("$dir/mover.log", "$dir/mover.log.1");
$lock = fopen("$dir/mover.lock", 'c'); if (!flock($lock, LOCK_EX | LOCK_NB)) { note('another run is active'); exit(0); }
// the soft quota line of `quota -s -w`; when it cannot be read nothing moves, unless --force
if (!in_array('--force', $argv, true)) {
    $q = shell_exec('quota -s -w 2>/dev/null'); $u = ['K' => 1 / 1048576, 'M' => 1 / 1024, 'G' => 1, 'T' => 1024, '' => 1 / 1048576];
    if (!preg_match('~^\s*/\S+\s+([\d.]+)([KMGT]?)\*?\s+([\d.]+)([KMGT]?)~m', (string) $q, $m)) { note('quota unreadable, nothing moved'); exit(2); }
    $used = $m[1] * $u[$m[2]]; $limit = $m[3] * $u[$m[4]];
    if ($limit <= 0 || $used < $limit * $percent / 100) { note(sprintf('%.1f GiB used of %.1f: below %d%%, nothing moved', $used, $limit, $percent)); exit(0); }
}
exec('rclone lsf ' . escapeshellarg($dest) . ' --max-depth 1 >/dev/null 2>&1', $o, $rc); if ($rc !== 0) { note('cold side unreachable, nothing moved'); exit(3); }
$list = []; $cut = time() - $ageDays * 86400;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($hot, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = substr($f->getPathname(), strlen($hot) + 1);
    if (in_array(explode('/', $rel)[0], $keep, true) || !$f->isFile() || $f->isLink()) continue;
    $s = lstat($f->getPathname());
    if ($s && $s['mtime'] < $cut && $s['nlink'] === 1) $list[] = $rel;
}
note(count($list) . ' file(s) older than ' . $ageDays . ' days with one link' . ($run ? '' : ' (dry run, add --run to move)'));
if (!$list) exit(0);
$fl = "$dir/mover.files"; file_put_contents($fl, implode("\n", $list) . "\n"); chmod($fl, 0600);
$cmd = 'rclone move ' . escapeshellarg($hot) . ' ' . escapeshellarg($dest) . ' --files-from ' . escapeshellarg($fl)
     . ' --transfers 4 --log-level INFO --log-file ' . escapeshellarg("$dir/mover.log") . ($run ? '' : ' --dry-run');
passthru($cmd, $rc); exit($rc);
