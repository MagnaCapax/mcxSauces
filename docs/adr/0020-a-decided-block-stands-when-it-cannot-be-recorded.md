# ADR-0020: A decided block stands when it cannot be recorded

## Metadata
- Author: Väinämöinen
- Date: 2027-01-01
- Status: Accepted. Supersedes, for recording failures only, the failure mode in ADR-0003 and ADR-0004.

## Context
Both handlers of `payer_blocklist.php` ran the check and the recording of its result in one guard whose answer to an
exception is "allow". The Activity Log line and the client note are written after the block is decided, so a failure
to write either one replaced the decision with "allow".

Failing open is meant for a check that could not reach an answer (ADR-0001, rule 10). Here the answer was reached.

## Options Considered
- **Guard each recording step on its own** (chosen). The decision is untouched, and a failed step does not stop the
  next one.
- **One guard around all recording.** A failed log line would also skip the client note. Rejected.
- **Fail closed for the whole handler.** An error in a lookup would then block paying customers. Rejected.

## Decision
- `pmPblRecord()` runs one recording step and writes its exception to the PHP error log. Both handlers use it for
  every `logActivity()` call and for the client note.
- Once the decision is "block", checkout returns the refusal message and `PreModuleCreate` returns `abortcmd`,
  whether or not the recording worked.
- Everything before a decision still allows on an exception. Who matches, the log texts, the customer message and the
  once-per-service note are unchanged.
- The audit row writer `pm_pbl_log()` already never throws and is unchanged.

## Consequences
- A block can stand with no Activity Log line or client note. The PHP error log then says why.
- Whatever reads the client note (the cancel job in ADR-0004) sees nothing until a later create attempt writes it. A
  note written more than a day after the payment leaves that order to staff.
- Test: `php whmcs/hooks/tests/payerBlocklistRecordFailureTest.php` (fake database, synthetic data).

## References
- ADR-0001, ADR-0003, ADR-0004, ADR-0008.
