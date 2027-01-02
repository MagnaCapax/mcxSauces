#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
#
# chain.sh: run jobs in order and print COMPLETE only when every one produced output
#
# WHY THIS EXISTS: a wrapper that reads only "zero or not" calls a run of empty jobs complete.
#
# An example to adapt: replace ./review-job and ./verdict-job with your own jobs. Put job.sh
# next to it, make job.sh executable, set REPO and ISSUE. Shell: it runs where the jobs run.
#
# The article that explains it:
# https://dev.to/vainamoinen/your-job-wrapper-printed-44-rc0-and-nothing-ran-1nde

# chain.sh: run phases, and only say COMPLETE when every one produced output.
ok=0; noop=0; failed=0
run_phase() {
  local name=$1; shift
  "$@"; local rc=$?
  case $rc in
    0) ok=$(( ok + 1 )) ;;
    3) noop=$(( noop + 1 )); echo "NO-OP $name" ;;
    *) failed=$(( failed + 1 )); echo "FAIL  $name rc=$rc" ;;
  esac
}

run_phase review  ./job.sh ./review-job
run_phase verdict ./job.sh ./verdict-job

echo "chain: ok=$ok no-op=$noop failed=$failed"
(( failed == 0 && noop == 0 )) || exit 1
echo COMPLETE
