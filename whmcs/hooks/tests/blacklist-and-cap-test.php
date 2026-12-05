<?php
/**
 * Plain-PHP test for the blacklist-group checkout rule (payer_blocklist.php, pm_pbl_group_blocks) and the shared
 * per-customer cap answer (product_per_client_cap.php, pm_ppc_at_cap). Loads both hooks outside WHMCS, so nothing
 * registers and no database is used. Run: php whmcs/hooks/tests/blacklist-and-cap-test.php (exit 0 = all pass).
 */
declare(strict_types=1);

require __DIR__ . '/../payer_blocklist.php';
require __DIR__ . '/../product_per_client_cap.php';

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

$newProduct = ['products' => [['pid' => 374, 'qty' => 1]]];
$newAddon = ['addons' => [['id' => 5]]];
$renewalOnly = ['renewals' => [12345 => 'Monthly']];

// pm_pbl_group_blocks: only the blacklist group, only new purchases.
ok(PM_BLACKLIST_GROUP_ID === 9, 'blacklist group id is 9, as in autoclose_blacklisted_tickets.php');
ok(pm_pbl_group_blocks(9, $newProduct), 'blacklisted client buying a product: refused');
ok(pm_pbl_group_blocks(9, $newAddon), 'blacklisted client buying an addon: refused');
ok(!pm_pbl_group_blocks(9, $renewalOnly), 'blacklisted client renewing only: allowed');
ok(!pm_pbl_group_blocks(9, []), 'blacklisted client with an empty cart: allowed');
ok(!pm_pbl_group_blocks(0, $newProduct), 'client in no group: allowed');
ok(!pm_pbl_group_blocks(3, $newProduct), 'client in another group: allowed');
ok(!pm_pbl_group_blocks(9, ['products' => []]), 'empty product list counts as nothing new');

// pm_pbl_provision_group_blocks: a new service of a blacklisted client is not provisioned (PreModuleCreate).
ok(pm_pbl_provision_group_blocks(9), 'blacklisted client, new service: provisioning aborted');
ok(!pm_pbl_provision_group_blocks(0), 'client in no group: provisioned');
ok(!pm_pbl_provision_group_blocks(3), 'client in another group: provisioned');
$note = pm_pbl_group_provision_note(40213, '23/10/2026');
ok(strpos($note, 'PAYER-BLOCKLIST BLOCK at provisioning: service 40213,') === 0, 'note starts with the once-per-service marker');
ok(strpos($note, 'PAYER-BLOCKLIST BLOCK at provisioning: service 4021,') === false, 'marker of another service id does not match');
ok(strpos($note, 'return the payment') === false, 'group note gives no refund instruction');
ok(strpos($note, '-payer_blocklist 23/10/2026') !== false, 'note carries the PM signature and date');

// pm_pbl_name_tokens: a one-letter Han surname is a name part (ADR-0005); a Latin initial is not. Synthetic names.
ok(pm_pbl_name_tokens('王 小明') === ['王', '小明'], 'Han: one-letter surname kept with the given name');
ok(count(pm_pbl_name_keys('李 明', 'salt-for-tests-0123456789')) === 1, 'Han: one-letter surname and given name make one pair key');
ok(pm_pbl_name_keys('王', 'salt-for-tests-0123456789') === [], 'Han: a lone surname makes no key');
ok(count(pm_pbl_name_tokens('김 민준')) === 2, 'Hangul: one-syllable surname kept');
ok(pm_pbl_name_tokens('J. R. Tolkien') === ['tolkien'], 'Latin initials still dropped');
ok(pm_pbl_name_keys('小明 王', 'salt-for-tests-0123456789') === pm_pbl_name_keys('王 小明', 'salt-for-tests-0123456789'), 'Han: word order does not change keys');

// pm_pbl_match: name + address or name + phone blocks; one identifier alone only flags (ADR-0008). Synthetic data.
$salt = 'salt-for-tests-0123456789';
$list = ['v' => 1, 'salt' => $salt, 'entries' => [
    ['id' => 'E1', 'n' => pm_pbl_name_keys('Jane Example', $salt), 'e' => [pm_pbl_email_key('old@example.test', $salt)], 'p' => [],
        'a' => [pm_pbl_address_key('12 Sample Street', $salt)], 't' => [pm_pbl_phone_key('+99.1234 5678', $salt)]],
    ['id' => 'E2', 'n' => pm_pbl_name_keys('Paul Legacy', $salt), 'e' => [pm_pbl_email_key('legacy@example.test', $salt)], 'p' => []],
]];
$m = pm_pbl_match($list, 'Jane Example', 'fresh@example.test', '', '', '+99 1234-5678');
ok($m['decision'] === 'block' && $m['entry'] === 'E1' && $m['phone'] && !$m['email'], 'name + phone, fresh email: block');
ok(pm_pbl_match($list, 'Jane Example', 'fresh@example.test', '', '', '0012345678')['decision'] === 'block', 'phone typed with another prefix: same key, block');
$m = pm_pbl_match($list, 'Example Jane', 'fresh@example.test', '', '12, Sample  STREET', '');
ok($m['decision'] === 'block' && $m['address'] && !$m['phone'], 'name + address (case, comma, spacing differ): block');
ok(pm_pbl_match($list, 'Jane Example', 'old@example.test', '')['decision'] === 'block', 'name + email still blocks (4-argument call unchanged)');
$m = pm_pbl_match($list, 'Jane Example', 'fresh@example.test', '', '1 Other Road', '+99 8765 4321');
ok($m['decision'] === 'flag' && $m['name'] && !$m['address'] && !$m['phone'], 'name only: flag');
ok(pm_pbl_match($list, 'Other Person', 'fresh@example.test', '', '', '+99 1234 5678')['decision'] === 'flag', 'phone only: flag');
ok(pm_pbl_match($list, 'Other Person', 'fresh@example.test', '', '12 Sample Street', '')['decision'] === 'flag', 'address only: flag');
ok(pm_pbl_match($list, 'Other Person', 'fresh@example.test', '', '1 Other Road', '+99 8765 4321')['decision'] === 'none', 'no hit: pass');
$m = pm_pbl_match($list, 'Paul Legacy', 'x@example.test', '', '5 Unrelated Lane', '+99 5555 0000');
ok($m['decision'] === 'flag' && $m['entry'] === 'E2', 'entry without a/t lists: name only flags');
ok(pm_pbl_phone_key('1234567', $salt) === '' && pm_pbl_phone_key('', $salt) === '', 'under 8 digits: no phone key');
ok(pm_pbl_address_key('No 1', $salt) === '' && pm_pbl_address_key('', $salt) === '', 'under 6 characters: no address key');
ok(pm_pbl_match_any($list, ['Nobody Here', 'Jane Example'], 'fresh@example.test', '', '', '12345678')['decision'] === 'block', 'match_any passes address and phone on');

// pm_ppc_at_cap: same arithmetic as checkout, one more service on top of what is held.
$caps = [374 => 1, 375 => 2];
$held = function (int $n): callable {
    return function (int $cid, int $pid) use ($n): int {
        return $n;
    };
};
ok(pm_ppc_at_cap(20, 374, $caps, $held(1)) === ['pid' => 374, 'cap' => 1, 'held' => 1], 'holds 1 of a cap-1 product: at cap');
ok(pm_ppc_at_cap(20, 374, $caps, $held(0)) === null, 'holds none: room for one');
ok(pm_ppc_at_cap(20, 375, $caps, $held(1)) === null, 'holds 1 of a cap-2 product: room for one');
ok(pm_ppc_at_cap(20, 375, $caps, $held(2)) !== null, 'holds 2 of a cap-2 product: at cap');
ok(pm_ppc_at_cap(20, 999, $caps, $held(5)) === null, 'uncapped product: never at cap');
ok(pm_ppc_at_cap(20, 374, [], $held(5)) === null, 'no caps configured: nothing capped');
ok(pm_ppc_caps('/nonexistent/product-per-client-cap.json') === [], 'missing config file reads as no caps');
ok(pm_ppc_cooldowns('/nonexistent/product-per-client-cap.json') === [], 'missing config file reads as no cooldowns');

// Config: "cooldown_days" is optional, the old file form keeps working, bad entries are dropped (ADR-0015).
$cfg = tempnam(sys_get_temp_dir(), 'ppc-cfg-');
file_put_contents($cfg, '{"v":1,"caps":{"374":1,"297":1},"cooldown_days":{"297":90,"5":0,"x":3,"6":"9"}}');
ok(pm_ppc_caps($cfg) === [374 => 1, 297 => 1], 'caps read as before next to a cooldown_days key');
ok(pm_ppc_cooldowns($cfg) === [297 => 90], 'cooldown_days: only whole numbers of 1 or more for a product id');
file_put_contents($cfg, '{"v":1,"caps":{"374":1}}');
ok(pm_ppc_cooldowns($cfg) === [] && pm_ppc_caps($cfg) === [374 => 1], 'old config without cooldown_days: no cooldowns, caps unchanged');
file_put_contents($cfg, '{"v":2,"caps":{"374":1},"cooldown_days":{"297":90}}');
ok(pm_ppc_cooldowns($cfg) === [] && pm_ppc_caps($cfg) === [], 'unknown config version: nothing enabled');
unlink($cfg);

// Cooldown: the free trial (297, cap 1, 90 days) against 374 (cap 1 only). Today is 2026-12-05; the dates are counted by hand.
$caps = [297 => 1, 374 => 1];
$cool = [297 => 90];
$trial = 'Free Seedbox Trial 30days';
$names = function (int $pid) use ($trial): string {
    return $pid === 297 ? $trial : 'Special ' . $pid;
};
$none = function (int $pid): int {
    return 0;
};
$holdsOne = function (int $pid): int {
    return 1;
};
$starts = function (array $dates): callable {
    return function (int $pid) use ($dates): array {
        return $dates;
    };
};
$cart297 = [297 => 1];
$today = '2026-12-05';
$run = function (array $cart, callable $held, array $dates) use ($caps, $cool, $names, $starts, $today): array {
    return pm_ppc_refusals($caps, $cool, $cart, $held, $starts($dates), $names, $today);
};

ok($run($cart297, $none, []) === [], 'no earlier trial: allowed');
$r = $run($cart297, $holdsOne, ['2026-11-20']);
ok(count($r) === 1 && $r[0]['text'] === 'Free Seedbox Trial 30days is limited to one per customer every 90 days. Your last one started on 20 November 2026; you can order a new one from 18 February 2027.',
    'active trial started 15 days ago: refused, with the last date and the date from which a new one is possible');
$r = $run($cart297, $none, ['2026-11-05']);
ok(count($r) === 1 && $r[0]['text'] === 'Free Seedbox Trial 30days is limited to one per customer every 90 days. Your last one started on 5 November 2026; you can order a new one from 3 February 2027.',
    'terminated trial from 30 days ago: refused with both dates');
ok($run($cart297, $none, ['2026-08-27']) === [], 'terminated trial from 100 days ago: allowed');
ok($run($cart297, $none, ['2026-09-06']) === [], 'a trial from exactly 90 days ago: allowed (from = today)');
$r = $run($cart297, $none, ['2026-09-07']);
ok(count($r) === 1 && strpos($r[0]['text'], 'you can order a new one from 6 December 2026.') !== false, 'a trial from 89 days ago: refused until tomorrow');
$r = $run($cart297, $none, ['2025-01-10', '2026-11-05', '2026-03-01']);
ok(count($r) === 1 && strpos($r[0]['text'], 'started on 5 November 2026') !== false, 'several earlier trials: the newest one sets the date');
$r = $run($cart297, $holdsOne, ['2026-08-27']);
ok(count($r) === 1 && $r[0]['text'] === 'Free Seedbox Trial 30days is limited to 1 per customer. Your account already has 1 (an unpaid order counts too).',
    'an active trial older than the cooldown: the cap message, not the dates');
ok($run($cart297, $none, ['0000-00-00', 'garbage', '2026-02-30', '']) === [], 'start dates that are not real dates are ignored');
$r = $run([297 => 2], $none, []);
ok(count($r) === 1 && strpos($r[0]['text'], 'Please reduce the quantity in your cart to 1.') !== false, 'quantity 2 with no history: the cap message');
$r = $run([297 => 2], $none, ['2026-11-05']);
ok(count($r) === 1 && strpos($r[0]['text'], 'every 90 days') !== false, 'quantity 2 inside the cooldown: one message, the cooldown one');

// Other capped products are unchanged, and a cooldown only touches its own product.
$r = $run([374 => 1], $holdsOne, ['2026-11-20']);
ok(count($r) === 1 && $r[0]['text'] === 'Special 374 is limited to 1 per customer. Your account already has 1 (an unpaid order counts too).'
    && $r[0]['log'] === 'product 374 cap 1 held 1 in cart 1', 'capped product without a cooldown: the old message and the old log line');
ok($run([374 => 1], $none, ['2026-11-20']) === [], 'another product is not held back by the trial history');
ok($run([999 => 1], $holdsOne, ['2026-11-20']) === [], 'an uncapped product is never refused');
$r = $run([297 => 1, 374 => 1], $holdsOne, ['2026-11-20']);
ok(count($r) === 2 && $r[0]['pid'] === 297 && $r[1]['pid'] === 374 && strpos($r[0]['text'], 'every 90 days') !== false
    && strpos($r[1]['text'], 'Special 374 is limited to 1 per customer.') === 0, 'a cart with both: one refusal per product, each with its own message');
ok(pm_ppc_refusals([], $cool, $cart297, $none, $starts(['2026-11-20']), $names, $today) !== [], 'a cooldown works without a cap entry');
ok(pm_ppc_refusals($caps, [], $cart297, $none, $starts(['2026-11-20']), $names, $today) === [], 'no cooldown configured: history is not asked about');
$r = $run($cart297, $none, ['2026-11-20']);
ok($r[0]['log'] === 'product 297 cooldown 90 days last start 2026-11-20 from 2027-02-18', 'cooldown log line names the dates');

// A cooldown that fails never switches the cap off: the cap row is kept, the failure goes to error_log.
$boom = function (int $pid): array {
    throw new RuntimeException('synthetic start date read failure');
};
$prevLog = ini_set('error_log', '/dev/null');
$r = pm_ppc_refusals($caps, $cool, [297 => 1, 374 => 1], $holdsOne, $boom, $names, $today);
ini_set('error_log', (string) $prevLog);
ok(count($r) === 2 && strpos($r[1]['text'], 'Your account already has 1') !== false, 'start date read fails: both cap refusals stay');
ok(pm_ppc_date_plus('2026-12-05', 90) === '2027-03-05' && pm_ppc_date_plus('2026-02-30', 1) === '', 'date_plus: a real date moves, an impossible one is empty');
ok(pm_ppc_cooldown_message(['name' => '<b>x</b>', 'days' => 2, 'last' => '2026-12-04', 'from' => '2026-12-06']) === '&lt;b&gt;x&lt;/b&gt; is limited to one per customer every 2 days. Your last one started on 4 December 2026; you can order a new one from 6 December 2026.',
    'the product name is HTML-escaped in the cooldown message');

// Pending expiry (ADR-0016): "pending_days" lets an undelivered order stop counting toward the cap once it is that old.
$dir = sys_get_temp_dir() . '/ppc-pending-' . getmypid();
@mkdir($dir, 0700);
$cfgFile = $dir . '/c.json';
file_put_contents($cfgFile, '{"v":1,"caps":{"297":1},"pending_days":{"297":31,"5":0,"x":3,"7":"2","8":-1,"9":1.5,"11":2}}');
ok(pm_ppc_pending_days($cfgFile) === [297 => 31, 11 => 2], 'pending_days: whole numbers of 1 or more are kept, bad entries ignored');
file_put_contents($cfgFile, '{"v":1,"caps":{"297":1}}');
ok(pm_ppc_pending_days($cfgFile) === [], 'pending_days: absent key means no expiry');
ok(pm_ppc_pending_days($dir . '/none.json') === [] && pm_ppc_caps($cfgFile) === [297 => 1], 'pending_days: missing file means none; caps parse as before');
file_put_contents($cfgFile, '{"v":1,"caps":{"297":1},"pending_days":"31"}');
ok(pm_ppc_pending_days($cfgFile) === [], 'pending_days: a value that is not an object means none');
@unlink($cfgFile);
@rmdir($dir);

$t = '2026-12-05';
ok(pm_ppc_counts('Active', '2020-01-01', 31, $t) && pm_ppc_counts('Suspended', '2020-01-01', 31, $t), 'an Active or Suspended service counts however old');
ok(!pm_ppc_counts('Terminated', $t, 31, $t) && !pm_ppc_counts('Cancelled', $t, null, $t) && !pm_ppc_counts('Fraud', $t, 31, $t) && !pm_ppc_counts('', $t, 31, $t),
    'Terminated, Cancelled, Fraud and unknown statuses never count');
ok(pm_ppc_counts('Pending', '2026-12-05', 31, $t) && pm_ppc_counts('Pending', '2026-11-06', 31, $t), 'a Pending order from today and one from 29 days ago count');
ok(pm_ppc_counts('Pending', '2026-11-05', 31, $t), 'a Pending order from 30 days ago still counts');
ok(!pm_ppc_counts('Pending', '2026-11-04', 31, $t), 'a Pending order from 31 days ago stops counting that day');
ok(!pm_ppc_counts('Pending', '2026-04-09', 31, $t), 'a Pending order from 240 days ago does not count');
ok(pm_ppc_counts('Pending', '2026-04-09', null, $t), 'a product without pending_days counts a Pending order however old');
ok(pm_ppc_counts('Pending', '0000-00-00', 31, $t) && pm_ppc_counts('Pending', 'garbage', 31, $t) && pm_ppc_counts('Pending', '', 31, $t),
    'a Pending order with no real date keeps counting');
ok(pm_ppc_counts('Pending', '2026-12-31', 31, $t), 'a Pending order dated in the future counts');

// The count a customer is held to. The 2026-12-03/04 farming case: three Pending orders from the last two days and seven Active ones.
$farm = array_merge(array_fill(0, 3, ['domainstatus' => 'Pending', 'regdate' => '2026-12-04']), array_fill(0, 7, ['domainstatus' => 'Active', 'regdate' => '2026-12-03']));
ok(pm_ppc_count_held($farm, 31, $t) === 10 && pm_ppc_count_held($farm, null, $t) === 10, 'young Pending and Active orders: all ten count with or without pending_days');
$stale = [['domainstatus' => 'Pending', 'regdate' => '2026-04-09'], ['domainstatus' => 'Pending', 'regdate' => '2026-07-06']];
ok(pm_ppc_count_held($stale, 31, $t) === 0 && pm_ppc_count_held($stale, null, $t) === 2, 'two stale Pending orders: none count with pending_days, both without');
ok(pm_ppc_count_held(array_merge($stale, [['domainstatus' => 'Active', 'regdate' => '2026-12-01']]), 31, $t) === 1, 'stale Pending next to a live trial: only the live one counts');
ok(pm_ppc_count_held(array_merge($stale, [['domainstatus' => 'Pending', 'regdate' => '2026-12-01']]), 31, $t) === 1, 'stale Pending next to a young one: only the young one counts');
ok(pm_ppc_count_held([], 31, $t) === 0 && pm_ppc_count_held(['junk', ['domainstatus' => 'Terminated', 'regdate' => $t]], 31, $t) === 0, 'no rows, junk rows and ended services: zero');

// The cap's decision on those counts: a customer whose only held service is a stale order may order again, one with a young one may not.
$heldFrom = function (array $rows) use ($t): callable {
    return function (int $pid) use ($rows, $t): int {
        return pm_ppc_count_held($rows, 31, $t);
    };
};
ok($run($cart297, $heldFrom($stale), []) === [], 'only stale Pending orders held: a new trial is allowed');
$r = $run($cart297, $heldFrom([['domainstatus' => 'Pending', 'regdate' => '2026-12-01']]), []);
ok(count($r) === 1 && strpos($r[0]['text'], 'Your account already has 1') !== false, 'a young Pending order held: a new trial is refused');
ok(count($run($cart297, $heldFrom($farm), [])) === 1, 'the farming case: still refused');
ok(count($run($cart297, $heldFrom($stale), ['2026-11-20'])) === 1, 'stale Pending orders do not lift the cooldown of a trial started 15 days ago');
$at = pm_ppc_at_cap(77, 297, [297 => 1], function (int $c, int $p) use ($stale, $t): int {
    return pm_ppc_count_held($stale, 31, $t);
});
ok($at === null, 'transfer path: a recipient with only stale Pending orders is not at the cap');

echo "blacklist-and-cap: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
