# ADR-0015: A product can be ordered once every N days per customer (cooldown at checkout)

## Metadata
- Author: Väinämöinen
- Date: 2026-12-05
- Status: Accepted

## Context
`product_per_client_cap.php` limits a product to N services per customer (ADR-0003), counting what the customer holds now
(Pending, Active, Suspended). That fits a limited special that is bought once. It does not fit a free trial: a trial ends
after 30 days and the service is terminated, so the customer holds none and can order the next one at once. Accounts can
chain trials this way, each ordered soon after the previous one ended. The rule for the trial is "one every two or three
months", with a clear error message at checkout.

## Options Considered
- **Count terminated and cancelled services too, forever ("one ever").** Simple, but a customer who tried the trial a year
  ago and comes back could never try it again. Not what was asked. Rejected.
- **A second hook file for the cooldown.** One concern per file, but it would read the same config, count the same
  services and show a second message next to the cap's for the same product. Rejected.
- **A per-product object in `caps`** (`{"297":{"max":1,"cooldown_days":90}}`). It changes the shape every other reader of the
  file parses (the transfer paths and the launch checks read `caps` as whole numbers). Rejected.
- **A separate optional key `cooldown_days` next to `caps`** (chosen). Old readers ignore it, old files keep working.

## Decision
- The config file may carry `"cooldown_days":{"<product id>":<days>}` next to `caps`. A product may have a cap, a cooldown or
  both; values below 1 are ignored. The file stays `{"v":1,...}`.
- At checkout, a product in the cart with a cooldown is refused when the customer started a service of it fewer than N days
  ago. The start is the service's registration date. A service counts if it was provisioned (any status but Pending, and a
  username set), so a trial that is terminated or cancelled still counts, and an order that never got an account does not.
- The message names the product, N, the date of the last one and the first day a new one can be ordered. When both the cap
  and the cooldown refuse the same product, the customer sees the cooldown message only (it carries the dates).
- The decision is the pure function `pm_ppc_refusals()` (cap and cooldown for a whole cart, no database); the hook gathers
  the inputs and writes one Activity Log line per refusal in the existing `PRODUCT-CAP checkout refused` form.
- The cooldown rule is isolated: if reading the start dates fails, the failure goes to `error_log` and the cap rule still
  applies. The overall failure mode is unchanged (a missing config or an exception allows the order).
- Transfers keep asking the cap only (`pm_ppc_at_cap()`); the cooldown is for new orders.

## Consequences
- A customer can start one trial per N days, and always sees when the next one is possible.
- It is still per account: a second account is not caught (ADR-0003's other tooling covers that). Staff and API orders are
  still not checked.
- A trial that was provisioned and then cancelled by staff because of a fault of ours still starts the cooldown. Staff can
  place such an order in the admin area, which is not checked.
- Tests: `php whmcs/hooks/tests/blacklist-and-cap-test.php` (no database): no earlier trial, an active trial, a terminated
  trial 30 days ago, one 100 days ago, the 89 and 90 day edges, other capped products unchanged, config parsing, and a
  failing cooldown that leaves the cap in place.

## References
- ADR-0003 (the cap, the shared transfer answer).
