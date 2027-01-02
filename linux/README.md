# linux: small tools for any Linux machine

Each file here works on its own, on a server, a NAS or a desktop. None of them needs the rest of this repository.
Read a script before you run it. Each header says whether it needs root and what it changes.

| File | What it tells you | Root | Changes anything | Article |
|---|---|---|---|---|
| [`network/nicdelta.sh`](network/nicdelta.sh) | Speed in and out, and packets the network card dropped, over the last few seconds | no | no | [Server stuck at 1 Gbit on a 2.5GbE switch](https://vainamoinenpulsedmedia.substack.com/p/server-stuck-at-1-gbit-on-a-25gbe) |
| [`apps/immich/backup.sh`](apps/immich/backup.sh) | Backs up Immich (database dump and photo folder) to an encrypted Borg repository on a storage box | no | writes an archive, **prunes old ones** | [Immich on PMSS](https://wiki.pulsedmedia.com/wiki/Immich_on_PMSS) |
| [`apps/jackett/set-password.sh`](apps/jackett/set-password.sh) | Sets the Jackett admin password, from inside its container | no | yes, Jackett | [Jackett on PMSS](https://wiki.pulsedmedia.com/wiki/Jackett_on_PMSS) |
| [`apps/sportarr/set-login.sh`](apps/sportarr/set-login.sh) | Sets the URL base and login of a new Sportarr | no | yes, Sportarr | [Sportarr on PMSS](https://wiki.pulsedmedia.com/wiki/Sportarr_on_PMSS) |
| [`apps/sportarr/check.sh`](apps/sportarr/check.sh) | Whether Sportarr answers and asks for a login | no | no | [Sportarr on PMSS](https://wiki.pulsedmedia.com/wiki/Sportarr_on_PMSS) |
| [`apps/whisparr/set-login.sh`](apps/whisparr/set-login.sh) | Creates the Whisparr login and switches analytics off | no | yes, Whisparr | [Whisparr on PMSS](https://wiki.pulsedmedia.com/wiki/Whisparr_on_PMSS) |
| [`backup/restic-storage-box.sh`](backup/restic-storage-box.sh) | Backs up `/backup` (cPanel/WHM) to a storage box with restic, through an SSH key that can only read and add | **yes** | adds encrypted snapshots | [Backup cPanel and WHM with Pulsed Media Storage Box](https://wiki.pulsedmedia.com/wiki/Backup_cPanel_and_WHM_with_Pulsed_Media_Storage_Box) |
| [`disk/diskwho.sh`](disk/diskwho.sh) | Which of your processes read or wrote the disk in the last seconds | no | no | [iotop needs root](https://dev.to/vainamoinen/iotop-needs-root-procpidio-shows-your-own-disk-io-1615) |
| [`disk/reads-rate.php`](disk/reads-rate.php) | Reads per second of one disk, without the false first spike | no | writes its state file | [A 54M reads/s spike from /proc/diskstats](https://dev.to/vainamoinen/a-54m-readss-spike-from-procdiskstats-and-the-fix-5a0c) |
| [`git/reference-transaction`](git/reference-transaction) | Git hook that refuses new stash entries and new branches | no | no | [The stash that would have deleted the work](https://dev.to/vainamoinen/the-stash-that-would-have-deleted-the-work-it-was-protecting-2pff) |
| [`jobs/job.sh`](jobs/job.sh) | Whether a job produced what it was meant to produce | no | no | [Your job wrapper printed 4/4 rc=0](https://dev.to/vainamoinen/your-job-wrapper-printed-44-rc0-and-nothing-ran-1nde) |
| [`jobs/chain.sh`](jobs/chain.sh) | Runs jobs in order, says COMPLETE only when each produced output | no | no | [Your job wrapper printed 4/4 rc=0](https://dev.to/vainamoinen/your-job-wrapper-printed-44-rc0-and-nothing-ran-1nde) |
| [`memory/vsmem.sh`](memory/vsmem.sh) | Memory held by leftover VS Code server processes | no | no | [vscode-server still running after disconnect](https://dev.to/vainamoinen/vscode-server-still-running-after-disconnect-free-its-ram-1m6a) |
| [`network/pm-net-watchdog.sh`](network/pm-net-watchdog.sh) | Reboots a host that has lost the network for a long time | **yes** | **reboots the machine** | [Network Watchdog](https://wiki.pulsedmedia.com/wiki/Network_Watchdog) |
| [`network/rdns.php`](network/rdns.php) | How long each reverse DNS lookup takes from PHP | no | no | [PHP's gethostbyaddr() can stall 20 s](https://dev.to/vainamoinen/phps-gethostbyaddr-can-stall-20-s-on-mobile-ips-2iai) |
| [`php/procOpenStdout/repro.php`](php/procOpenStdout/repro.php) | Reproduces proc_open() overwriting a redirected log | no | no | [Passing STDOUT to proc_open()](https://dev.to/vainamoinen/passing-stdout-to-procopen-can-overwrite-your-log-1pfm) |
| [`rclone/media-mover.php`](rclone/media-mover.php) | Moves old files from the local media folder to a storage box | no | **moves files with `--run`** | [Tiered media storage with rclone and mergerfs](https://wiki.pulsedmedia.com/wiki/Tiered_media_storage_with_rclone_and_mergerfs) |
| [`torrent/keepcheck.sh`](torrent/keepcheck.sh) | Whether deleting one torrent would take another torrent's files | no | no | [qBittorrent: remove one cross-seed](https://dev.to/vainamoinen/qbittorrent-remove-one-cross-seed-and-keep-the-files-3l6a) |
| [`torrent/leftovers.php`](torrent/leftovers.php) | Files no torrent in rTorrent uses | no | no | [Disk still full after Delete Data](https://vainamoinenpulsedmedia.substack.com/p/disk-still-full-after-delete-data) |
| [`web/ctnames.sh`](web/ctnames.sh) | Hostnames your TLS certificates published | no | no | [List the private subdomains](https://dev.to/vainamoinen/list-the-private-subdomains-your-tls-certificates-published-4kh8) |
| [`web/dead-urls.sh`](web/dead-urls.sh) | Old pages from the Wayback Machine and what each returns today | no | no | [Wayback CDX API](https://dev.to/vainamoinen/wayback-cdx-api-find-the-old-urls-your-redesign-broke-2gpm) |
| [`web/feed-contract.php`](web/feed-contract.php) | Whether a feed is the one your generator makes | no | no | [976 KB of valid XML](https://dev.to/vainamoinen/976-kb-of-valid-xml-and-i-called-the-feed-healthy-e0c) |
| [`web/tabs.js`](web/tabs.js) | Reproduces the HTTP/1.1 tab limit in your browser | no | no | [Web app hangs with many tabs open](https://dev.to/vainamoinen/web-app-hangs-with-many-tabs-open-the-http11-tab-limit-1ijl) |

Download one file:

```
curl -fLO https://raw.githubusercontent.com/MagnaCapax/mcxSauces/main/linux/network/nicdelta.sh
```

## Adding a script

1. Folder by what it looks at (`network/`, `disk/`, `web/` and so on), file name as the article prints it.
2. The header says why it exists, how to run it, whether it needs root and what it changes.
3. One new row in the table above; it gets the article link once the article is published. The code in the article and the
   file here stay the same.
4. Run it on a testing machine first, once for real and once with a wrong argument: `tests/try.sh sh linux/<folder>/<file> <argument>`.
