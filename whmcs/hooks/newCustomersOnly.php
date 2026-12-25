<?php
/**
 * WHMCS Hook: new customers only. A product can be limited to people who have never paid us before
 * (a "new customer" special), and the rule looks at the person, not only at the account.
 *
 * WHY THIS EXISTS
 * ---------------
 * A special that is priced to win new customers is cheap for the first order and worth little if people who
 * already pay us take it with a second account. The per-customer cap (product_per_client_cap.php) counts
 * services per ACCOUNT, so a new account passes it. A person who wants the special for a second time changes
 * the account and its email at once; what rarely changes is the mailbox behind it, the street address, the
 * phone number, the name and the network the order is placed from. ADR-0017.
 *
 * WHAT THIS HOOK DOES
 * -------------------
 *   ShoppingCartValidateCheckout (before the order exists), for a cart that holds a listed product:
 *     the buyer is refused when
 *       - the account has paid before (a gateway payment, or an Active or Suspended service that costs money), or
 *       - ANOTHER paying account matches the buyer's details: the same mailbox (case, "+tag" and Gmail dots
 *         ignored), or the same name AND the same street address, or the same name AND the same phone number,
 *         or the same order IP address AND one of name, street address or phone number.
 *     An IP address alone, a name alone, an address alone or a phone number alone never refuses anyone: families,
 *     offices and VPN exits share them with strangers. An IP address that more than ten other accounts have
 *     ordered from is a shared exit and counts for nothing.
 *   The customer gets one generic message whatever matched, so the page never says which detail or which
 *   account. The Activity Log gets the reason names and the matching client ids, never an address or a name.
 *   Payment identity (the PayPal account, the card) does not exist before the payment and is not checked here;
 *   an after-sale review by staff covers it.
 *
 * WHO COUNTS AS "PAYING"
 * ----------------------
 * A client with a gateway payment row (tblaccounts: gateway set, billingnoteid 0, amountin above 0: the rule
 * of the sales report's "new customers" figure) or with an Active or Suspended service that costs money.
 * A free trial, an unpaid order and a cancelled unpaid order do not make anyone a customer.
 *
 * THE CONFIG FILE
 * ---------------
 * The per-product limits file of product_per_client_cap.php, JSON, readable by the web user, kept OUTSIDE the web root:
 *   {"v":1,"caps":{...},"new_only":{"<product id>":1, ...}}
 * Only the "new_only" member is read here; the sibling hook ignores it. A missing file or no "new_only" member makes the hook a
 * no-op (nothing is listed, nothing to protect).
 *
 * FAILURE MODE (the opposite of its siblings, on purpose)
 * ----------------------------------------------------
 * For a cart that holds a listed product, ANY error while checking (database, a missing function, bad data)
 * REFUSES the checkout with a "try again in a few minutes" message and an Activity Log line. Allowing it would
 * hand the special to anyone whenever the check breaks. Carts without a listed product are never touched, and
 * any error outside the check itself allows. A file that exists but cannot be read as JSON lists nothing, so it
 * switches the rule off: it is written by a checksummed patch and read back after every change.
 *
 * LIMITS (by design, documented rather than hidden)
 * -------------------------------------------------
 * - Only the shopping-cart checkout is checked. Orders created by staff in the admin area or through the API
 *   (AddOrder) are not, so staff can place the order of a real new customer who was refused by mistake.
 * - A person with no earlier payment, no shared mailbox and no shared detail cannot be told from a new customer.
 * - Two checkouts by one account in the same second can both pass; the per-customer cap has the same limit.
 * - A client whose only payments were later refunded still counts as a former customer (the payment row stays).
 * - Not matched: a catch-all domain where only the local part changes, an IPv6 address that rotates, a name written in
 *   one-letter Han or Hangul tokens, and a service transferred to another account after the order.
 * - A refusal tells a guest that something matches a paying account, the same fact WHMCS shows with "email already registered".
 *
 * Deploy to: <whmcs_root>/includes/hooks/newCustomersOnly.php
 * Configure: define PM_NEW_ONLY_FILE before load, or use the default below (the same file as product_per_client_cap.php).
 * Test:      php whmcs/hooks/tests/newCustomersOnlyTest.php
 *
 * Made for pulsedmedia.com
 *
 * SPDX-License-Identifier: Apache-2.0
 *
 * @copyright 2026 Magna Capax Finland Oy
 * @license   Apache-2.0
 */

declare(strict_types=1);

if (!defined('PM_NEW_ONLY_FILE')) {
    // The per-product limits file of product_per_client_cap.php, in a "pm-private" directory two levels above the WHMCS root,
    // i.e. outside a typical web root. This hook reads its "new_only" member and nothing else.
    define('PM_NEW_ONLY_FILE', (defined('ROOTDIR') ? dirname(ROOTDIR, 2) : sys_get_temp_dir()) . '/pm-private/product-per-client-cap.json');
}
if (!defined('PM_NEW_ONLY_HUB_MAX')) {
    // More accounts than this that ordered from one IP address make it a shared exit, not a person.
    define('PM_NEW_ONLY_HUB_MAX', 10);
}

if (!function_exists('pmNewOnlyPids')) {

    /** Listed product ids: the keys of the "new_only" map of the config file; [] when the file is missing, unreadable, not "v":1 or has no such map. */
    function pmNewOnlyPids(string $file = PM_NEW_ONLY_FILE): array
    {
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data) || ($data['v'] ?? null) !== 1 || !is_array($data['new_only'] ?? null)) {
            return [];
        }
        $out = [];
        foreach ($data['new_only'] as $pid => $on) {
            if (ctype_digit((string) $pid) && (int) $pid > 0 && $on === 1) {
                $out[(int) $pid] = (int) $pid;
            }
        }
        return array_values($out);
    }

    /** Lowercase letters only, accents stripped, tokens of 2+ letters, at most 8 (names come from a form). */
    function pmNewOnlyTokens(string $text): array
    {
        $s = mb_substr($text, 0, 256, 'UTF-8');
        if (class_exists('Normalizer')) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_D);
            if (is_string($n)) {
                $s = preg_replace('/\p{Mn}+/u', '', $n) ?? $s;
            }
        }
        $s = preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower($s, 'UTF-8')) ?? '';
        $out = [];
        foreach (preg_split('/\s+/', trim($s)) ?: [] as $t) {
            if (mb_strlen($t, 'UTF-8') >= 2) {
                $out[$t] = true;
            }
        }
        return array_slice(array_keys($out), 0, 8);
    }

    /** Unordered pairs of name tokens ("anna|virtanen"); a one-token name has none (too common to match on). */
    function pmNewOnlyNamePairs(string $first, string $last): array
    {
        $tokens = pmNewOnlyTokens($first . ' ' . $last);
        sort($tokens, SORT_STRING);
        $pairs = [];
        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $pairs[] = $tokens[$i] . '|' . $tokens[$j];
            }
        }
        return $pairs;
    }

    /** The mailbox: lowercase, "+tag" dropped, and for Gmail the dots dropped and googlemail.com read as gmail.com. */
    function pmNewOnlyEmailKey(string $email): string
    {
        $e = strtolower(trim($email));
        $at = strrpos($e, '@');
        if ($at === false || $at === 0) {
            return '';
        }
        $local = substr($e, 0, $at);
        $domain = substr($e, $at + 1);
        $local = explode('+', $local, 2)[0];
        if ($domain === 'googlemail.com' || $domain === 'gmail.com') {
            $domain = 'gmail.com';
            $local = str_replace('.', '', $local);
        }
        return $local === '' || $domain === '' ? '' : $local . '@' . $domain;
    }

    /** Street line: accents stripped, letters and digits only, single spaces; under 6 characters gives no key. */
    function pmNewOnlyAddressKey(string $address): string
    {
        $s = mb_substr($address, 0, 256, 'UTF-8');
        if (class_exists('Normalizer')) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_D);
            if (is_string($n)) {
                $s = preg_replace('/\p{Mn}+/u', '', $n) ?? $s;
            }
        }
        $s = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($s, 'UTF-8')) ?? '');
        return mb_strlen($s, 'UTF-8') < 6 ? '' : $s;
    }

    /** Phone number: the last 8 digits, so "+358 40 123 4567" and "0401234567" agree; under 8 digits gives no key. */
    function pmNewOnlyPhoneKey(string $phone): string
    {
        $d = preg_replace('/\D+/', '', substr($phone, 0, 64)) ?? '';
        return strlen($d) < 8 ? '' : substr($d, -8);
    }

    /** The keys of one person from a client row or a checkout form (firstname, lastname, email, address1, phonenumber). */
    function pmNewOnlyIdentity(array $row): array
    {
        return [
            'email' => pmNewOnlyEmailKey((string) ($row['email'] ?? '')),
            'pairs' => pmNewOnlyNamePairs((string) ($row['firstname'] ?? ''), (string) ($row['lastname'] ?? '')),
            'address' => pmNewOnlyAddressKey((string) ($row['address1'] ?? '')),
            'phone' => pmNewOnlyPhoneKey((string) ($row['phonenumber'] ?? '')),
        ];
    }

    /** Why $other is the same person as $buyer (both from pmNewOnlyIdentity): reason names, [] when it is not. */
    function pmNewOnlyReasons(array $buyer, array $other, bool $sameIp): array
    {
        $name = $buyer['pairs'] !== [] && array_intersect($buyer['pairs'], $other['pairs']) !== [];
        $address = $buyer['address'] !== '' && $buyer['address'] === $other['address'];
        $phone = $buyer['phone'] !== '' && $buyer['phone'] === $other['phone'];
        $reasons = [];
        if ($buyer['email'] !== '' && $buyer['email'] === $other['email']) {
            $reasons[] = 'email';
        }
        if ($name && $address) {
            $reasons[] = 'name+address';
        }
        if ($name && $phone) {
            $reasons[] = 'name+phone';
        }
        if ($sameIp && ($name || $address || $phone)) {
            $reasons[] = 'ip+identity';
        }
        return $reasons;
    }

    /**
     * Pure decision over the paying accounts. $paying = rows ['id', 'firstname', 'lastname', 'email', 'address1',
     * 'phonenumber'], $ipHolders = ids of the accounts that ordered from the buyer's IP address (the buyer's own excluded).
     * Returns [client id => reason names] for every matching account; [] when none matches.
     */
    function pmNewOnlyMatches(array $buyer, array $paying, array $ipHolders): array
    {
        $shared = count(array_unique($ipHolders)) > PM_NEW_ONLY_HUB_MAX;
        $holders = $shared ? [] : array_flip(array_map('intval', $ipHolders));
        $hits = [];
        foreach ($paying as $row) {
            $reasons = pmNewOnlyReasons($buyer, pmNewOnlyIdentity($row), isset($holders[(int) $row['id']]));
            if ($reasons !== []) {
                $hits[(int) $row['id']] = $reasons;
            }
        }
        return $hits;
    }

    /** Customer message for one product; the name is HTML-escaped. $failed = the check itself broke. */
    function pmNewOnlyMessage(string $productName, bool $failed): string
    {
        $name = htmlspecialchars($productName !== '' ? $productName : 'This product', ENT_QUOTES, 'UTF-8');
        if ($failed) {
            return sprintf('%s is an offer for new customers and we could not check just now whether you are one. Please try again in a few minutes.', $name);
        }
        return sprintf('%s is an offer for new customers only: people who have not paid Pulsed Media before. Your details match an existing customer,'
            . ' so this offer cannot be ordered with them. If you are a new customer and think this is a mistake, please contact support;'
            . ' the regular products stay available.', $name);
    }

    /**
     * Pure decision for a whole cart. $cartQty = [pid => quantity]. The providers read the world: $hasPaid(clientId): bool,
     * $buyerRow(clientId): row of the logged-in client, $paying(clientId): rows of the other paying accounts, $ipHolders(clientId): ids,
     * $name(pid): product name. Returns rows ['pid', 'text' => customer message, 'log' => Activity Log text], none for a cart
     * without a listed product. An exception from a provider refuses (fail closed).
     */
    function pmNewOnlyRefusals(array $pids, array $cartQty, int $clientId, array $form, callable $hasPaid, callable $buyerRow,
        callable $paying, callable $ipHolders, callable $name): array
    {
        $listed = [];
        foreach (array_keys($cartQty) as $pid) {
            if (in_array($pid, $pids, true)) {
                $listed[] = $pid;
            }
        }
        if ($listed === []) {
            return [];
        }
        $text = null;
        $log = '';
        try {
            if ($clientId > 0 && $hasPaid($clientId)) {
                $text = false;
                $log = 'account has paid before';
            } else {
                $buyer = pmNewOnlyIdentity($clientId > 0 ? (array) $buyerRow($clientId) : $form);
                $hits = pmNewOnlyMatches($buyer, (array) $paying($clientId), (array) $ipHolders($clientId));
                if ($hits !== []) {
                    $text = false;
                    $parts = [];
                    foreach (array_slice($hits, 0, 3, true) as $id => $reasons) {
                        $parts[] = $id . ' (' . implode(',', $reasons) . ')';
                    }
                    $log = 'matches paying client ' . implode('; ', $parts);
                }
            }
        } catch (\Throwable $e) {
            $text = true;
            $log = 'check failed, refused: ' . get_class($e);
            error_log('newCustomersOnly check failed: ' . $e->getMessage());
        }
        if ($text === null) {
            return [];
        }
        $rows = [];
        foreach ($listed as $pid) {
            try {
                $productName = (string) $name($pid);
            } catch (\Throwable $e) {
                $productName = '';   // the message still goes out, with its generic product wording
            }
            $rows[] = ['pid' => $pid, 'text' => pmNewOnlyMessage($productName, $text === true),
                'log' => sprintf('product %d %s', $pid, $log)];
        }
        return $rows;
    }

    /** Needs WHMCS. True when the client has a gateway payment or an Active or Suspended service that costs money. */
    function pmNewOnlyHasPaid(int $clientId): bool
    {
        $db = '\WHMCS\Database\Capsule';
        return $db::table('tblaccounts')->where('userid', $clientId)->where('gateway', '<>', '')->where('billingnoteid', 0)
                ->where('amountin', '>', 0)->exists()
            || $db::table('tblhosting')->where('userid', $clientId)->whereIn('domainstatus', ['Active', 'Suspended'])
                ->where('amount', '>', 0)->exists();
    }

    /** Needs WHMCS. The paying accounts other than $exceptId, with the columns pmNewOnlyIdentity reads. */
    function pmNewOnlyPayingClients(int $exceptId): array
    {
        $db = '\WHMCS\Database\Capsule';
        $rows = [];
        $query = $db::table('tblclients')->where('id', '<>', $exceptId)->where(function ($w) {
            $w->whereIn('id', function ($q) {
                $q->select('userid')->from('tblaccounts')->where('gateway', '<>', '')->where('billingnoteid', 0)
                    ->where('amountin', '>', 0)->where('userid', '>', 0);
            })->orWhereIn('id', function ($q) {
                $q->select('userid')->from('tblhosting')->whereIn('domainstatus', ['Active', 'Suspended'])->where('amount', '>', 0);
            });
        });
        foreach ($query->get(['id', 'firstname', 'lastname', 'email', 'address1', 'phonenumber']) as $r) {
            $rows[] = (array) $r;
        }
        return $rows;
    }

    /** Needs WHMCS. The checkout fields of a logged-in client, from the client row. */
    function pmNewOnlyClientRow(int $clientId): array
    {
        $r = \WHMCS\Database\Capsule::table('tblclients')->where('id', $clientId)->first(['firstname', 'lastname', 'email', 'address1', 'phonenumber']);
        if ($r === null) {
            throw new \RuntimeException('client row missing');
        }
        return (array) $r;
    }

    /** Needs WHMCS. Ids of the accounts (the buyer's own excluded) that placed an order from this IP address. */
    function pmNewOnlyIpHolders(int $clientId, string $ip): array
    {
        if ($ip === '') {
            return [];
        }
        $ids = \WHMCS\Database\Capsule::table('tblorders')->where('ipaddress', $ip)->where('userid', '>', 0)->distinct()->pluck('userid')->all();
        $out = [];
        foreach ($ids as $id) {
            if ((int) $id !== $clientId) {
                $out[] = (int) $id;
            }
        }
        return $out;
    }

    if (function_exists('add_hook') && defined('ROOTDIR')) {
        add_hook('ShoppingCartValidateCheckout', 1, function ($vars) {
            $pids = [];
            try {
                $pids = pmNewOnlyPids();
                if ($pids === []) {
                    return '';
                }
                $cart = class_exists('\WHMCS\Session') ? \WHMCS\Session::get('cart') : null;
                if (!is_array($cart)) {
                    $cart = $_SESSION['cart'] ?? [];
                }
                $cartQty = [];
                foreach (is_array($cart['products'] ?? null) ? $cart['products'] : [] as $line) {
                    $pid = (int) (is_array($line) ? ($line['pid'] ?? 0) : 0);
                    if ($pid > 0) {
                        $cartQty[$pid] = ($cartQty[$pid] ?? 0) + max(1, (int) ($line['qty'] ?? 1));
                    }
                }
            } catch (\Throwable $e) {
                return '';   // outside the check: allow, as the sibling hooks do
            }
            $clientId = (int) ($vars['clientId'] ?? $vars['userid'] ?? 0);
            $ip = '';
            try {
                $ip = class_exists('\WHMCS\Utility\Environment\CurrentRequest') ? (string) \WHMCS\Utility\Environment\CurrentRequest::getIP()
                    : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            } catch (\Throwable $e) {
                $ip = '';   // no IP: the IP rule has nothing to match, the other rules still run
            }
            $rows = pmNewOnlyRefusals($pids, $cartQty, $clientId, is_array($vars) ? $vars : [],
                function (int $id): bool {
                    return pmNewOnlyHasPaid($id);
                },
                function (int $id): array {
                    return pmNewOnlyClientRow($id);
                },
                function (int $id): array {
                    return pmNewOnlyPayingClients($id);
                },
                function (int $id) use ($ip): array {
                    return pmNewOnlyIpHolders($id, $ip);
                },
                function (int $pid): string {
                    return (string) \WHMCS\Database\Capsule::table('tblproducts')->where('id', $pid)->value('name');
                });
            $errors = [];
            foreach ($rows as $row) {
                try {
                    logActivity(sprintf('NEW-ONLY checkout refused: %s, client_id=%d', $row['log'], $clientId));
                } catch (\Throwable $e) {
                    error_log('newCustomersOnly: Activity Log write failed: ' . $e->getMessage());   // the refusal still stands
                }
                $errors[] = $row['text'];
            }
            return $errors === [] ? '' : $errors;
        });
    }
}
