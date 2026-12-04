rm -rf install.py && wget -qO install.py https://raw.githubusercontent.com/prabhjotdunglay/xtream-ui-custom/main/install.py && sudo python3 install.py


wget -qO smoke.py https://raw.githubusercontent.com/prabhjotdunglay/xtream-ui-custom/main/smoke_test.py
python3 smoke.py --line testline:testline


Key for maxmind in /home/xtreamcodes/iptv_xtream_codes
example: 1411212:xjidi8ewopioekfjfalfklasl


Every few days:
On Main server
1.cd /tmp && wget -O series_dedupe.py "https://raw.githubusercontent.com/prabhjotdunglay/xtream-ui-custom/main/tools/series_dedupe.py?nocache=$(date +%s)"
python3 series_dedupe.py

2. python3 series_dedupe.py --apply

ON LB

3. cd /tmp
4. wget -O vod_heal.py "https://raw.githubusercontent.com/prabhjotdunglay/xtream-ui-custom/vod-heal/vod_heal.py?nocache=$(date +%s)"
5. python3 vod_heal.py --version | head -1
6. sudo -u xtreamcodes python3 /tmp/vod_heal.py
7. sudo -u xtreamcodes python3 /tmp/vod_heal.py --apply
8. sudo -u xtreamcodes /home/xtreamcodes/iptv_xtream_codes/php/bin/php /home/xtreamcodes/iptv_xtream_codes/crons/vod_checker.php
9. sudo -u xtreamcodes python3 /tmp/vod_heal.py --apply
10. sudo -u xtreamcodes python3 /tmp/vod_heal.py --remove-orphans
11. sudo -u xtreamcodes python3 /tmp/vod_heal.py --remove-orphans --apply


To Setup telegram:
Open @botfather create a server name and copy api and paste in Token Telegram. Then sent /start and Hi message on bot. After that get Chat ID Telegram from https://api.telegram.org/botX:X/getUpdates paste it in Chat ID Telegram and enable teleram server alert in panel.


Cron restart channels not updating:
1. systemctl reset-failed cron.service 
2. systemctl start cron

To check if cron working. 
1. systemctl is-active cron
2. systemctl status cron --no-pager | head -5

pgrep -a cron
One /usr/sbin/cron -f -P is normal. The uppercase /usr/sbin/CRON lines are its per-job children and come and go.

