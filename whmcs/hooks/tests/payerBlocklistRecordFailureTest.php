<?php
/**
 * Plain-PHP test: once payer_blocklist.php has decided to block, a failure to record it (Activity Log line, client note)
 * does not undo the block, and the failure reaches the error log (ADR-0020). A failure before a decision still allows.
 * Registers the real hooks through a fake add_hook and a fake WHMCS database; synthetic identities only.
 * Run: php whmcs/hooks/tests/payerBlocklistRecordFailureTest.php (exit 0 = pass).
 */
declare(strict_types=1);

namespace WHMCS\Database {
    class Capsule
    {
        public static function table(string $table): \FakeQuery
        {
            return new \FakeQuery($table);
        }

        public static function connection(): \FakeConnection
        {
            return new \FakeConnection();
        }
    }
}

namespace {

    /** Throws when the current case says this operation is broken. */
    function broken(string $operation): void
    {
        global $world;
        if (in_array($operation, $world['broken'], true)) {
            throw new RuntimeException("synthetic $operation failure");
        }
    }

    class FakeQuery
    {
        public function __construct(private string $table)
        {
        }

        public function where(mixed $column, mixed ...$rest): self
        {
            if ($column instanceof Closure) {
                $column($this);
            }
            return $this;
        }

        public function whereNull(string $column): self
        {
            return $this;
        }

        public function orWhere(string $column, string $operator, string $value): self
        {
            global $world;
            $world['guard'] = "$column $operator $value";
            return $this;
        }

        public function join(mixed ...$args): self
        {
            return $this;
        }

        public function orderBy(mixed ...$args): self
        {
            return $this;
        }

        public function first(array $columns): ?object
        {
            global $world;
            if ($this->table === 'tblclients') {
                broken('client lookup');
                return (object) $world['client'];
            }
            if ($this->table === 'tblhosting') {
                broken('payer lookup');
                return (object) ['subscriptionid' => ''];
            }
            return null;   // no paid invoice: the payer is unknown, so the account name and email are matched
        }

        public function update(array $values): int
        {
            global $world;
            broken('note write');
            $world['notes'][] = $values['notes'];
            return 1;
        }
    }

    class FakeConnection
    {
        public function getPdo(): self
        {
            return $this;
        }

        public function quote(string $value): string
        {
            return $value;
        }

        public function raw(string $sql): string
        {
            return $sql;
        }
    }

    function logActivity(string $message, int $clientId = 0): void
    {
        global $world;
        broken('activity log');
        $world['activity'][] = $message;
    }

    $hooks = [];
    function add_hook(string $name, int $priority, callable $fn): void
    {
        global $hooks;
        $hooks[$name] = $fn;
    }

    $base = sys_get_temp_dir() . '/pbl-record-' . getmypid();
    mkdir($base, 0700);
    define('ROOTDIR', $base);
    define('PM_PAYER_BLOCKLIST_FILE', $base . '/list.json');
    define('PM_PAYER_BLOCKLIST_LOG_DIR', $base . '/audit');

    require __DIR__ . '/../payer_blocklist.php';

    $salt = 'salt-for-tests-0123456789';
    file_put_contents(PM_PAYER_BLOCKLIST_FILE, json_encode(['v' => 1, 'salt' => $salt, 'entries' => [
        ['id' => 'E1', 'n' => pm_pbl_name_keys('Jane Example', $salt), 'e' => [pm_pbl_email_key('old@example.test', $salt)], 'p' => []],
    ]]));
    $errorLog = $base . '/php-error.log';
    ini_set('error_log', $errorLog);
    $_SESSION = ['cart' => ['products' => [['pid' => 1, 'qty' => 1]]]];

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

    // Buyers: 'group' is in the blacklist group; 'listed' matches name + email (block); 'nameOnly' matches the name (flag).
    $buyers = [
        'group' => ['groupid' => 9, 'email' => 'someone@example.test'],
        'listed' => ['groupid' => 0, 'email' => 'old@example.test'],
        'nameOnly' => ['groupid' => 0, 'email' => 'fresh@example.test'],
    ];

    /** Run one hook for one buyer with the named operations broken; returns what the hook answered and what was recorded. */
    function run(string $hook, string $buyer, array $broken): array
    {
        global $world, $hooks, $buyers, $errorLog;
        $client = $buyers[$buyer] + ['firstname' => 'Jane', 'lastname' => 'Example', 'address1' => '', 'phonenumber' => ''];
        $world = ['broken' => $broken, 'client' => $client, 'activity' => [], 'notes' => [], 'guard' => ''];
        file_put_contents($errorLog, '');
        $vars = $hook === 'PreModuleCreate'
            ? ['params' => ['serviceid' => 5, 'userid' => 7, 'clientsdetails' => $client]]
            : ['clientId' => 7];
        $answer = $hooks[$hook]($vars);
        return ['answer' => $answer, 'errors' => (string) file_get_contents($errorLog)] + $world;
    }

    $abort = ['abortcmd' => true];
    $refused = 'We are unable to process this order. Please contact support if you believe this is an error.';
    $activityFailed = 'synthetic activity log failure';
    $noteFailed = 'synthetic note write failure';

    // Recording works: same answers, same log texts, and the once-per-service guard on the note.
    $texts = [
        'group' => 'PAYER-BLOCKLIST BLOCK at provisioning: service 5, blacklist group 9',
        'listed' => 'PAYER-BLOCKLIST BLOCK at provisioning: service 5, entry E1, matched name=yes email=yes payer_id=no address=no phone=no',
    ];
    foreach ($texts as $buyer => $text) {
        $r = run('PreModuleCreate', $buyer, []);
        ok($r['answer'] === $abort, "$buyer: provisioning aborted");
        ok($r['activity'] === [$text], "$buyer: Activity Log line unchanged");
        ok(count($r['notes']) === 1 && strpos($r['notes'][0], 'PAYER-BLOCKLIST BLOCK at provisioning: service 5,') !== false, "$buyer: one note");
        ok($r['guard'] === 'notes not like %PAYER-BLOCKLIST BLOCK at provisioning: service 5,%', "$buyer: note written once per service");
        ok($r['errors'] === '', "$buyer: nothing in the error log when recording works");
    }
    $r = run('ShoppingCartValidateCheckout', 'group', []);
    ok($r['answer'] === $refused && $r['activity'] === ['PAYER-BLOCKLIST BLOCK at checkout: blacklist group 9, client_id=7'], 'group checkout refused and logged');
    $r = run('ShoppingCartValidateCheckout', 'listed', []);
    ok($r['answer'] === $refused
        && $r['activity'] === ['PAYER-BLOCKLIST BLOCK at checkout: entry E1, client_id=7, matched name=yes email=yes address=no phone=no'], 'listed checkout refused and logged');

    // A decided block survives every failure to record it, and the failure is in the error log.
    foreach (['group', 'listed'] as $buyer) {
        $r = run('PreModuleCreate', $buyer, ['activity log']);
        ok($r['answer'] === $abort, "$buyer: throwing logActivity still aborts provisioning");
        ok(count($r['notes']) === 1, "$buyer: the note is still written when logActivity throws");
        ok(strpos($r['errors'], $activityFailed) !== false, "$buyer: logActivity failure reaches the error log");
        ok(strpos($r['errors'], 'service allowed') === false, "$buyer: the error log does not claim the service was allowed");

        $r = run('PreModuleCreate', $buyer, ['note write']);
        ok($r['answer'] === $abort, "$buyer: throwing note write still aborts provisioning");
        ok(count($r['activity']) === 1, "$buyer: Activity Log line written although the note write throws");
        ok(strpos($r['errors'], $noteFailed) !== false, "$buyer: note write failure reaches the error log");

        $r = run('PreModuleCreate', $buyer, ['activity log', 'note write']);
        ok($r['answer'] === $abort, "$buyer: both recording steps throwing still aborts provisioning");
        ok(strpos($r['errors'], $activityFailed) !== false && strpos($r['errors'], $noteFailed) !== false, "$buyer: both failures reach the error log");

        $r = run('ShoppingCartValidateCheckout', $buyer, ['activity log']);
        ok($r['answer'] === $refused, "$buyer: throwing logActivity still refuses checkout");
        ok(strpos($r['errors'], $activityFailed) !== false, "$buyer: checkout logActivity failure reaches the error log");
        ok(strpos($r['errors'], 'order allowed') === false, "$buyer: the error log does not claim the order was allowed");
    }

    // A flag is not a block: a failing log line changes nothing there either.
    $r = run('PreModuleCreate', 'nameOnly', ['activity log']);
    ok($r['answer'] === [] && $r['notes'] === [], 'name only: provisioned, no note, when logActivity throws');
    ok(strpos($r['errors'], $activityFailed) !== false, 'name only: failure reaches the error log');
    $r = run('ShoppingCartValidateCheckout', 'nameOnly', ['activity log']);
    ok($r['answer'] === '', 'name only: checkout proceeds when logActivity throws');

    // A failure before there is a decision still allows.
    foreach (['group', 'listed'] as $buyer) {
        $r = run('PreModuleCreate', $buyer, ['client lookup']);
        ok($r['answer'] === [] && $r['notes'] === [], "$buyer: throwing client lookup allows provisioning");
        ok(strpos($r['errors'], 'provisioning check failed, service allowed: synthetic client lookup failure') !== false, "$buyer: provisioning lookup failure logged");
        $r = run('ShoppingCartValidateCheckout', $buyer, ['client lookup']);
        ok($r['answer'] === '', "$buyer: throwing client lookup allows checkout");
        ok(strpos($r['errors'], 'checkout check failed, order allowed: synthetic client lookup failure') !== false, "$buyer: checkout lookup failure logged");
    }
    $r = run('PreModuleCreate', 'listed', ['payer lookup']);
    ok($r['answer'] === [] && $r['notes'] === [], 'throwing payer lookup allows provisioning');
    ok(strpos($r['errors'], 'provisioning check failed, service allowed: synthetic payer lookup failure') !== false, 'payer lookup failure logged');

    foreach (glob($base . '/audit/*') ?: [] as $file) {
        unlink($file);
    }
    @rmdir($base . '/audit');
    unlink(PM_PAYER_BLOCKLIST_FILE);
    unlink($errorLog);
    rmdir($base);
    echo "payer-blocklist-record-failure: $pass passed, $fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
