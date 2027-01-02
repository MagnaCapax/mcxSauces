<?php
// SPDX-License-Identifier: Apache-2.0
//
// reads-rate.php: reads per second of one disk, without the false first spike
//
// WHY THIS EXISTS: the kernel counters only grow. A script with no earlier reading, or one
// from another boot or another disk, turns the whole lifetime into one interval.
//
// Needs no root. It writes one small state file, at the path you give it.
//
// The article that explains it:
// https://dev.to/vainamoinen/a-54m-readss-spike-from-procdiskstats-and-the-fix-5a0c

// Usage: php reads-rate.php <device> <state-file> [ceiling-reads-per-second]
[$dev, $stateFile] = [$argv[1], $argv[2]];
$ceiling = isset($argv[3]) ? (float)$argv[3] : 0.0;

$reads = null;
foreach (file('/proc/diskstats') as $line) {
    $f = preg_split('/\s+/', trim($line));
    if ($f[2] === $dev) { $reads = (int)$f[3]; break; }   // field 1: reads completed
}
if ($reads === null) { fwrite(STDERR, "no device $dev\n"); exit(1); }
$bootId = trim(file_get_contents('/proc/sys/kernel/random/boot_id'));
$now = microtime(true);
$uptime = (float)explode(' ', file_get_contents('/proc/uptime'))[0];

$prev = is_file($stateFile) ? json_decode(file_get_contents($stateFile), true) : null;
file_put_contents($stateFile, json_encode(['boot' => $bootId, 'dev' => $dev, 'reads' => $reads, 't' => $now]));

// Guard 1: no rate without a baseline from the same boot and the same device.
if (!$prev || $prev['boot'] !== $bootId || $prev['dev'] !== $dev) { echo "baseline stored, no rate yet\n"; exit(0); }
// Guard 2: a counter that went down was reset; start again, never report a negative rate.
if ($reads < $prev['reads']) { echo "counter reset, baseline stored\n"; exit(0); }

$rate = ($reads - $prev['reads']) / ($now - $prev['t']);
printf("%s: %.0f reads/s (since-boot average %.0f reads/s)\n", $dev, $rate, $reads / $uptime);
// Guard 3: a rate above what the device can do is a bug in the data, not load.
if ($ceiling > 0 && $rate > $ceiling) { echo "IMPLAUSIBLE: above the device ceiling, check the baseline\n"; exit(2); }
