#!/bin/bash
# SPDX-License-Identifier: Apache-2.0
#
# ctnames.sh: the hostnames your TLS certificates already published in the public CT logs
#
# WHY THIS EXISTS: every certificate from a public authority puts its names in a public log.
# This lists the names of one domain from certificates that have not expired yet.
#
# Needs no root and changes nothing. Needs curl and jq. It sends the domain you give it to the
# Cert Spotter API (api.certspotter.com). Shell, because it must run on any Linux machine.
#
# The article that explains it:
# https://dev.to/vainamoinen/list-the-private-subdomains-your-tls-certificates-published-4kh8

# usage: bash ctnames.sh example.com
set -o pipefail
domain="$1"; after=""
api="https://api.certspotter.com/v1/issuances"
while :; do
  page=$(curl -fsS "$api?domain=$domain&include_subdomains=true&expand=dns_names&after=$after") ||
    { echo "lookup failed: this list is incomplete" >&2; exit 1; }
  [ "$(jq length <<<"$page")" -eq 0 ] && break
  jq -r '.[] | .not_before[:10] + "  " + .dns_names[]' <<<"$page"
  after=$(jq -r '.[-1].id' <<<"$page")
done | sort -k2 -u
