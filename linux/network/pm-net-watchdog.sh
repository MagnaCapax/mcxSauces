#!/bin/sh
# SPDX-License-Identifier: Apache-2.0
#
# pm-net-watchdog.sh: reboot a host that has lost the network for a long time
#
# WHY THIS EXISTS: a hung network card can leave a running host unreachable for days.
#
# RUNS AS ROOT AND REBOOTS THE MACHINE. It needs the check script from PMSS at
# /usr/local/sbin/pmss-network-check.sh and a systemd timer; the article has both units.
# Shell, because it is three lines of glue around that check.
#
# The article that explains it:
# https://wiki.pulsedmedia.com/wiki/Network_Watchdog

# Reboot only when the check reports sustained loss of every target.
# Exit 245 = loss seen but under threshold, 0 = reachable: do nothing.
/usr/local/sbin/pmss-network-check.sh
[ "$?" -eq 1 ] || exit 0
logger -t pm-net-watchdog "all network targets unreachable for 30 min; rebooting"
systemctl reboot
