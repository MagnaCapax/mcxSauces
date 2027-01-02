#!/bin/sh
# Back up /backup (cPanel/WHM) to a Pulsed Media Storage Box with restic, through an SSH key the box only
# lets read and add (forced command "rclone serve restic --append-only"): a thief cannot delete backups.
# No arguments: back up /backup (or $BACKUP_DIR), log to ~/restic-storage-box.log; a failure also to stderr.
# With arguments: pass them to restic (init, snapshots, restore, check).
# Needs restic, SSH host "storagebox" in ~/.ssh/config, the password in ~/.restic-pass. Root on a server.
set -eu
export HOME="${HOME:-/root}"
box() { restic -o rclone.program="ssh storagebox" -r rclone:box --password-file "$HOME/.restic-pass" "$@"; }
if [ "$#" -gt 0 ]; then box "$@"; exit; fi
dir="${BACKUP_DIR:-/backup}" log="$HOME/restic-storage-box.log"
echo "== $(date -u +%FT%TZ) backup of $dir" >> "$log"
if box backup "$dir" >> "$log" 2>&1; then echo "== OK" >> "$log"; exit 0; else rc=$?; fi
echo "== FAILED, restic exit $rc" >> "$log"
tail -n 4 "$log" >&2    # cron mails this to root
exit "$rc"
