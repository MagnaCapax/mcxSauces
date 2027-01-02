# SPDX-License-Identifier: Apache-2.0
#
# set-login.sh: create the Whisparr login and switch its analytics off
#
# WHY THIS EXISTS: sets the login while no port is published, with the key and password read
# from variables and not from a command line.
#
# Replace USERNAME with your account name first. It changes Whisparr's settings. It runs in
# the Whisparr container, as the article shows. Shell: it runs in a container.
#
# The article that explains it:
# https://wiki.pulsedmedia.com/wiki/Whisparr_on_PMSS

umask 077
B=http://127.0.0.1:6969/user-USERNAME/whisparr
printf 'header = "X-Api-Key: %s"\n' "$WHISPARR_KEY" > /dev/shm/c.cfg
curl -s -K /dev/shm/c.cfg $B/api/v3/config/host/1 > /dev/shm/h.json
jq '.analyticsEnabled=false | .username=$ENV.WHISPARR_USER | .password=$ENV.WHISPARR_PASS | .passwordConfirmation=$ENV.WHISPARR_PASS' /dev/shm/h.json > /dev/shm/h2.json
echo "PUT: $(curl -s -K /dev/shm/c.cfg -X PUT -H 'Content-Type: application/json' --data-binary @/dev/shm/h2.json -o /dev/shm/r.json -w '%{http_code}' $B/api/v3/config/host/1)"
jq -c '{analyticsEnabled,authenticationMethod,authenticationRequired,username}' /dev/shm/r.json
rm -f /dev/shm/c.cfg /dev/shm/h.json /dev/shm/h2.json /dev/shm/r.json
