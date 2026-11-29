<?php
// GTB main watcher. Standalone: run it from cron on ANY OTHER machine (small VPS, home server) to get a Telegram message
// when the main panel is unreachable. Needs only PHP CLI (7.x or 8.x). Not part of the panel and not shipped to LBs.
//
//   * * * * * php /path/gtb_main_watch.php        (every minute)
//   php gtb_main_watch.php --dry-run               probe and print what would be sent, send nothing (keeps a separate .dry state file, so run it 3 times to see the alert)
//   php gtb_main_watch.php --test                  send one test message now
//
// Same rules as the LB alert: 3 misses in a row -> one "MAIN DOWN" message, one "reachable again" message,
// a reminder every 6 hours while it stays down. Settings: edit the lines below, or set the environment variables
// GTB_WATCH_URL, GTB_WATCH_TCP, GTB_WATCH_TOKEN, GTB_WATCH_CHAT, GTB_WATCH_NAME, GTB_WATCH_STATE.
$cfg = array(
    "url"   => "http://MAIN_IP:8080/",   // main panel or API address; any HTTP answer below 500 counts as up
    "tcp"   => "",                       // optional "host:port" such as MAIN_IP:7999 (the MariaDB port is usually closed to the world)
    "token" => "",                       // bot token from @BotFather
    "chat"  => "",                       // chat id
    "name"  => "external watcher",       // label used in messages
    "state" => "",                       // state file, empty = a file in the system temp directory
);
const GW_MISSES = 3;
const GW_REMIND = 21600;
const GW_GAP = 600;

foreach (array("url" => "GTB_WATCH_URL", "tcp" => "GTB_WATCH_TCP", "token" => "GTB_WATCH_TOKEN", "chat" => "GTB_WATCH_CHAT", "name" => "GTB_WATCH_NAME", "state" => "GTB_WATCH_STATE") as $k => $e) {
    $v = getenv($e);
    if ($v !== false && $v !== "") {
        $cfg[$k] = $v;
    }
}
$dry = in_array("--dry-run", $argv, true);
$test = in_array("--test", $argv, true);

function gw_http($url)
{
    if (function_exists("curl_init")) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false));
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code;
    }
    $ctx = stream_context_create(array("http" => array("timeout" => 8, "ignore_errors" => true, "method" => "HEAD")));
    $h = @file_get_contents($url, false, $ctx);
    if (isset($http_response_header[0]) && preg_match("#\s(\d{3})\s#", $http_response_header[0], $m)) {
        return (int) $m[1];
    }
    return 0;
}
function gw_probe($cfg)
{
    $bad = array();
    $code = gw_http($cfg["url"]);
    if ($code < 200 || $code >= 500) {
        $bad[] = "no good HTTP answer from " . $cfg["url"] . " (code " . $code . ")";
    }
    if ($cfg["tcp"] !== "" && preg_match("#^(.+):(\d{1,5})$#", $cfg["tcp"], $m)) {
        $fp = @fsockopen($m[1], (int) $m[2], $en, $es, 5);
        if ($fp) {
            fclose($fp);
        } else {
            $bad[] = "TCP " . $cfg["tcp"] . " not reachable";
        }
    }
    return array("ok" => !$bad, "detail" => $bad ? "Failed: " . implode("; ", $bad) . "." : "");
}
function gw_send($cfg, $text, $dry)
{
    if ($dry) {
        echo "[dry run] would send: " . $text . "\n";
        return true;
    }
    if (!preg_match("#^\d{5,}:[A-Za-z0-9_-]{20,}$#", $cfg["token"]) || !preg_match("#^-?\d{3,20}$#", $cfg["chat"])) {
        fwrite(STDERR, "token or chat id missing or malformed, nothing sent\n");
        return false;
    }
    $url = "https://api.telegram.org/bot" . $cfg["token"] . "/sendMessage";
    $data = http_build_query(array("chat_id" => $cfg["chat"], "text" => $text));
    $ok = false;
    if (function_exists("curl_init")) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $data, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6));
        curl_exec($ch);
        $ok = ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(array("http" => array("method" => "POST", "header" => "Content-Type: application/x-www-form-urlencoded", "content" => $data, "timeout" => 6, "ignore_errors" => true)));
        $r = @file_get_contents($url, false, $ctx);
        $ok = ($r !== false && strpos($r, '"ok":true') !== false);
    }
    if (!$ok) {
        fwrite(STDERR, "Telegram send failed\n");
    }
    return $ok;
}
function gw_dur($s)
{
    $m = (int) round($s / 60);
    return $m < 1 ? "less than 1 min" : ($m < 120 ? $m . " min" : floor($m / 60) . " h " . ($m % 60) . " min");
}
// Same state machine as the LB alert (gtbAlertsLbStep). $send($text) returns true when delivered.
function gw_step($probe, $state, $now, $label, $send)
{
    if (!isset($state["misses"])) {
        $state = array("misses" => 0, "alerted" => false, "since" => $now, "last_alert" => 0);
    }
    if (!$probe["ok"]) {
        if ($state["misses"] == 0) {
            $state["since"] = $now;
        }
        $state["misses"]++;
        if (!$state["alerted"] && $state["misses"] >= GW_MISSES) {
            if ($send("🚨 MAIN DOWN, seen from " . $label . ". " . $probe["detail"])) {
                $state["alerted"] = true;
                $state["last_alert"] = $now;
            }
        } elseif ($state["alerted"] && ($now - $state["last_alert"]) >= GW_REMIND) {
            if ($send("⚠️ MAIN still DOWN after " . gw_dur($now - $state["since"]) . ", seen from " . $label . ". " . $probe["detail"])) {
                $state["last_alert"] = $now;
            }
        }
        return $state;
    }
    if ($state["alerted"]) {
        return $send("✅ Main is reachable again after " . gw_dur($now - $state["since"]) . ", seen from " . $label . ".") ? array() : $state;
    }
    return array();
}

if (PHP_SAPI !== "cli" || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}
if ($test) {
    exit(gw_send($cfg, "✅ GTB main watcher test message from " . $cfg["name"] . ".", $dry) ? 0 : 1);
}
if (strpos($cfg["url"], "MAIN_IP") !== false) {
    fwrite(STDERR, "Edit the url (or set GTB_WATCH_URL) first.\n");
    exit(2);
}
$file = $cfg["state"] !== "" ? $cfg["state"] : sys_get_temp_dir() . "/gtb_main_watch_" . md5($cfg["url"] . $cfg["tcp"]) . ".json";
if ($dry) {
    $file .= ".dry";
}
$now = time();
$all = array();
if (is_file($file)) {
    $j = json_decode((string) @file_get_contents($file), true);
    $all = is_array($j) ? $j : array();
}
$state = (isset($all["state"]) && is_array($all["state"]) && isset($all["last_run"]) && ($now - (int) $all["last_run"]) <= GW_GAP) ? $all["state"] : array();
$probe = gw_probe($cfg);
if ($dry) {
    echo "probe: " . ($probe["ok"] ? "main reachable" : $probe["detail"]) . "\n";
}
$new = gw_step($probe, $state, $now, $cfg["name"], function ($t) use ($cfg, $dry) {
    return gw_send($cfg, $t, $dry);
});
{
    $tmp = $file . ".tmp" . getmypid();
    if (@file_put_contents($tmp, json_encode(array("last_run" => $now, "state" => $new)), LOCK_EX) !== false) {
        @chmod($tmp, 0600);
        @rename($tmp, $file);
    }
}
