# SPDX-License-Identifier: Apache-2.0
#
# set-password.sh: set the Jackett admin password from inside its container
#
# WHY THIS EXISTS: Jackett ships without a password, and this sets one while no port is
# published, without the password appearing on a command line.
#
# Replace USERNAME with your account name first. Needs /config/pw.json in the container.
# Run: docker exec -i jackett sh < set-password.sh    Shell: it runs inside the container.
#
# The article that explains it:
# https://wiki.pulsedmedia.com/wiki/Jackett_on_PMSS

B=http://127.0.0.1:9117/user-USERNAME/jackett
curl -sL -c /tmp/cj -b /tmp/cj -o /dev/null $B/UI/Login
curl -s -o /dev/null -w "%{http_code}\n" -b /tmp/cj -X POST -H "Content-Type: application/json" --data-binary @/config/pw.json $B/api/v2.0/server/adminpassword
rm -f /tmp/cj
