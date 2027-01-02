#!/bin/bash
# SPDX-License-Identifier: Apache-2.0
#
# keepcheck.sh: would deleting one torrent's files take another torrent's files with it?
#
# WHY THIS EXISTS: two torrents can seed the same files through a shared folder or a symlink.
# Deleting one of them together with its files then removes the other one's data.
#
# Needs no root. It only reads. Linux and bash 4.4 or newer. It is shell because it must run
# next to the torrent client, on machines where PHP is often not installed.
#
# The article that explains it:
# https://dev.to/vainamoinen/qbittorrent-remove-one-cross-seed-and-keep-the-files-3l6a

# keepcheck: would deleting one torrent's files take another torrent's files with it?
# usage: bash keepcheck.sh "torrent to delete" "torrent to keep" ["another to keep" ...]
[ $# -ge 2 ] || { echo "give the torrent to delete, then the ones to keep"; exit 2; }
for p in "$@"; do [ -e "$p" ] || { echo "NOT CHECKED: no such path: $p"; exit 2; }; done
name() { local p=$1; [[ $p = */* ]] || p=./$p; echo "$(cd -P -- "${p%/*}/" && pwd)/${p##*/}"; }
mapfile -d '' -t del < <(find -L "$1" ! -type d -print0); wait $! || bad=1
mapfile -d '' -t keep < <(find -L "${@:2}" ! -type d -print0); wait $! || bad=1
declare -A gone; for f in "${del[@]}"; do gone[$(name "$f")]=1; done
lost=0
for f in "${keep[@]}"; do
  [ -e "$f" ] || { echo "ALREADY BROKEN  $f"; bad=1; continue; }
  p=$f
  while true; do
    if [ -n "${gone[$(name "$p")]}" ]; then echo "SHARED  $f"; lost=$((lost + 1)); break; fi
    [ -L "$p" ] || break
    t=$(readlink -- "$p"); case $t in /*) p=$t ;; *) p=$(dirname -- "$p")/$t ;; esac
  done
done
echo "deleting $1: $lost of ${#keep[@]} files of the other side would be lost"
[ -z "$bad" ] && [ ${#del[@]} -gt 0 ] && [ ${#keep[@]} -gt 0 ] || { echo "NOT SAFE TO CONCLUDE: some files could not be checked"; exit 2; }
