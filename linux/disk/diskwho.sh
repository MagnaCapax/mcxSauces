#!/bin/bash
# SPDX-License-Identifier: Apache-2.0
#
# diskwho.sh: which of your own processes read or wrote the disk in the last N seconds
#
# WHY THIS EXISTS: iotop needs root. The byte counters of your own processes are in
# /proc/<pid>/io, which you can read without it.
#
# Needs no root and changes nothing. It is shell because it must run on any Linux server,
# where PHP is often not installed.
#
# The article that explains it:
# https://dev.to/vainamoinen/iotop-needs-root-procpidio-shows-your-own-disk-io-1615

# diskwho: which of my processes read or wrote the disk in the last N seconds
# usage: bash diskwho.sh [seconds] [any path on the filesystem to compare with]
n=${1:-10}
dev=$(basename "$(readlink -f "$(df --output=source "${2:-$HOME}" | tail -1)")")
snap() {
  awk -v d="$dev" '$3 == d { print "disk", $6 * 512, $10 * 512 }' /proc/diskstats
  grep -E '^(read|write)_bytes' /proc/[0-9]*/io 2>/dev/null
}
{ snap; echo ---; sleep "$n"; snap; } | awk -F'[/: ]+' -v n="$n" '
  /^---/       { second = 1; next }
  $1 == "disk" { if (second) { r["disk"] = ($2 - dr) / n / 1e6; w["disk"] = ($3 - dw) / n / 1e6 }
                 dr = $2; dw = $3; next }
  !second      { before[$3 $5] = $6; next }
               { v = ($6 - before[$3 $5]) / n / 1e6
                 if ($5 == "read_bytes") r[$3] = v; else w[$3] = v }
  END          { for (p in r) if (p == "disk" || r[p] + w[p] > 0.05)
                   printf "%d %.1f %.1f %s\n", p == "disk", r[p], w[p], p }' |
sort -k1,1nr -k2,2nr -k3,3nr | head -15 |
while read -r _ r w p; do
  if [ "$p" = disk ]; then name="filesystem on $dev, every user"; p=-
  else name=$(tr '\0\n' '  ' 2>/dev/null < "/proc/$p/cmdline" | cut -c1-50); fi
  printf '%8s MB/s read %8s MB/s write %9s  %s\n' "$r" "$w" "$p" "$name"
done
