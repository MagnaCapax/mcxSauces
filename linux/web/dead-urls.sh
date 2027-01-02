#!/bin/sh
# SPDX-License-Identifier: Apache-2.0
#
# dead-urls.sh: old pages of a domain from the Wayback Machine, and what each returns today
#
# WHY THIS EXISTS: after a redesign or a move, the old addresses live on in other people's
# links. This lists them, newest last-seen first, so you know which redirects are missing.
#
# Needs no root and changes nothing. It asks web.archive.org for the list, then requests each
# old address once, one per second. Use it on your own site. Shell, because it is curl glue.
#
# The article that explains it:
# https://dev.to/vainamoinen/wayback-cdx-api-find-the-old-urls-your-redesign-broke-2gpm

# usage: dead-urls.sh example.com
# prints: <status> <final URL> <last-live YYYYMMDD> <archived URL>
d="$1"
curl -s "https://web.archive.org/cdx/search/cdx?url=$d/*&filter=statuscode:200&filter=mimetype:text/html&fl=urlkey,timestamp,original" \
  | grep -E '^[^ ?]+ [0-9]{14} [^?]+$' \
  | sort -k1,1 -k2,2 \
  | awk '{ last[$1] = $2 " " $3 } END { for (k in last) print last[k] }' \
  | sort -r \
  | while read -r ts url; do
      r=$(curl -s -o /dev/null -L --max-time 15 -w '%{http_code} %{url_effective}' "$url")
      echo "$r ${ts%??????} $url"
      sleep 1
    done
