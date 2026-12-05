<?php
/**
 * WHMCS Hook: per-customer product cap — a product can be limited to N services per
 * customer (e.g. a special offer that is "one per customer").
 *
 * WHAT THIS HOOK DOES
 * -------------------
 *   ShoppingCartValidateCheckout (before the order exists):
 *     for every capped product in the cart, services the customer already holds
 *     (Pending, Active or Suspended — an unpaid order counts) plus the quantity in
 *     the cart must not exceed the cap. Otherwise checkout is refused with a message
 *     naming the product and the limit, and an Activity Log line is written.
 *     A product may also set "pending_days" (ADR-0016): a Pending service older than that
 *     many days no longer counts (see THE CONFIG FILE).
 *   Guests (no account yet) hold nothing, so only the cart quantity counts.
 *   pm_ppc_at_cap() gives the same answer to other callers: the customer-to-customer
 *   transfer paths ask it before moving a capped service to a recipient, so a transfer
 *   cannot do what checkout refuses.
 *
 *   Cooldown (optional, per product, ADR-0015): "one every N days". A customer who started
 *   one of the product fewer than N days ago is refused with a message that names the date
 *   of that last one and the first day a new one can be ordered. Every provisioned service
 *   counts whatever its status today (a terminated or cancelled trial still did); a service
 *   that never got an account (status Pending, or no username) does not. Checkout only.
 *
 * THE CONFIG FILE
 * ---------------
 * JSON, readable by the web user, kept OUTSIDE the web root:
 *   {"v":1,"caps":{"<product id>":<max services per customer>},"cooldown_days":{"<product id>":<days>},
 *    "pending_days":{"<product id>":<days>}}
 * "cooldown_days" and "pending_days" are optional. A product may carry a cap, a cooldown or both. Values
 * below 1 are ignored. An empty "caps" object and no cooldown turn the hook into a no-op.
 * "pending_days" (ADR-0016): a Pending service whose order is that many days old stops counting toward the
 * cap, because an order that waited that long can no longer become what it was ordered as (a free trial
 * ends 31 days after its order date, so its product sets 31). A Pending service counts without the key.
 * Active and Suspended services always count.
 *
 * LIMITS (by design, documented rather than hidden)
 * -------------------------------------------------
 * - Only the shopping-cart checkout is checked. Orders created by staff in the admin
 *   area or through the API (AddOrder) are not, so staff can make exceptions.
 * - Two checkouts by the same customer in the same second can both pass; the second
 *   order is visible to staff and can be cancelled.
 * - It counts services per customer account, not per person; the operator's other
 *   fraud tooling covers people who open several accounts.
 * - The cooldown is not asked by the transfer paths (pm_ppc_at_cap knows the cap only).
 * - A product with "pending_days" lets a customer order again once an undelivered order is that old:
 *   waiting that long is what gets a new order through. Delivered services are unaffected.
 * - A failure in the cooldown rule is logged to error_log and skipped, so it never switches
 *   the cap rule off in the same request.
 *
 * FAILURE MODE
 * ------------
 * Missing file, bad JSON, any exception: ALLOW. A bug here must never block a paying
 * customer's order.
 *
 * Deploy to: <whmcs_root>/includes/hooks/product_per_client_cap.php
 * Configure: define PM_PRODUCT_CAP_FILE before load, or use the default below.
 *
 * Made for pulsedmedia.com
 *
 * SPDX-License-Identifier: Apache-2.0
 *
 * @copyright 2026 Magna Capax Finland Oy
 * @license   Apache-2.0
 */

declare(strict_types=1);

if (!defined('PM_PRODUCT_CAP_FILE')) {
    // A "pm-private" directory two levels above the WHMCS root, i.e. outside a typical web root.
    define('PM_PRODUCT_CAP_FILE', (defined('ROOTDIR') ? dirname(ROOTDIR, 2) : sys_get_temp_dir()) . '/pm-private/product-per-client-cap.json');
}

if (!function_exists('pm_ppc_caps')) {

    /** The config file decoded; null when missing, unreadable or not {"v":1,"caps":{...}}. */
    function pm_ppc_config(string $file = PM_PRODUCT_CAP_FILE): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) && ($data['v'] ?? null) === 1 && is_array($data['caps'] ?? null) ? $data : null;
    }

    /** [pid => n] from a decoded JSON object: keys are product ids, values whole numbers of 1 or more. */
    function pm_ppc_positive_map($raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $pid => $n) {
            if (ctype_digit((string) $pid) && (int) $pid > 0 && is_int($n) && $n >= 1) {
                $out[(int) $pid] = $n;
            }
        }
        return $out;
    }

    /** Caps from the config file as [pid => max]; [] when missing, unreadable or malformed. */
    function pm_ppc_caps(string $file = PM_PRODUCT_CAP_FILE): array
    {
        return pm_ppc_positive_map((pm_ppc_config($file) ?? [])['caps'] ?? []);
    }

    /** Cooldowns from the config file as [pid => days]; [] when none are set. */
    function pm_ppc_cooldowns(string $file = PM_PRODUCT_CAP_FILE): array
    {
        return pm_ppc_positive_map((pm_ppc_config($file) ?? [])['cooldown_days'] ?? []);
    }

    /** Pending expiry from the config file as [pid => days]; [] when none are set (ADR-0016). */
    function pm_ppc_pending_days(string $file = PM_PRODUCT_CAP_FILE): array
    {
        return pm_ppc_positive_map((pm_ppc_config($file) ?? [])['pending_days'] ?? []);
    }

    /** Quantity per product id in the cart's product lines (a line without qty is 1). */
    function pm_ppc_cart_quantities(array $products): array
    {
        $qty = [];
        foreach ($products as $line) {
            $pid = (int) (is_array($line) ? ($line['pid'] ?? 0) : 0);
            if ($pid <= 0) {
                continue;
            }
            $q = (int) ($line['qty'] ?? 1);
            $qty[$pid] = ($qty[$pid] ?? 0) + max(1, $q);
        }
        return $qty;
    }

    /**
     * Pure decision. $held(pid) = services the customer already holds; $name(pid) = product name.
     * Returns one row per product over its cap: [pid, cap, held, in_cart, name].
     */
    function pm_ppc_over_cap(array $caps, array $cartQty, callable $held, callable $name): array
    {
        $over = [];
        foreach ($cartQty as $pid => $inCart) {
            if (!isset($caps[$pid])) {
                continue;
            }
            $h = (int) $held($pid);
            if ($h + $inCart > $caps[$pid]) {
                $over[] = ['pid' => $pid, 'cap' => $caps[$pid], 'held' => $h, 'in_cart' => $inCart, 'name' => (string) $name($pid)];
            }
        }
        return $over;
    }

    /**
     * Does one service count toward the cap? Active and Suspended always do. Pending does while its order is younger than
     * $pendingDays (null: always), counted from the order date $regdate ('Y-m-d') to $today; a Pending service stops
     * counting on the day $regdate + $pendingDays. Every other status never counts. An order date that is not a real date
     * keeps a Pending service counting.
     */
    function pm_ppc_counts(string $status, string $regdate, ?int $pendingDays, string $today): bool
    {
        if ($status === 'Active' || $status === 'Suspended') {
            return true;
        }
        if ($status !== 'Pending') {
            return false;
        }
        $until = $pendingDays === null ? '' : pm_ppc_date_plus($regdate, $pendingDays);
        return $until === '' || $today < $until;
    }

    /** How many of $rows (each ['domainstatus', 'regdate']) count toward the cap: the pure core of pm_ppc_held(). */
    function pm_ppc_count_held(array $rows, ?int $pendingDays, string $today): int
    {
        $n = 0;
        foreach ($rows as $row) {
            if (is_array($row) && pm_ppc_counts((string) ($row['domainstatus'] ?? ''), (string) ($row['regdate'] ?? ''), $pendingDays, $today)) {
                $n++;
            }
        }
        return $n;
    }

    /** Services of $pid the client holds that count toward the cap (an unpaid order counts, unless "pending_days" ends it). Needs WHMCS. */
    function pm_ppc_held(int $clientId, int $pid, ?string $today = null): int
    {
        if ($clientId <= 0) {
            return 0;
        }
        $rows = [];
        foreach (\WHMCS\Database\Capsule::table('tblhosting')->where('userid', $clientId)->where('packageid', $pid)
            ->whereIn('domainstatus', ['Pending', 'Active', 'Suspended'])->get(['domainstatus', 'regdate']) as $r) {
            $rows[] = ['domainstatus' => (string) $r->domainstatus, 'regdate' => (string) $r->regdate];
        }
        return pm_ppc_count_held($rows, pm_ppc_pending_days()[$pid] ?? null, $today ?? date('Y-m-d'));
    }

    /**
     * One more service of $pid would take the client over its cap: returns ['pid', 'cap', 'held'], else null.
     * Uncapped products, a missing config and guests return null, like checkout.
     */
    function pm_ppc_at_cap(int $clientId, int $pid, ?array $caps = null, ?callable $held = null): ?array
    {
        $caps = $caps ?? pm_ppc_caps();
        if (!isset($caps[$pid])) {
            return null;
        }
        $h = $held ? (int) $held($clientId, $pid) : pm_ppc_held($clientId, $pid);
        return $h + 1 > $caps[$pid] ? ['pid' => $pid, 'cap' => $caps[$pid], 'held' => $h] : null;
    }

    /** Customer-facing message for one over-cap row; the product name is HTML-escaped. */
    function pm_ppc_message(array $row): string
    {
        $name = htmlspecialchars($row['name'] !== '' ? $row['name'] : 'This product', ENT_QUOTES, 'UTF-8');
        $msg = sprintf('%s is limited to %d per customer.', $name, $row['cap']);
        if ($row['held'] > 0) {
            $msg .= sprintf(' Your account already has %d (an unpaid order counts too).', $row['held']);
        } else {
            $msg .= sprintf(' Please reduce the quantity in your cart to %d.', $row['cap']);
        }
        return $msg;
    }

    /** $ymd plus $days days as 'Y-m-d'; '' when $ymd is not a real calendar date (WHMCS keeps 0000-00-00 for unset dates). */
    function pm_ppc_date_plus(string $ymd, int $days): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd) !== 1 || $ymd === '0000-00-00') {
            return '';
        }
        try {
            $date = new DateTimeImmutable($ymd, new DateTimeZone('UTC'));
        } catch (\Exception $e) {
            return '';
        }
        return $date->format('Y-m-d') === $ymd ? $date->modify(sprintf('%+d days', $days))->format('Y-m-d') : '';
    }

    /**
     * Pure cooldown decision. $starts = start dates ('Y-m-d') of the customer's earlier services of one product, $days = the
     * cooldown, $today = 'Y-m-d'. Returns ['last' => newest start, 'from' => first day a new one may be ordered] while $today is
     * before 'from', else null. A start date that is not a real date is ignored.
     */
    function pm_ppc_cooldown_row(array $starts, int $days, string $today): ?array
    {
        $last = '';
        foreach ($starts as $start) {
            $day = pm_ppc_date_plus((string) $start, 0);
            if ($day > $last) {
                $last = $day;
            }
        }
        $from = $last === '' ? '' : pm_ppc_date_plus($last, $days);
        return $from !== '' && $today < $from ? ['last' => $last, 'from' => $from] : null;
    }

    /** Customer-facing message for one cooldown row [name, days, last, from]; the product name is HTML-escaped. */
    function pm_ppc_cooldown_message(array $row): string
    {
        $name = htmlspecialchars($row['name'] !== '' ? $row['name'] : 'This product', ENT_QUOTES, 'UTF-8');
        $show = function (string $ymd): string {
            return (new DateTimeImmutable($ymd, new DateTimeZone('UTC')))->format('j F Y');
        };
        return sprintf('%s is limited to one per customer every %d days. Your last one started on %s; you can order a new one from %s.',
            $name, $row['days'], $show($row['last']), $show($row['from']));
    }

    /**
     * Start dates ('Y-m-d') of the client's earlier services of $pid that were really provisioned: any status but Pending, and a
     * username set (an order that never got an account, such as one staff cancelled, did not start anything). Needs WHMCS.
     */
    function pm_ppc_start_dates(int $clientId, int $pid): array
    {
        if ($clientId <= 0) {
            return [];
        }
        return \WHMCS\Database\Capsule::table('tblhosting')->where('userid', $clientId)->where('packageid', $pid)
            ->where('domainstatus', '<>', 'Pending')->where('username', '<>', '')->pluck('regdate')->all();
    }

    /**
     * Pure decision for a whole cart: one refusal per product, the cooldown's (it names the dates) winning over the cap's.
     * $held(pid) = services held now, $startDates(pid) = start dates of earlier services, $name(pid) = product name.
     * Returns rows ['pid', 'text' => customer message, 'log' => Activity Log text]. A cooldown that throws is logged and skipped.
     */
    function pm_ppc_refusals(array $caps, array $cooldowns, array $cartQty, callable $held, callable $startDates, callable $name, string $today): array
    {
        $rows = [];
        foreach (pm_ppc_over_cap($caps, $cartQty, $held, $name) as $r) {
            $rows[$r['pid']] = ['pid' => $r['pid'], 'text' => pm_ppc_message($r),
                'log' => sprintf('product %d cap %d held %d in cart %d', $r['pid'], $r['cap'], $r['held'], $r['in_cart'])];
        }
        foreach ($cooldowns as $pid => $days) {
            try {
                $hit = isset($cartQty[$pid]) ? pm_ppc_cooldown_row((array) $startDates($pid), $days, $today) : null;
                if ($hit !== null) {
                    $rows[$pid] = ['pid' => $pid, 'text' => pm_ppc_cooldown_message($hit + ['name' => (string) $name($pid), 'days' => $days]),
                        'log' => sprintf('product %d cooldown %d days last start %s from %s', $pid, $days, $hit['last'], $hit['from'])];
                }
            } catch (\Throwable $e) {
                error_log('product_per_client_cap cooldown skipped for product ' . $pid . ': ' . $e->getMessage());
            }
        }
        return array_values($rows);
    }

    if (function_exists('add_hook') && defined('ROOTDIR')) {
        add_hook('ShoppingCartValidateCheckout', 1, function ($vars) {
            try {
                $caps = pm_ppc_caps();
                $cooldowns = pm_ppc_cooldowns();
                if ($caps === [] && $cooldowns === []) {
                    return '';
                }
                $cart = class_exists('\WHMCS\Session') ? \WHMCS\Session::get('cart') : null;
                if (!is_array($cart)) {
                    $cart = $_SESSION['cart'] ?? [];
                }
                $cartQty = pm_ppc_cart_quantities(is_array($cart['products'] ?? null) ? $cart['products'] : []);
                $clientId = (int) ($vars['clientId'] ?? $vars['userid'] ?? 0);
                $held = function (int $pid) use ($clientId): int {
                    return pm_ppc_held($clientId, $pid);
                };
                $name = function (int $pid): string {
                    return (string) \WHMCS\Database\Capsule::table('tblproducts')->where('id', $pid)->value('name');
                };
                $startDates = function (int $pid) use ($clientId): array {
                    return pm_ppc_start_dates($clientId, $pid);
                };
                $rows = pm_ppc_refusals($caps, $cooldowns, $cartQty, $held, $startDates, $name, date('Y-m-d'));
                if ($rows === []) {
                    return '';
                }
                $errors = [];
                foreach ($rows as $row) {
                    logActivity(sprintf('PRODUCT-CAP checkout refused: %s, client_id=%d', $row['log'], $clientId));
                    $errors[] = $row['text'];
                }
                return $errors;
            } catch (\Throwable $e) {
                return '';
            }
        });
    }
}
