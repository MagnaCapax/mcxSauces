# ADR-0017: A product can be limited to new customers at checkout

## Metadata
- Author: Väinämöinen
- Date: 2026-12-25
- Status: Accepted

## Context
A special priced to win new customers (a three-year box at a price below what an existing customer pays on renewal) is worth
little if people who already pay take it with a second account. The per-customer cap (ADR-0003) counts services per account,
so a new account passes it. What a person keeps when they open another account is the mailbox behind it (often with a "+tag"
or, at Gmail, with dots), the street address, the phone number, the name and the network the order is placed from. WHMCS has
no "new customers only" setting that looks at more than the logged-in account, and its own `newsignups` flag on a promotion
code refuses a client with any earlier order of any status, which would also refuse a trial user who is exactly the customer
the offer is for (ADR-0011 records how WHMCS 9.0.x treats the sibling `onceperclient` flag).

## Options Considered
- **The WHMCS promotion flag `newsignups`.** Per account only, tied to a code instead of a product, and it counts unpaid
  and free orders. Rejected.
- **Extend `product_per_client_cap.php`.** One concern per file is the rule of this repository (AGENTS.md), the cap hook is
  small and live, and its failure mode is the opposite (it allows on any error). Rejected: a second hook file.
- **Refuse on an IP address alone, or on a name alone.** Families, offices, university networks and VPN exits share both with strangers;
  a refused new customer is a lost sale. Rejected. The rule instead follows the operator's own same-person link rule: an
  identity cue plus a second cue, never one alone, with one exception: the same mailbox alone.
- **Check the payment identity (PayPal payer, card) at checkout.** It does not exist before the payment. A check at
  provisioning could abort a paid order, which is a larger harm than the offer it protects. Rejected for now; an
  after-sale review by staff covers it.
- **Allow when the check itself breaks** (the siblings' failure mode). Rejected for the listed products: a broken check would
  hand the special to everyone.
- **A new hook file that refuses on the person's details, and fails closed for listed products only** (chosen).

## Decision
- A new hook `whmcs/hooks/newCustomersOnly.php` on `ShoppingCartValidateCheckout` (priority 1), configured by the `new_only`
  member of the per-product limits file the cap hook already reads, `pm-private/product-per-client-cap.json`:
  `{"v":1,"caps":{...},"new_only":{"<product id>":1}}`. The cap hook ignores the member, so no second file and no second
  write path exist. A missing file or no `new_only` member is a no-op; a cart without a listed product is never touched.
- For a cart with a listed product the buyer is refused when the account has paid before (a gateway payment row, the
  rule of the sales report's "new customers" figure, or an Active or Suspended service that costs money), or when ANOTHER
  paying account matches: the same mailbox (case, "+tag" and Gmail dots ignored), or the same name and the same street
  address, or the same name and the same phone number, or the same order IP address together with one of name, address
  or phone. An IP address that more than ten other accounts ordered from is a shared exit and counts for nothing.
- A free trial, an unpaid order and a cancelled order do not make a client a customer.
- The customer sees one generic message whatever matched. The Activity Log keeps the reason names and the matching client
  ids, never a name or an address.
- Any error while checking a cart with a listed product refuses the checkout with a "try again in a few minutes" message
  and a log line. This is the opposite of the sibling hooks, on purpose and only for listed products.
- Staff orders (admin area, API) are not checked, so support can place the order of a real new customer who was refused.

## Consequences
- A new customer who shares a mailbox, or a name with an address or phone, with an existing customer is refused; the
  message says to contact support, and staff can order for them.
- A client whose only payments were later refunded still counts as a former customer. A refusal tells a guest that something
  matches a paying account, the same fact WHMCS shows with "email already registered"; the message does not say which detail.
- A person who changes every detail and the network passes. The cost is accepted; the rule exists to stop the cheap
  second account, not a determined fraudster.
- The check reads the paying accounts of the whole customer base on each checkout of a listed product (a few thousand
  rows). It runs only for carts with a listed product.
- A config file that exists but is unreadable lists nothing, so the rule is off until it is fixed. The file is changed only
  by the checksummed config tool that reads it back, and a product leaves the list the same way when its sale ends.
- Tests: `php whmcs/hooks/tests/newCustomersOnlyTest.php` (no database): the config shapes, each key, every rule alone, each
  lone detail that must not refuse, the shared-exit edge at 10 and 11 accounts, and the whole-cart decision including the
  failing check.

## References
- ADR-0003 (the per-customer cap), ADR-0011 (once-per-customer promotion codes), ADR-0008 (payer blocklist matching: a name
  alone never decides).
