<?php
/**
 * Plain-PHP test for feed-contract.php: a run that checked nothing must not look like a pass.
 * Run: php linux/web/tests/feedContractTest.php [--script=FILE]  (exit 0 = all pass; --script checks a copy)
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

$script = __DIR__ . '/../feed-contract.php';
foreach (array_slice($argv, 1) as $a) {
    if (strncmp($a, '--script=', 9) === 0) {
        $script = substr($a, 9);
    }
}
$fail = 0;
foreach (['no URL given' => ['', 2], 'an address that does not answer' => [' http://127.0.0.1:1/none', 1]] as $name => [$args, $want]) {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . $args . ' 2>/dev/null', $out, $rc);
    if ($rc !== $want) {
        $fail++;
        echo "FAIL: $name: exit $rc, expected $want\n";
    }
}
echo $fail === 0 ? "all passed\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
