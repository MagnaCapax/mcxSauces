#!/bin/bash
# SPDX-License-Identifier: Apache-2.0
#
# vsmem.sh: memory held by VS Code server processes left on a machine, per process
#
# WHY THIS EXISTS: after a lost Remote-SSH connection the server half of VS Code keeps running
# for hours. This shows how much memory it holds before you decide to end it.
#
# Needs no root and changes nothing. It is shell because it must run on any Linux server,
# where PHP is often not installed.
#
# usage: bash vsmem.sh      (no arguments)
#
# The article that explains it:
# https://dev.to/vainamoinen/vscode-server-still-running-after-disconnect-free-its-ram-1m6a

# vsmem: memory your leftover VS Code server processes hold, in MiB
for p in $(pgrep -u "$(id -un)" -f '[.]vscode-server/'); do
  mem=$(awk '/^Pss:/ {m = $2} /^SwapPss:/ {s = $2}
             END {if (m) printf "%6d %6d", m / 1024, s / 1024}' "/proc/$p/smaps_rollup" 2>/dev/null)
  name=$(tr '\0' ' ' 2>/dev/null < "/proc/$p/cmdline" |
         grep -oE 'extensions/[^/ ]+|type=[A-Za-z]+|server-main|bin/code-server|copilot-runtime' | head -1)
  [ -n "$mem" ] && echo "$mem  $(ps -o etime= -p "$p")  $p  ${name:-other}"
done | sort -nr | awk 'BEGIN {print "   RAM   SWAP  RUNNING  PID  WHAT"}
  {print; r += $1; s += $2} END {printf "%6d %6d  total\n", r, s}'
