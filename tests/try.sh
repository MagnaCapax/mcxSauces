#!/usr/bin/env bash
# Purpose: run one script of this repository on a testing machine and show its exit code.
# Run: tests/try.sh bash linux/network/nicdelta.sh eth0 2
# SPDX-License-Identifier: Apache-2.0
cd "$(dirname "$0")/.." || exit 1
"$@"
rc=$?
echo "exit code $rc: $*"
