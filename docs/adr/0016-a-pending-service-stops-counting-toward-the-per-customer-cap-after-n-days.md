# ADR-0016: A Pending service stops counting toward the per-customer cap after N days

## Metadata
- Author: Väinämöinen
- Date: 2026-12-05
- Status: Accepted

## Context
`product_per_client_cap.php` counts the services a customer holds in status Pending, Active or Suspended (ADR-0003), so an
unpaid order counts: for a paid special that is right, the order may still be paid and delivered. A free trial is different.
It is ordered at no charge and provisioned on order; when no server has room at that moment the order stays Pending with no
account, and nothing pays it later. The trial product ends a service 31 days after its order date (its own auto-terminate
setting), so an order that is still Pending after 31 days can no longer become a usable trial. Such orders pile up as dead
records, and each one made the cap refuse the customer's next trial with "an unpaid order counts too", although the customer
had nothing and nothing was owed.

## Options Considered
- **Cancel the dead orders.** It changes the billing records of every affected customer one by one, cannot be undone, and
  fixes only the orders that exist now: the next order that finds no room becomes the next dead record. It needs a cancel
  path for orders with no invoice, which the existing stale-order cleanup (invoiced, unpaid orders) is not. A cleanup is
  still allowed next to this decision; it is not what the cap needs.
- **Never count Pending for the trial.** A customer could place any number of orders while no server has room, and all of
  them would be delivered as room appears. Rejected: it reopens the stacking the cap exists to stop.
- **Count a Pending service only while the customer has no later delivered one.** Needs a second query and still refuses a
  customer whose only order is old and undelivered. Rejected.
- **A separate optional key `pending_days` next to `caps` and `cooldown_days`** (chosen). Old readers ignore it, old files
  keep working, and a product that does not set it behaves as before.

## Decision
- The config file may carry `"pending_days":{"<product id>":<days>}`. Values below 1 are ignored; the file stays `{"v":1,...}`.
- For a product with the key, a Pending service counts toward the cap while its order is younger than N days: it stops counting
  on the day order date + N. Active and Suspended services always count; Terminated, Cancelled and the other statuses never do.
  Without the key a Pending service counts however old it is.
- An order date that is not a real date keeps a Pending service counting (the stricter side).
- The decision is two pure functions, `pm_ppc_counts()` (one service) and `pm_ppc_count_held()` (a customer's rows);
  `pm_ppc_held()` reads the customer's rows for the product and asks them, so checkout and the transfer paths
  (`pm_ppc_at_cap()`) give the same answer.
- The free trial sets 31, the number of days after which its service is ended. The cooldown (ADR-0015) is unchanged: it already
  ignores Pending services.

## Consequences
- A customer whose only held service is an undelivered order older than N days can order again; one whose order is younger,
  or who holds a delivered or suspended trial, is still refused. A customer who orders many trials at once, while none can be
  placed, is refused for as long as those orders are young.
- Waiting N days is a way through for someone who farms trials one undelivered order at a time. Every such order needs a moment
  when no server has room, an old order that is delivered later is ended by the product's own auto-terminate setting, and the
  cooldown counts every delivered trial. The cost is accepted.
- The cart message for a young Pending order still says an unpaid order counts too; its wording is unchanged.
- If the product's auto-terminate days change, `pending_days` in the config file is changed with it.
- Tests: `php whmcs/hooks/tests/blacklist-and-cap-test.php` (no database): the config key, each status, the day an order
  stops counting (30 and 31 days), an unreadable date, a product without the key, the multi-order case that was refused
  before (still refused), and the transfer answer.

## References
- ADR-0003 (the cap, the shared transfer answer), ADR-0015 (the cooldown).
