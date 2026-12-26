# ADR-0018: A new customer is an account registered within 30 days, and a new-customer service does not move to an older account

## Metadata
- Author: Väinämöinen
- Date: 2026-12-26
- Status: Accepted
- Amends: ADR-0017 (what "new customer" means, and the transfer door)

## Context
ADR-0017 limits a product to new customers at checkout and defined a new customer as an account that has never paid. Two things
went wrong with that on 2026-12-25.

- The first order of a listed product made its buyer "paying", so the same new customer was refused the next listed offer. A
  person who wants one of each of several new-customer offers could not have them.
- The rule looked at checkout only. An existing customer whose own checkout was refused had the product bought on a newly
  created account and moved to the old account by transfer key six minutes later. ADR-0017 listed "a service transferred to
  another account after the order" as a known limit.

The operator ordered the definition and the closure on 2026-12-26: a new customer is an account registered within 30 days, a new
customer can take several different new-customer offers, and transfers of such a product to a customer who is not new are blocked.

## Options Considered
- **Keep "has paid before" and add "registered within 30 days" as a second condition.** Rejected: the first condition is what
  refuses the second offer.
- **Judge a transfer by whether the receiving account has paid.** Rejected: one definition, one place, the same words at checkout.
- **Refuse in the transfer-key page only.** Rejected: the ticket route (KB #76) would still move the service. Both routes run
  one worker (`move-product.php`), so the rule is enforced there, and the transfer-key claim asks the same function earlier so
  nobody's automatic payment is stopped for a move that is then refused.
- **Block every transfer of a listed product.** Rejected: a new customer passing a box to another new customer breaks nothing.

## Decision
- A new customer is an account whose `tblclients.datecreated` lies within the last 30 days (`PM_NEW_ONLY_DAYS`), today and the
  30th day back included. A missing, zero, unreadable or future-dated registration is not new.
- Checkout (`ShoppingCartValidateCheckout`): a logged-in buyer registered more than 30 days ago is refused, whatever it has paid.
  The same-person match against other paying accounts is unchanged, so a second account of a paying person is still refused.
  One new customer may order several different listed products; the per-customer cap (ADR-0003) keeps it to one of each.
- Transfer: `pmNewOnlyTransferRefusal(pid, receiverDateCreated)` answers `target_not_new` for a listed product and a receiver that
  is not new. The service-transfer worker refuses (fail closed when the function is unavailable) and the transfer-key claim
  refuses before it stops the giver's automatic payment. The giver is not judged.
- The listed products stay the `new_only` member of the per-product limits file (ADR-0017).

## Consequences
- An account made only to receive a box, registered within 30 days, passes the age rule; the same-person match and the cap are
  what catch a second account of a paying person.
- An old account that never paid (a trial user from last year) can no longer order a new-customer offer: that follows from the
  30-day definition as ordered; nobody decided it separately.
- A refused transfer through the ticket route (KB #76) answers with the worker's error: nothing moves, nothing else is changed.
- Tests: `php whmcs/hooks/tests/newCustomersOnlyTest.php` (no database): the day edges, bad dates, the transfer answer for listed
  and unlisted products, and the checkout decision for an old account, a new account that has paid, and a match.

## References
- ADR-0017 (new customers only at checkout), ADR-0003 (the per-customer cap).
