#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
#
# job.sh: run one job, then check that it produced what it was meant to produce
#
# WHY THIS EXISTS: a job that did nothing can still exit 0. This one counts the comments on a
# GitHub issue before and after, and gives "did nothing" and "could not check" their own codes.
#
# Needs the GitHub CLI (gh), signed in. usage: REPO=owner/repo ISSUE=123 bash job.sh COMMAND
# It changes nothing itself; the command you give it may. Shell: PHP may be absent there.
#
# The article that explains it:
# https://dev.to/vainamoinen/your-job-wrapper-printed-44-rc0-and-nothing-ran-1nde

# job.sh: run one job, then prove it produced something.
# Exit: 0 = new output, 3 = ran but produced nothing, 4 = could not check.
set -o pipefail

count_output() {   # prints a number, or fails; never prints 0 for "I don't know"
  gh api --paginate "repos/$REPO/issues/$ISSUE/comments" --jq '.[].id' | wc -l
}

before=$(count_output) || { echo "CHECK-FAILED before run" >&2; exit 4; }
"$@"; rc=$?
(( rc == 0 )) || { echo "FAILED rc=$rc" >&2; exit "$rc"; }
after=$(count_output)  || { echo "CHECK-FAILED after run" >&2; exit 4; }

if (( after > before )); then
  echo "OK: $(( after - before )) new comment(s)"
  exit 0
fi
echo "NO-OP: exited 0, comment count still $after" >&2
exit 3
