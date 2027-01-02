#!/bin/bash
# Why: Immich keeps your photos on disk and everything else (albums, faces, users) in its database. This copies both,
#      database first, into an encrypted Borg repository on a storage box, and prunes old copies.
# Run: ./backup.sh ssh://USER@SERVER.pulsedmedia.com/./immich-borg   (borg init the repository once before)
# Needs: ~/immich with Immich running in rootless Docker, ~/.ssh/immich-box (key on the box), ~/.immich-borg-pass.
# Root: no. Changes: writes ~/immich/immich-db.sql.gz, adds an archive to the repository and prunes old archives.
set -euo pipefail
export BORG_REPO=${1:?usage: backup.sh ssh://USER@SERVER.pulsedmedia.com/./immich-borg}
export BORG_PASSCOMMAND="cat $HOME/.immich-borg-pass"
export BORG_RSH="ssh -i $HOME/.ssh/immich-box -o IdentitiesOnly=yes -o BatchMode=yes"
export DOCKER_HOST=unix:///run/user/$(id -u)/docker.sock
cd "$HOME/immich"
docker exec immich_postgres pg_dump --clean --if-exists --dbname=immich --username=postgres | gzip --rsyncable > immich-db.sql.gz
borg create --stats --compression none '::immich-{now:%Y-%m-%dT%H:%M}' library immich-db.sql.gz .env docker-compose.yml docker-compose.override.yml
borg prune --glob-archives 'immich-*' --keep-daily=7 --keep-weekly=4 --keep-monthly=6
borg compact
