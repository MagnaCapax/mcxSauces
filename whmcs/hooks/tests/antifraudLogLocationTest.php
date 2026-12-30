<?php
/**
 * Plain-PHP test: where the antifraud checkout hook writes its audit log. It builds a fake WHMCS tree (the document root is
 * a symlink to the real directory, as on a production billing host), copies the hook into includes/hooks/, runs its
 * ShoppingCartValidateCheckout handler in a child process per scenario, and looks at what landed on disk.
 * Run: php whmcs/hooks/tests/antifraudLogLocationTest.php [path to a hook file]   (exit 0 = pass)
 * A hook file given as the argument is the one under test, so an older copy shows the test failing.
 */
declare(strict_types=1);

if (($argv[1] ?? '') === 'child') {
    [, , $base, $hookFile, $dirArg] = $argv;
    define('ROOTDIR', $base . '/billing/www/clients');
    $_SERVER['DOCUMENT_ROOT'] = $base . '/billing/www';
    if ($dirArg !== '-default') {
        define('PM_ANTIFRAUD_LOG_DIR', $dirArg === '-empty' ? '' : $dirArg);
    }
    ini_set('error_log', $base . '/php-error.log');
    $hooks = [];
    function add_hook(string $name, int $priority, callable $fn): void
    {
        global $hooks;
        $hooks[$name] = $fn;
    }
    require $hookFile;
    $result = $hooks['ShoppingCartValidateCheckout'](['city' => 'Lyon', 'country' => 'FR', 'email' => 'a@example.org']);
    exit($result === '' ? 0 : 3);
}

/** Every regular file under $dir as relative paths, sorted; [] when $dir is missing. */
function filesUnder(string $dir): array
{
    $found = [];
    if (!is_dir($dir)) {
        return $found;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $found[] = substr($f->getPathname(), strlen($dir) + 1);
        }
    }
    sort($found);
    return $found;
}

$base = sys_get_temp_dir() . '/afLoc' . bin2hex(random_bytes(6));
mkdir($base, 0700);
mkdir($base . '/billing/wwwReal/clients/includes/hooks', 0700, true);
mkdir($base . '/billing/wwwReal/clients/log', 0700, true);
mkdir($base . '/billing/wwwReal-private', 0700, true);
mkdir($base . '/outside', 0700);
symlink($base . '/billing/wwwReal', $base . '/billing/www');
symlink($base . '/billing/wwwReal/clients/log', $base . '/outside/linkIntoDocroot');
$hookUnderTest = $argv[1] ?? __DIR__ . '/../antifraud_fakercity_checkout.php';
$hook = $base . '/billing/wwwReal/clients/includes/hooks/antifraud_fakercity_checkout.php';
copy($hookUnderTest, $hook);

$pass = 0;
$fail = 0;
function ok(bool $cond, string $name): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL: $name\n";
    }
}

$run = function (string $dirArg) use ($base, $hook): int {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' child ' . escapeshellarg($base) . ' '
        . escapeshellarg($hook) . ' ' . escapeshellarg($dirArg) . ' 2>&1', $out, $rc);
    return $rc;
};
$logsAt = fn (string $dir): array => filesUnder($dir);
$today = gmdate('Ymd') . '.jsonl';
$docroot = $base . '/billing/wwwReal';
$rowsIn = fn (string $dir): int => count(array_filter(file($dir . '/' . $today) ?: [], 'strlen'));

// 1. No setting: the row lands in pm-private beside the web root, nothing under the web root.
ok($run('-default') === 0, 'default: handler returns the pass result');
ok($rowsIn($base . '/billing/pm-private/antifraud-checkout') === 1, 'default: one row in pm-private/antifraud-checkout');
ok(filesUnder($docroot . '/clients/log') === [], 'default: nothing written under the web root');
$row = json_decode(trim((string) file_get_contents($base . '/billing/pm-private/antifraud-checkout/' . $today)), true);
ok(is_array($row) && ($row['action'] ?? '') === 'pass', 'default: the row is the audit record (action pass)');

// 2. A directory outside every served root works, even when it does not exist yet.
ok($run($base . '/outside/newDir/deeper') === 0 && $rowsIn($base . '/outside/newDir/deeper') === 1, 'outside and not yet created: one row written');

// 3. A directory sharing a name prefix with the document root, not inside it, is allowed.
ok($run($base . '/billing/wwwReal-private/af') === 0 && $rowsIn($base . '/billing/wwwReal-private/af') === 1, 'sibling directory wwwReal-private: one row written');

// 4. Directories that resolve inside the web root are refused: no file, no directory, and the reason in the error log.
$refused = [
    'direct, existing parent'     => $docroot . '/clients/log/antifraud-checkout',
    'through the www symlink'     => $base . '/billing/www/clients/log/antifraud-checkout',
    'through a link from outside' => $base . '/outside/linkIntoDocroot/antifraud-checkout',
    'dot-dot back into the root'  => $base . '/outside/../billing/wwwReal/clients/log/antifraud-checkout',
    'dot-dot in the missing part' => $base . '/outside/missing/../../billing/wwwReal/clients/log/antifraud-checkout',
    'document root, not WHMCS'    => $base . '/billing/www/otherSite/logs',
];
foreach ($refused as $label => $dir) {
    @unlink($base . '/php-error.log');
    $rc = $run($dir);
    ok($rc === 0, "refused ($label): the handler still returns the pass result");
    ok(filesUnder($docroot) === [] || filesUnder($docroot) === ['clients/includes/hooks/antifraud_fakercity_checkout.php'],
        "refused ($label): no log file under the web root");
    ok(!is_dir($docroot . '/clients/log/antifraud-checkout') && !is_dir($docroot . '/otherSite'), "refused ($label): no directory created");
    ok(strpos((string) @file_get_contents($base . '/php-error.log'), 'inside the web root') !== false, "refused ($label): reason in the PHP error log");
}

// 5. An empty setting switches logging off: no row anywhere new.
$before = filesUnder($base);
ok($run('-empty') === 0 && filesUnder($base) === $before, 'empty setting: handler passes, nothing written');

echo $pass . ' passed, ' . $fail . " failed\n";
exit($fail === 0 ? 0 : 1);
