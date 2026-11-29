# GTB mods: live apply guide v2 (Telegram alerts, single main-down sender, faster catalogue cache)

Short commands only. Paste them one at a time. Replace MAIN_IP, LB_IP, T with your own values.
Nothing here restarts nginx, PHP or streams. Telegram stays OFF until you switch it on in Settings.

What changes for you:
- The old in-page Telegram alert stops the moment `admin/functions.php` is copied. The old "Server added" message no longer exists.
- New alerts come from a cron (`gtb_alerts.php`). Silent until you switch it on in Settings.
- Main-down alerts need at least one LB, or an outside watcher (step 13).

## 1. Get the files on your Mac
The files are in the folder `xtreamcodes/iptv_xtream_codes/` (or unzip them from `main_FINAL.zip`). Expected sha256 are in step 4.

## 2. Pre-checks on the main (SSH as root)
```
D=/home/xtreamcodes/iptv_xtream_codes
```
```
df -h /home | tail -1
```
```
tail -n 5 $D/logs/error.log
```
```
grep -c gtb_alerts /etc/crontab
```
The last command must print 0. If it prints 1 the cron line is already there, skip step 7.

## 3. Back up on the main
```
T=$(date +%Y%m%d-%H%M%S); echo $T
```
```
mkdir -p /root/gtbv2-backup-$T
```
```
cp -p $D/admin/functions.php $D/admin/settings.php $D/crons/setup_cache.php /root/gtbv2-backup-$T/
```
```
cp -p /etc/crontab /root/gtbv2-backup-$T/crontab
```
```
ls /root/gtbv2-backup-$T
```
Optional: `mysqldump xtream_iptvpro admin_settings > /root/gtbv2-backup-$T/admin_settings.sql`

## 4. Copy the files to the main
On your Mac, in Terminal (one line each; change MAIN_IP):
```
cd "/Users/prabhjotdunglay/Downloads/untitled folder/xtreamcodes/iptv_xtream_codes"
```
```
ssh root@MAIN_IP 'mkdir -p /tmp/gtbv2'
```
```
scp admin/functions.php admin/settings.php crons/gtb_alerts.php crons/gtb_telegram.php crons/setup_cache.php tools/gtb_main_watch.php root@MAIN_IP:/tmp/gtbv2/
```
On the main:
```
cd /tmp/gtbv2 && sha256sum *.php
```
Compare with this list. Every line must match. If one differs, stop and re-copy.
```
dd2735af10d0e924ed432c4fa988272fdb6593060001702faddd3a69f0ae571c  functions.php
7c15e3ca4ee298aa4520a7a6278412e3eab4f716fd2128d2575b622747a90a26  settings.php
125da15077e21c8a045b3c00bc31a9eedc0e329ff5a64350d5ced1793800245a  gtb_alerts.php
57c39f601a984e2eecbad53342cb4cf57fecf183d0cae1743b09ec911fc848d9  gtb_telegram.php
171a060f63b733abee80e2542d17920f2ecdcf730bcf71c9e028385b6b809649  setup_cache.php
dfe46144c4f2e4a840171a9c2dcf237931a41c99714a9ed6db6947439627b0bd  gtb_main_watch.php
```
Time the old catalogue cache first, so you can compare later (step 10):
```
time sudo -u xtreamcodes $D/php/bin/php $D/crons/setup_cache.php
```
Write down the "real" time. Run it a second time and note that one too (an unchanged run is the fair comparison).

Now copy (the Community tab is inside `settings.php`, no other file):
```
cp functions.php settings.php $D/admin/
```
```
cp gtb_alerts.php gtb_telegram.php setup_cache.php $D/crons/
```
```
mkdir -p $D/tools && cp gtb_main_watch.php $D/tools/
```
```
chown xtreamcodes:xtreamcodes $D/admin/functions.php $D/admin/settings.php $D/crons/gtb_alerts.php $D/crons/gtb_telegram.php $D/crons/setup_cache.php
```
```
for f in admin/functions.php admin/settings.php crons/gtb_alerts.php crons/gtb_telegram.php crons/setup_cache.php tools/gtb_main_watch.php; do $D/php/bin/php -l $D/$f; done
```
Six lines saying "No syntax errors". `tools/gtb_main_watch.php` is only a copy for storage on main. It is meant to run on another machine.

## 5. Check the panel right away
Open the panel, log in, open Settings. Settings must load. Click the Community tab: it now has an "Alerts and monitoring" card. If a page is blank, roll back (step 15) and tell us.

## 6. Settings: token, chat id
1. Settings, Telegram section.
2. Paste the bot token (from @BotFather). It is shown masked after saving. Leave it empty later to keep it.
3. Chat id: your chat or group id.
4. Tick "Telegram server alerts". Alerts go live as soon as this box is ticked and the cron (step 7) runs.
5. Save.
6. Click "Send test message". It is a real message. You should see it in Telegram.

## 7. Cron on the main
```
echo '* * * * * xtreamcodes /home/xtreamcodes/iptv_xtream_codes/php/bin/php /home/xtreamcodes/iptv_xtream_codes/crons/gtb_alerts.php > /dev/null 2>&1' >> /etc/crontab
```
```
grep -c gtb_alerts /etc/crontab
```
Must print 1. Run it once by hand:
```
sudo -u xtreamcodes $D/php/bin/php $D/crons/gtb_alerts.php --verbose
```
Expected: `main mode, state: []` (no offline server).

## 8. Existing LBs (znuff install). Repeat for each LB
Only two files go to an LB: `gtb_alerts.php` and `gtb_telegram.php`. Nothing else.
On your Mac:
```
ssh root@LB_IP 'mkdir -p /tmp/gtbv2'
```
```
scp crons/gtb_alerts.php crons/gtb_telegram.php root@LB_IP:/tmp/gtbv2/
```
On the LB:
```
D=/home/xtreamcodes/iptv_xtream_codes; cd /tmp/gtbv2 && sha256sum *.php
```
Expected: gtb_alerts.php `125da15077e21c8a045b3c00bc31a9eedc0e329ff5a64350d5ced1793800245a`, gtb_telegram.php `57c39f601a984e2eecbad53342cb4cf57fecf183d0cae1743b09ec911fc848d9`.
```
cp gtb_alerts.php gtb_telegram.php $D/crons/
```
```
chown root:root $D/crons/gtb_alerts.php $D/crons/gtb_telegram.php
```
```
chmod 644 $D/crons/gtb_alerts.php $D/crons/gtb_telegram.php
```
```
sudo -u xtreamcodes $D/php/bin/php -l $D/crons/gtb_alerts.php
```
```
crontab -u xtreamcodes -l | grep -c gtb_alerts
```
Must print 0 before adding:
```
(crontab -u xtreamcodes -l; echo '* * * * * /home/xtreamcodes/iptv_xtream_codes/php/bin/php /home/xtreamcodes/iptv_xtream_codes/crons/gtb_alerts.php >/dev/null 2>&1') | crontab -u xtreamcodes -
```
The LB must reach the main on HTTP 8880 (or 8080) and the database port. Check:
```
curl -sI -m5 http://MAIN_IP:8880/ | head -1
```
Run once, wait a minute, run again (the first run only writes the cache):
```
sudo -u xtreamcodes $D/php/bin/php $D/crons/gtb_alerts.php --verbose
```
Expected: `lb <name> mode, rank <number>, state: []`. Rank 0 is the LB with the lowest server id. A rank of `null` means the LB has no list yet: run it again after the main DB was readable.
```
ls -l $D/tmp/gtb_alerts_tg.json
```
Must show `-rw-------`.

## 9. How "only one LB sends" works
- Each LB keeps a list of LB ids and names (from the main DB, refreshed about every 3 minutes) in its private cache file, next to the token.
- When main is down, the LB with the lowest id sends after 3 misses in a row (about 3 minutes).
- The next LB (rank 1) waits 3 + 3 = 6 minutes of misses, rank 2 waits 9, and so on. Its message says BACKUP: "main still down, first LB did not report".
- Why not a perfect single sender: LBs cannot read the DB or talk to each other while main is down, and we open no ports for them. So a backup cannot know whether the first LB's message was delivered. If main stays down longer than the backup delay, you get one extra BACKUP message per LB, once. Only the first LB repeats every 6 hours.
- An LB that is offline sends nothing, so the next one covers it. A new LB not yet in the list counts as the last in line.
- If the list is empty, nothing is sent.
- The LB that sent also sends the "reachable again" message. Main-mode alerts for "LB offline" come from the main, once per event.

## 10. Dry-run check (command line)
On the main, send nothing, only print what would happen:
```
sudo -u xtreamcodes $D/php/bin/php $D/crons/gtb_alerts.php --dry-run --verbose
```
This uses its own `_dry` state file and writes to `$D/tmp/gtb_alerts_dryrun.log`. Nothing should be logged there while everything is healthy.
```
tail -n 5 $D/tmp/gtb_alerts_dryrun.log
``` Time the catalogue cache again:
```
time sudo -u xtreamcodes $D/php/bin/php $D/crons/setup_cache.php
```
Run it twice and compare the second time with your note from step 4. If it is not faster, you can roll it back (step 15): it is a separate file and alerts do not depend on it.

## 11. Simulate trouble safely (do NOT stop the real main)
Do it on ONE LB (LB1). The rule drops only the traffic from that LB to the main, so your SSH session stays up. It also stops that LB's reports to main, so the main will list it as offline after about 6 minutes. Alerts are live, so keep the test under 2 minutes (the live cron needs 3 misses to send) and always remove the rule.
On the LB:
```
iptables -I OUTPUT -d MAIN_IP -j DROP
```
Run the dry check 3 times, one right after the other:
```
sudo -u xtreamcodes $D/php/bin/php $D/crons/gtb_alerts.php --dry-run --verbose
```
Rank 0 LB: after 3 runs the dry log (`$D/tmp/gtb_alerts_dryrun.log`) shows "MAIN DOWN, seen from LB ...". A rank 1 LB: first message after 6 runs, saying BACKUP (run it 6 times, then remove the rule quickly).
Remove the rule at once:
```
iptables -D OUTPUT -d MAIN_IP -j DROP
```
```
iptables -S OUTPUT | grep -c MAIN_IP
```
Must print 0. After the next dry run the log shows "Main is reachable again" (from the LB that sent). If the blocked time was over about 9 minutes, the main's own log also shows an "OFFLINE" line for that LB, and "back online" after the rule is gone.
Delete test leftovers if you like: `rm $D/tmp/gtb_alert_lb_state_dry.json`.

## 12. Going live
There is no dry-run switch in Settings. Alerts are live as soon as "Telegram server alerts" is ticked and the cron runs. Test first with "Send test message" and with `gtb_alerts.php --dry-run --verbose` (steps 10 and 11).
Keep the cron lines. Reverse: untick "Telegram server alerts" and Save. Everything goes silent again.

## 13. Main with no LB
Alerts about the main need something outside the main. With zero LBs only the main exists, so it cannot report its own death. Options:
1. Zero code: a free UptimeRobot or Healthchecks.io monitor on `http://MAIN_IP:8080/` (and a port monitor). Both can message Telegram or email.
2. Our small script `tools/gtb_main_watch.php`, run from cron on any other machine with PHP CLI (small VPS, home server).
On that other machine:
```
nano /opt/gtb_main_watch.php
```
Paste the file contents (or `scp` it), then edit the top: `url` (for example `http://MAIN_IP:8080/`), optional `tcp` (`MAIN_IP:PORT`), `token`, `chat`. You can also set the environment variables `GTB_WATCH_URL`, `GTB_WATCH_TCP`, `GTB_WATCH_TOKEN`, `GTB_WATCH_CHAT`.
```
php /opt/gtb_main_watch.php --test
```
```
php /opt/gtb_main_watch.php --dry-run
```
Dry run keeps a separate state file, so run it three times against a wrong URL to see the alert text. Then cron, every minute:
```
echo '* * * * * root php /opt/gtb_main_watch.php >/dev/null 2>&1' >> /etc/crontab
```
Same rules as the LB: 3 misses, one message, reminder every 6 hours, one recovery message. Do not run it on the main itself, and do not run it on an LB if you already use LB alerts (you would get two messages).

## 14. "Everything still works" checklist
After step 4 and again after going live. All must be as before:
1. Panel login works, dashboard loads (graphs and counts).
2. Settings page loads; change nothing, press Save once: "saved" message, no error.
3. Community tab opens, shows the Telegram and Discord buttons and the new card.
4. One live stream plays in a player.
5. One movie plays.
6. Playlist download works:
   `curl -s -o /dev/null -w '%{http_code} %{size_download}\n' 'http://MAIN_IP:8080/get.php?username=U&password=P&type=m3u_plus'` (expect 200 and a size like before).
7. EPG download works: `curl -s -o /dev/null -w '%{http_code} %{size_download}\n' 'http://MAIN_IP:8080/xmltv.php?username=U&password=P'`
8. Compression still on: `curl -s -o /dev/null -D - -H 'Accept-Encoding: gzip' 'http://MAIN_IP:8080/player_api.php?username=U&password=P&action=get_vod_streams' | grep -i content-encoding` shows `gzip`.
9. Series and movie counts in the API or panel are the same as before.
10. Every LB heartbeat is green in Servers (green dot, "last check" under a minute).
11. Nothing new in the logs: `tail -n 20 $D/logs/error.log` (same on each LB). If `$D/tmp/gtb_alerts.log` exists, read it: it holds the cron's own error lines.

## 15. Rollback, file by file
Main (use the folder from step 3):
```
cp -p /root/gtbv2-backup-T/functions.php $D/admin/functions.php
```
```
cp -p /root/gtbv2-backup-T/settings.php $D/admin/settings.php
```
```
cp -p /root/gtbv2-backup-T/setup_cache.php $D/crons/setup_cache.php
```
Alerts off completely: `rm $D/crons/gtb_alerts.php $D/crons/gtb_telegram.php $D/tools/gtb_main_watch.php`, and remove the `gtb_alerts` line from `/etc/crontab` (`nano /etc/crontab`). Rolling back `functions.php` brings the old in-page sender back.
LB: `rm $D/crons/gtb_alerts.php $D/crons/gtb_telegram.php`, then `crontab -u xtreamcodes -e` and delete the line. `rm $D/tmp/gtb_alerts_tg.json` removes the cached token.
The settings row `telegram_alerts_enabled` is harmless and can stay. An old `telegram_alert_dryrun` row (if one was saved earlier) is no longer used; the cron ignores it.

## 16. After this
- Re-upload `main_FINAL.zip`, `sub_FINAL.zip` and `sub_FINAL.zip.sha256` to the v1 GitHub release (the files in your folder are the new ones).
- The panel's built-in Update button does not see this change (no version bump, you update by copying). Delete the temporary folder: `rm -r /tmp/gtbv2`.
## 17. Update: Dry run button and mass edit "Clear EPG" removed (Nov 2026)
Files: main `admin/settings.php`, `admin/stream_mass.php`, `crons/gtb_alerts.php`, `crons/gtb_telegram.php` (unchanged, no need to copy); each LB `crons/gtb_alerts.php`. Expected sha256: settings.php `7c15e3ca4ee298aa4520a7a6278412e3eab4f716fd2128d2575b622747a90a26`, stream_mass.php `dc7708a0eebaecf13b085582c172f03dcf8f5e485c5ee0981dbaa8cbeec857a9`, gtb_alerts.php `125da15077e21c8a045b3c00bc31a9eedc0e329ff5a64350d5ced1793800245a`.
Main (files in /tmp/gtbv2, back up the two admin files first):
```
cp -p $D/admin/settings.php $D/admin/stream_mass.php $D/crons/gtb_alerts.php /root/
```
```
cp settings.php stream_mass.php $D/admin/ && cp gtb_alerts.php $D/crons/
```
```
chown xtreamcodes:xtreamcodes $D/admin/settings.php $D/admin/stream_mass.php $D/crons/gtb_alerts.php
```
LB: `cp gtb_alerts.php $D/crons/`, then `chown root:root` and `chmod 644` on it, as in step 8.
