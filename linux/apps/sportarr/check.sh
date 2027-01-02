# SPDX-License-Identifier: Apache-2.0
#
# check.sh: check that a Sportarr answers and asks for a login
#
# WHY THIS EXISTS: to see that the login is on before Sportarr gets a port.
#
# Replace USERNAME with your account name first. It only reads. It runs in a helper container,
# as the article shows. Shell: it runs in a container.
#
# The article that explains it:
# https://wiki.pulsedmedia.com/wiki/Sportarr_on_PMSS

B=http://127.0.0.1:1867/user-USERNAME/sportarr
for i in $(seq 1 60); do c=$(curl -s -o /dev/null -w '%{http_code}' $B/ping); [ "$c" = 200 ] && break; sleep 3; done; echo "ping=$c"
echo "settings without login: $(curl -s -o /dev/null -w '%{http_code}' $B/api/settings)"
curl -s $B/initialize.json | head -c 120; echo
