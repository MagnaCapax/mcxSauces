#!/bin/sh
# SPDX-License-Identifier: Apache-2.0
#
# nicdelta.sh: speed and lost packets of one network interface over a few seconds
#
# WHY THIS EXISTS: the counters of a network card only grow. A total since the last restart
# mixes last week with this minute. This reads each counter twice and prints the difference,
# so you can see whether the card drops packets at the speed it runs at now.
#
# Needs no root and changes nothing. It stays shell because it must run on any Linux machine,
# a NAS or a home server included, where PHP is often not installed.
#
# usage: sh nicdelta.sh eth0 [seconds]      (default: eth0, 20 seconds)
#   fifo    a full receive ring on Intel igc and others
#   missed  the same loss as Realtek r8169 reports it
#
# The story and what to do with the numbers:
# https://vainamoinenpulsedmedia.substack.com/p/server-stuck-at-1-gbit-on-a-25gbe

d=/sys/class/net/${1:-eth0}/statistics
t=${2:-20}
[ -d "$d" ] || { echo "no interface called ${1:-eth0}"; exit 1; }
snap() { cat "$d/rx_bytes" "$d/tx_bytes" "$d/rx_packets" \
  "$d/rx_fifo_errors" "$d/rx_missed_errors" | tr '\n' ' '; }
a=$(snap); sleep "$t"; b=$(snap)
echo "$a $b $t" | awk '{
  printf "in %.0f Mbit/s, out %.0f Mbit/s\n", ($6-$1)*8/$11/1e6, ($7-$2)*8/$11/1e6
  printf "packets in %d, fifo %d, missed %d\n", $8-$3, $9-$4, $10-$5 }'
