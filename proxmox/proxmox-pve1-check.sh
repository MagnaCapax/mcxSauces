#!/bin/sh
# SPDX-License-Identifier: Apache-2.0
#
# proxmox-pve1-check.sh: indicators of the PVE-1 cryptojacking implant on a Proxmox VE host
#
# WHY THIS EXISTS: the implant hides itself from the usual tools. These are checks it does
# not answer for you. A hit is a reason to investigate, not proof; a clean run is not proof
# of a clean host. It reports a tool as MISSING also when that tool was never installed.
#
# Run as root on the host. It only reads. Shell, because it must run on a host you are
# about to distrust, with nothing installed for it.
#
# The article that explains it:
# https://dev.to/vainamoinen/your-scanner-says-743-is-unaffected-it-was-being-rooted-56nl

# proxmox-pve1-check.sh: exit 1 if any indicator fires. Run as root on each PVE host.
hits=0
dpkg -V libpve-access-control 2>/dev/null | grep -q AccessControl.pm && { echo "MODIFIED: AccessControl.pm"; hits=1; }
for b in top htop w who uptime; do command -v "$b" >/dev/null || { echo "MISSING: $b"; hits=1; }; done
n=$(readlink /proc/*/exe 2>/dev/null | grep -c '/var/lib/systemd/'); [ "$n" -gt 0 ] && { echo "PROC: $n binaries under /var/lib/systemd"; hits=1; }
systemctl list-unit-files 2>/dev/null | grep -qi 'PVE-1' && { echo "UNIT: PVE-1* present"; hits=1; }
[ -s /etc/ld.so.preload ] && { echo "PRELOAD: /etc/ld.so.preload is non-empty"; hits=1; }   # libc-answered: a hit is decisive, a miss is not
sshd -T -C user=root,host=localhost,addr=127.0.0.1 2>/dev/null | grep -qi authorizedkeyscommand && { echo "SSHD: AuthorizedKeysCommand for root"; hits=1; }
exit $hits
