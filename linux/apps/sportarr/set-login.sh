# SPDX-License-Identifier: Apache-2.0
#
# set-login.sh: set the URL base and the login of a new Sportarr
#
# WHY THIS EXISTS: Sportarr starts with no login; this sets one before it gets a port.
#
# Replace USERNAME with your account name first. It changes Sportarr's settings. It runs in a
# helper container with curl and jq, as the article shows. Shell: it runs in a container.
#
# The article that explains it:
# https://wiki.pulsedmedia.com/wiki/Sportarr_on_PMSS

umask 077
B=http://127.0.0.1:1867
K=$(sed -n 's:.*<ApiKey>\(.*\)</ApiKey>.*:\1:p' /cfg/config.xml)
printf 'header = "X-Api-Key: %s"\n' "$K" > /dev/shm/c.cfg; unset K
curl -s -K /dev/shm/c.cfg -o /dev/shm/s.json $B/api/settings
jq '.hostSettings = (.hostSettings|fromjson|.urlBase="/user-USERNAME/sportarr"|tojson)
  | .securitySettings = (.securitySettings|fromjson|.authenticationMethod="forms"|.authenticationRequired="enabled"|.username=$ENV.SPORTARR_USER|.password=$ENV.SPORTARR_PASS|tojson)' /dev/shm/s.json > /dev/shm/s2.json
echo "PUT: $(curl -s -K /dev/shm/c.cfg -X PUT -H 'Content-Type: application/json' --data-binary @/dev/shm/s2.json -o /dev/shm/r.json -w '%{http_code}' $B/api/settings)"
rm -f /dev/shm/c.cfg /dev/shm/s.json /dev/shm/s2.json /dev/shm/r.json
