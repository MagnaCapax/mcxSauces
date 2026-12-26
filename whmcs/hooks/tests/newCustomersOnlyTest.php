<?php
/**
 * Plain-PHP test for the new-customers-only checkout rule (newCustomersOnly.php, ADR-0017). Loads the hook outside
 * WHMCS, so nothing registers and no database is used: the providers that read the database are replaced by fixtures.
 * Run: php whmcs/hooks/tests/newCustomersOnlyTest.php [--hook=FILE]  (exit 0 = all pass; --hook checks a mutated copy)
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

$hookFile = __DIR__ . '/../newCustomersOnly.php';
foreach (array_slice($argv, 1) as $a) {
    if (strncmp($a, '--hook=', 7) === 0) {
        $hookFile = substr($a, 7);
    }
}
require $hookFile;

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

// Config file (the per-product limits file): missing, unreadable JSON, wrong version, no new_only member, wrong shapes.
$dir = sys_get_temp_dir() . '/nco-test-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
$cfg = $dir . '/product-per-client-cap.json';
ok(pmNewOnlyPids($cfg) === [], 'missing config lists nothing');
file_put_contents($cfg, '{not json');
ok(pmNewOnlyPids($cfg) === [], 'bad JSON lists nothing');
file_put_contents($cfg, '{"v":2,"new_only":{"422":1}}');
ok(pmNewOnlyPids($cfg) === [], 'wrong version lists nothing');
file_put_contents($cfg, '{"v":1,"caps":{"354":1},"cooldown_days":{"297":90}}');
ok(pmNewOnlyPids($cfg) === [], 'a file with caps and no new_only member lists nothing');
file_put_contents($cfg, '{"v":1,"new_only":[422]}');
ok(pmNewOnlyPids($cfg) === [], 'a list where the map belongs does not list pid 422 (a list is read as keys 0, which are not product ids)');
file_put_contents($cfg, '{"v":1,"caps":{"354":1},"new_only":{"422":1,"423":0,"x":1,"0":1,"-5":1,"500":1,"501":"1"}}');
ok(pmNewOnlyPids($cfg) === [422, 500], 'only positive whole product ids switched on with 1, once each');
file_put_contents($cfg, '{"v":1,"caps":{"354":1},"new_only":{}}');
ok(pmNewOnlyPids($cfg) === [], 'an empty new_only map lists nothing');
unlink($cfg);
rmdir($dir);

// The two mail domains the rule knows by name; fixtures are built from them with synthetic local parts.
$gm = 'gmail.com';
$gmo = 'googlemail.com';

// Mailbox key: case, +tag, Gmail dots and googlemail are one mailbox; other domains keep their dots.
ok(pmNewOnlyEmailKey('Anna.Virtanen+shop@' . strtoupper($gm)) === 'annavirtanen@' . $gm, 'gmail: case, dots and +tag dropped');
ok(pmNewOnlyEmailKey('anna.virtanen@' . $gmo) === 'annavirtanen@' . $gm, 'googlemail is gmail');
ok(pmNewOnlyEmailKey('anna.virtanen@example.test') === 'anna.virtanen@example.test', 'other domains keep their dots');
ok(pmNewOnlyEmailKey('anna+x@example.test') === 'anna@example.test', 'other domains: +tag dropped');
ok(pmNewOnlyEmailKey('  ANNA@Example.Test ') === 'anna@example.test', 'trimmed and lowercased');
ok(pmNewOnlyEmailKey('+tag@example.test') === '', 'empty local part after the tag gives no key');
ok(pmNewOnlyEmailKey('no-at-sign') === '' && pmNewOnlyEmailKey('') === '', 'no mailbox gives no key');
ok(pmNewOnlyEmailKey('anna@example.test') !== pmNewOnlyEmailKey('anne@example.test'), 'different mailboxes differ');

// Phone, address, name keys.
ok(pmNewOnlyPhoneKey('+358 40 123 4567') === pmNewOnlyPhoneKey('040-123-4567'), 'phone: country code and trunk zero do not matter');
ok(pmNewOnlyPhoneKey('12345') === '', 'phone under 8 digits gives no key');
ok(pmNewOnlyAddressKey('Mannerheimintie 12 A 5') === pmNewOnlyAddressKey('mannerheimintie  12, a 5'), 'address: case and punctuation do not matter');
ok(pmNewOnlyAddressKey('Åkerlund 14') === pmNewOnlyAddressKey('akerlund 14'), 'address: accents stripped');
ok(pmNewOnlyAddressKey('Elm 1') === '', 'address under 6 characters gives no key');
ok(pmNewOnlyNamePairs('Anna Maria', 'Virtanen') === ['anna|maria', 'anna|virtanen', 'maria|virtanen'], 'name: unordered sorted pairs');
ok(pmNewOnlyNamePairs('Virtanen', 'Anna') === ['anna|virtanen'], 'name: order does not matter');
ok(pmNewOnlyNamePairs('Anna', '') === [], 'a one-token name has no pair');
ok(pmNewOnlyNamePairs('J.', 'Smith') === [], 'an initial is dropped, so no pair');

// Parity with the payer blocklist hook (payer_blocklist.php) for the keys both files build: the same inputs give a key in
// one exactly when they give a key in the other, and two inputs agree in one exactly when they agree in the other.
require __DIR__ . '/../payer_blocklist.php';
$saltP = 'salt-for-tests-0123456789';
foreach ([['+358 40 123 4567', '04-0123 4567'], ['12345', '12345'], ['+60.12 345 6789', '012-345 6789'], ['0401234567', '0409999999']] as [$a, $b]) {
    ok((pmNewOnlyPhoneKey($a) === '') === (pm_pbl_phone_key($a, $saltP) === ''), "phone parity (has key): $a");
    ok((pmNewOnlyPhoneKey($a) === pmNewOnlyPhoneKey($b)) === (pm_pbl_phone_key($a, $saltP) === pm_pbl_phone_key($b, $saltP)), "phone parity (agreement): $a / $b");
}
foreach ([['Mannerheimintie 12 A 5', 'mannerheimintie  12, a 5'], ['Elm 1', 'Elm 1'], ['Åkerlund 14', 'akerlund 14'], ['Main Street 5', 'Main Street 6']] as [$a, $b]) {
    ok((pmNewOnlyAddressKey($a) === '') === (pm_pbl_address_key($a, $saltP) === ''), "address parity (has key): $a");
    ok((pmNewOnlyAddressKey($a) === pmNewOnlyAddressKey($b)) === (pm_pbl_address_key($a, $saltP) === pm_pbl_address_key($b, $saltP)), "address parity (agreement): $a / $b");
}
foreach ([['Anna Maria', 'Virtanen'], ['Anna', ''], ['J.', 'Smith'], ['Zoë', 'Müller-Lehtonen']] as [$a, $b]) {
    ok(count(pmNewOnlyNamePairs($a, $b)) === count(pm_pbl_name_keys($a . ' ' . $b, $saltP)), "name parity (pair count): $a $b");
}

// The reason matrix: each rule alone, and the lone details that must NOT refuse.
$row = ['firstname' => 'Anna', 'lastname' => 'Virtanen', 'email' => 'anna.virtanen@' . $gm, 'address1' => 'Mannerheimintie 12', 'phonenumber' => '+358401234567'];
$stranger = ['firstname' => 'Pekka', 'lastname' => 'Korhonen', 'email' => 'pekka@example.test', 'address1' => 'Aleksanterinkatu 3', 'phonenumber' => '+358509998877'];
$other = pmNewOnlyIdentity($row);
$with = static function (array $change) use ($stranger): array {
    return pmNewOnlyIdentity(array_replace($stranger, $change));
};
ok(pmNewOnlyReasons($with(['email' => 'AnnaVirtanen+deal@' . $gmo]), $other, false) === ['email'], 'same mailbox alone refuses');
ok(pmNewOnlyReasons($with(['firstname' => 'Anna', 'lastname' => 'Virtanen', 'address1' => 'MANNERHEIMINTIE 12']), $other, false) === ['name+address'], 'name + address refuses');
ok(pmNewOnlyReasons($with(['firstname' => 'Virtanen', 'lastname' => 'Anna', 'phonenumber' => '0401234567']), $other, false) === ['name+phone'], 'name + phone refuses');
ok(pmNewOnlyReasons($with(['firstname' => 'Anna', 'lastname' => 'Virtanen']), $other, true) === ['ip+identity'], 'same IP + name refuses');
ok(pmNewOnlyReasons($with(['address1' => 'Mannerheimintie 12']), $other, true) === ['ip+identity'], 'same IP + address refuses');
ok(pmNewOnlyReasons($with(['phonenumber' => '0401234567']), $other, true) === ['ip+identity'], 'same IP + phone refuses');
ok(pmNewOnlyReasons($with([]), $other, true) === [], 'same IP alone never refuses');
ok(pmNewOnlyReasons($with(['firstname' => 'Anna', 'lastname' => 'Virtanen']), $other, false) === [], 'same name alone never refuses');
ok(pmNewOnlyReasons($with(['address1' => 'Mannerheimintie 12']), $other, false) === [], 'same address alone never refuses');
ok(pmNewOnlyReasons($with(['phonenumber' => '0401234567']), $other, false) === [], 'same phone alone never refuses');
ok(pmNewOnlyReasons($with(['address1' => 'Mannerheimintie 12', 'phonenumber' => '0401234567']), $other, false) === [], 'address + phone without a name or IP does not refuse');
ok(pmNewOnlyReasons($with([]), $other, false) === [], 'a stranger matches nothing');
ok(pmNewOnlyReasons(pmNewOnlyIdentity([]), pmNewOnlyIdentity([]), true) === [], 'two empty identities never match, even on one IP');

// Matches over many accounts, with the shared-exit rule.
$paying = [
    ['id' => 11] + $row,
    ['id' => 12] + $stranger,
    ['id' => 13, 'firstname' => 'Liisa', 'lastname' => 'Nieminen', 'email' => 'liisa@example.test', 'address1' => 'Hameentie 5', 'phonenumber' => ''],
];
$buyerIp = pmNewOnlyIdentity(['firstname' => 'Liisa', 'lastname' => 'Nieminen', 'email' => 'new@example.test', 'address1' => '', 'phonenumber' => '']);
ok(pmNewOnlyMatches($buyerIp, $paying, [13]) === [13 => ['ip+identity']], 'one holder of the IP with the same name: matched');
ok(pmNewOnlyMatches($buyerIp, $paying, [99]) === [], 'the IP held by an account that is not the one with the name: no match');
ok(pmNewOnlyMatches($buyerIp, $paying, []) === [], 'no IP holders: no match');
$crowd = array_merge([13], range(100, 109));
ok(count($crowd) === 11 && pmNewOnlyMatches($buyerIp, $paying, $crowd) === [], 'an IP 11 accounts ordered from is a shared exit: no match');
$ten = array_merge([13], range(100, 108));
ok(count($ten) === 10 && pmNewOnlyMatches($buyerIp, $paying, $ten) === [13 => ['ip+identity']], 'an IP 10 accounts ordered from still counts');
ok(pmNewOnlyMatches(pmNewOnlyIdentity($row), $paying, []) === [11 => ['email', 'name+address', 'name+phone']], 'a full copy of an account matches it on every rule only');

// The whole-cart decision with provider fixtures.
$calls = ['paid' => 0, 'row' => 0, 'paying' => 0, 'ip' => 0];
$mk = static function (bool $isNew, array $payingRows, array $holders, ?\Throwable $boom = null) use (&$calls): array {
    return [
        static function (int $id) use ($isNew, &$calls): bool { $calls['paid']++; return $isNew; },
        static function (int $id) use (&$calls): array { $calls['row']++; return ['firstname' => 'Liisa', 'lastname' => 'Nieminen', 'email' => 'new@example.test', 'address1' => '', 'phonenumber' => '']; },
        static function (int $id) use ($payingRows, $boom, &$calls): array { $calls['paying']++; if ($boom) { throw $boom; } return $payingRows; },
        static function (int $id) use ($holders, &$calls): array { $calls['ip']++; return $holders; },
        static function (int $pid): string { return 'New <Year> Box'; },
    ];
};
$run = static function (array $pids, array $cart, int $client, array $form, array $p) {
    return pmNewOnlyRefusals($pids, $cart, $client, $form, $p[0], $p[1], $p[2], $p[3], $p[4]);
};
$guestForm = ['firstname' => 'Liisa', 'lastname' => 'Nieminen', 'email' => 'liisa+x@example.test', 'address1' => '', 'phonenumber' => ''];

$r = $run([422], [354 => 1], 0, $guestForm, $mk(true, $paying, [13]));
ok($r === [] && $calls === ['paid' => 0, 'row' => 0, 'paying' => 0, 'ip' => 0], 'a cart without a listed product is never checked');
$r = $run([422], [422 => 1], 7, [], $mk(false, $paying, []));
ok(count($r) === 1 && $r[0]['pid'] === 422 && strpos($r[0]['log'], 'account registered more than 30 days ago') !== false, 'a logged-in client registered more than 30 days ago is refused');
ok(strpos($r[0]['text'], 'registered within the last 30 days') !== false && strpos($r[0]['text'], 'Your account is older') !== false, 'the age refusal says what a new customer is and that the account is older');
ok(strpos($r[0]['text'], 'new customers only') !== false && strpos($r[0]['text'], 'New &lt;Year&gt; Box') === 0, 'the message names the product, HTML-escaped');
ok(strpos($r[0]['text'], 'client') === false || strpos($r[0]['text'], 'existing customer') !== false, 'the message does not name a matching account');
$r = $run([422], [422 => 1], 7, [], $mk(true, $paying, [13]));
ok(count($r) === 1 && strpos($r[0]['log'], 'matches paying client 13 (ip+identity)') !== false, 'a new logged-in client who matches another paying account is refused');
ok(strpos($r[0]['text'], 'Your details match an existing customer') !== false && strpos($r[0]['text'], 'Your account is older') === false, 'the match refusal keeps its own message');
$r = $run([422], [422 => 1], 7, [], $mk(true, $paying, []));
ok($r === [], 'a new logged-in client with no match is allowed, whether or not it has paid already (several listed products, one of each)');
$r = $run([422], [422 => 1], 7, [], $mk(false, $paying, [13]));
ok(count($r) === 1 && strpos($r[0]['log'], 'registered more than 30 days ago') !== false && strpos($r[0]['log'], 'matches') === false, 'an old account is refused on its age first');
$r = $run([422], [422 => 1], 0, $guestForm, $mk(false, $paying, [13]));
ok(count($r) === 1 && strpos($r[0]['log'], 'matches paying client 13') !== false, 'a guest at checkout is judged by the form fields (the age rule has no account to read)');
$r = $run([422], [422 => 1], 0, ['firstname' => 'Zed', 'lastname' => 'Quill', 'email' => 'zed@example.test', 'address1' => 'Somewhere Road 9', 'phonenumber' => '0412345678'], $mk(true, $paying, [13]));
ok($r === [], 'a guest with nothing in common is allowed');
$r = $run([422], [422 => 1], 0, $guestForm, $mk(true, $paying, [], new \RuntimeException('database gone')));
ok(count($r) === 1 && strpos($r[0]['text'], 'try again in a few minutes') !== false && strpos($r[0]['log'], 'check failed, refused: RuntimeException') !== false, 'a failing check refuses (fail closed)');
$r = $run([422, 423], [422 => 1, 354 => 1, 423 => 1], 0, ['firstname' => 'Zed', 'lastname' => 'Quill', 'email' => 'zed@example.test'], $mk(true, [], []));
ok($r === [], 'two listed products, nothing wrong: both pass');
$r = $run([422, 423], [422 => 1, 354 => 1, 423 => 1], 7, [], $mk(false, [], []));
ok(count($r) === 2 && $r[0]['pid'] === 422 && $r[1]['pid'] === 423, 'two listed products in one cart get one refusal each');

// The new-customer definition: registered within the last 30 days (ADR-0018). Dates are fixed, so the test never depends on today.
$now = strtotime('2026-12-26 12:00:00 UTC');
ok(PM_NEW_ONLY_DAYS === 30, 'the window is 30 days');
ok(pmNewOnlyRegisteredRecently('2026-12-26', $now) === true, 'registered today is new');
ok(pmNewOnlyRegisteredRecently('2026-12-26 04:41:00', $now) === true, 'a date with a time is read by its day');
ok(pmNewOnlyRegisteredRecently('2026-11-26', $now) === true, 'registered exactly 30 days ago is still new');
ok(pmNewOnlyRegisteredRecently('2026-11-25', $now) === false, 'registered 31 days ago is not new');
ok(pmNewOnlyRegisteredRecently('2026-05-25', $now) === false, 'a client from May is not new');
ok(pmNewOnlyRegisteredRecently('2026-12-27', $now) === true, 'tomorrow (clock skew) still counts');
ok(pmNewOnlyRegisteredRecently('2026-12-28', $now) === false, 'two days ahead is bad data, not new');
ok(pmNewOnlyRegisteredRecently('2099-01-01', $now) === false, 'a far-future date is bad data, not new');
ok(pmNewOnlyRegisteredRecently('0000-00-00', $now) === false && pmNewOnlyRegisteredRecently('', $now) === false && pmNewOnlyRegisteredRecently('last week', $now) === false, 'zero, empty and unreadable dates are not new');
ok(pmNewOnlyRegisteredRecently('2026-12-2', $now) === false, 'a short date is not read');
ok(pmNewOnlyRegisteredRecently('2027-01-25', strtotime('2027-02-24 00:00:00 UTC')) === true && pmNewOnlyRegisteredRecently('2027-01-24', strtotime('2027-02-24 00:00:00 UTC')) === false, 'the window crosses a month and year edge the same way');

// The transfer door: a listed product goes only to a new customer; an unlisted one goes anywhere.
ok(pmNewOnlyTransferRefusal(422, '2026-05-25', [422, 423], $now) === 'target_not_new', 'a listed product to an old account is refused');
ok(pmNewOnlyTransferRefusal(422, '2026-12-25', [422, 423], $now) === '', 'a listed product to a new account is allowed');
ok(pmNewOnlyTransferRefusal(354, '2026-05-25', [422, 423], $now) === '', 'an unlisted product to an old account is allowed');
ok(pmNewOnlyTransferRefusal(422, '', [422], $now) === 'target_not_new' && pmNewOnlyTransferRefusal(422, '0000-00-00', [422], $now) === 'target_not_new', 'a target that cannot be dated is refused for a listed product');
ok(pmNewOnlyTransferRefusal(422, '2026-05-25', [], $now) === '', 'an empty list lists nothing, so nothing is refused');
$dirT = sys_get_temp_dir() . '/nco-test-' . bin2hex(random_bytes(4));
mkdir($dirT, 0700);
$cfgT = $dirT . '/product-per-client-cap.json';
file_put_contents($cfgT, '{"v":1,"new_only":{"422":1}}');
ok(pmNewOnlyTransferRefusal(422, '2026-05-25', pmNewOnlyPids($cfgT), $now) === 'target_not_new', 'the list read from the config file drives the same answer');
unlink($cfgT);
rmdir($dirT);
ok(strpos(pmNewOnlyTransferMessage(), 'registered within the last 30 days') !== false && strpos(pmNewOnlyTransferMessage(), 'client') === false, 'the transfer message names no account');

// Loading the hook outside WHMCS registers nothing and defines no hook function.
ok(!function_exists('add_hook'), 'no add_hook in this process: the file only defines functions');

echo "newCustomersOnlyTest: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
