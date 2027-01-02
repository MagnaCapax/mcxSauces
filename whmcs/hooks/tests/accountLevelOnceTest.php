<?php
/**
 * Plain-PHP test for the repeat guard of account-level email templates (account_level_once.php). Stands in for
 * WHMCS: a fake add_hook keeps the callback and a fake Capsule answers from arrays, so no database is used.
 * Run: php whmcs/hooks/tests/accountLevelOnceTest.php [--hook=FILE]  (exit 0 = all pass; --hook checks a mutated copy)
 * SPDX-License-Identifier: Apache-2.0
 */

namespace WHMCS\Database {

    class Capsule
    {
        /** @var array<int,int> service id => client id */
        public static array $services = [];
        /** @var array<string,string> template name => subject */
        public static array $templates = [];
        /** @var list<string> "clientId|subject" already in the email log */
        public static array $sent = [];
        public static bool $broken = false;

        public static function table(string $name): object
        {
            if (self::$broken) {
                throw new \RuntimeException('database gone');
            }
            return new class ($name) {
                private array $where = [];

                public function __construct(private string $table)
                {
                }

                public function where(string $column, mixed ...$rest): self
                {
                    $this->where[$column] = end($rest);
                    return $this;
                }

                public function value(string $column): mixed
                {
                    if ($this->table === 'tblhosting') {
                        return Capsule::$services[$this->where['id']] ?? null;
                    }
                    return Capsule::$templates[$this->where['name']] ?? null;
                }

                public function exists(): bool
                {
                    return in_array($this->where['userid'] . '|' . $this->where['subject'], Capsule::$sent, true);
                }
            };
        }
    }
}

namespace {

    use WHMCS\Database\Capsule;

    $hookFile = __DIR__ . '/../account_level_once.php';
    foreach (array_slice($argv, 1) as $a) {
        if (strncmp($a, '--hook=', 7) === 0) {
            $hookFile = substr($a, 7);
        }
    }
    $hooks = [];
    $log = [];
    function add_hook(string $point, int $priority, callable $callback): void
    {
        global $hooks;
        $hooks[] = [$point, $callback];
    }
    function logActivity(string $message): void
    {
        global $log;
        $log[] = $message;
    }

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

    require $hookFile;
    ok($hooks === [], 'outside WHMCS (no ROOTDIR) nothing is registered');
    define('ROOTDIR', __DIR__);
    require $hookFile;
    ok(count($hooks) === 1 && $hooks[0][0] === 'EmailPreSend', 'registers one EmailPreSend hook');
    $hook = $hooks[0][1];

    Capsule::$services = [10 => 5, 11 => 5, 20 => 6, 30 => 7];
    Capsule::$templates = ['Welcome Tips' => 'Tips for your first week', 'Where To Find Help' => 'Help'];
    $send = fn (string $template, int $service): array => $hook(['messagename' => $template, 'relid' => $service]);

    ok($send('Invoice Created', 10) === [], 'a template that is not listed is left alone');
    ok($send('Welcome Tips', 10) === [], 'first copy to a client goes out');
    ok($send('Welcome Tips', 11) === ['abortsend' => true], 'second service of the same client in the same run is stopped');
    ok($send('Where To Find Help', 11) === [], 'another template to the same client goes out');
    ok($send('Welcome Tips', 20) === [], 'another client gets the template');
    Capsule::$sent = ['7|Tips for your first week'];
    ok($send('Welcome Tips', 30) === ['abortsend' => true], 'a copy already in the email log stops a new one');
    ok($send('Welcome Tips', 999) === [], 'an unknown service is left alone');
    ok($hook([]) === [], 'an empty call is left alone');
    Capsule::$broken = true;
    ok($send('Welcome Tips', 10) === [] && count($log) === 1, 'a failing lookup lets the mail out and says so in the log');

    echo "$pass passed, $fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
