<?php

// recache kelemen

function pouetAdmin_recacheFrontPage()
{
    $content = "<ul>";
    foreach (glob("cache/*") as $v) {
        $content .= "<li>deleting '" . $v . "'</li>\n";
        @unlink($v);
    }
    $content .= "</ul>";
    return $content;
}
function pouetAdmin_recacheFrontPagePartial()
{
    $content = "<ul>";
    foreach (glob("cache/*") as $v) {
        if (@$_POST["deleteCache"][basename($v)] == "on") {
            $content .= "<li>deleting '" . $v . "'</li>\n";
            @unlink($v);
        }
    }
    $content .= "</ul>";
    return $content;
}

function pouetAdmin_rerollDefaultOneliner()
{
    require_once(POUET_ROOT_LOCAL . "/include_pouet_index/box-index-oneliner-latest.php");

    $line = PouetBoxIndexLatestOneliner::RerollDefaultOneliner();
    return "<p>the oneliner input now starts with: <b>" . _html(PouetBoxIndexLatestOneliner::DefaultOnelinerPlaceholder($line)) . "</b></p>\n";
}

function pouetAdmin_recacheTopDemos()
{
    global $timer;

    // this needs to be made faster. a LOT faster.
    $total = [];

    // list by views
    $timer["recache_views"]["start"] = microtime_float();
    $i = 0;
    $query = "SELECT id,name,views FROM prods ORDER BY views DESC";
    $result = SQLLib::Query($query);
    $content = "<ol>";
    while ($tmp = SQLLib::Fetch($result)) {
        if (!@$total[$tmp->id]) {
            $total[$tmp->id] = 0;
        }
        $total[$tmp->id] += $i;
        $i++;
        if ($i <= 5) {
            $content .= "<li><b>" . _html($tmp->name) . "</b> - " . $tmp->views . " views</li>\n";
        }
    }
    $content .= "</ol>";
    $content .= "<h3>" . $i . " prod views loaded</h3>\n";
    $timer["recache_views"]["end"] = microtime_float();

    $i = 0;
    // Get the list of prod IDs ordered by the sum of their comment ratings
    $sql = new SQLSelect();
    $sql->AddField("prods.id");
    $sql->AddField("prods.name");
    $sql->AddField("SUM(comments.rating) as theSum");
    $sql->AddTable("prods");
    $sql->AddJoin("", "comments", "prods.id = comments.which");
    $sql->AddGroup("prods.id");
    $sql->AddOrder("SUM(comments.rating) DESC");

    $timer["recache_votes"]["start"] = microtime_float();
    $result = SQLLib::Query($sql->GetQuery());
    $content .= "<ol>";
    while ($tmp = SQLLib::Fetch($result)) {
        $total[$tmp->id] += $i;
        $i++;
        if ($i <= 5) {
            $content .= "<li><b>" . _html($tmp->name) . "</b> - " . _html($tmp->theSum) . " votes</li>\n";
        }
    }
    $content .= "</ol>";
    $content .= "<h3>" . $i . " vote counts loaded</h3>\n";
    $timer["recache_votes"]["end"] = microtime_float();

    $timer["recache_sort"]["start"] = microtime_float();
    asort($total);
    $timer["recache_sort"]["end"] = microtime_float();

    $timer["recache_update"]["start"] = microtime_float();
    $i = 1;
    unset($tmp);
    unset($top_demos);
    $a = [];
    foreach ($total as $key => $val) {
        $a[] = [
            "id" => $key,
            "rank" => $i,
        ];
        if (count($a) == 100) {
            SQLLib::UpdateRowMulti("prods", "id", $a);
            $a = [];
        }
        $i++;
    }
    SQLLib::UpdateRowMulti("prods", "id", $a);
    $content .= "<h3>" . $i . " prod rankings updated</h3>\n";
    $timer["recache_update"]["end"] = microtime_float();

    @unlink('cache/pouetbox_topalltime.cache');
    @unlink('cache/pouetbox_topmonth.cache');
    return $content;
}

// The link checker fetches URLs that any user can submit, so it must only
// reach public hosts. Otherwise a download link (or a redirect from one)
// pointing at a private address would make the server probe its own
// network, and the prod page would show the status code it got back.

// Returns a public IP address for $host, or null when the host does not
// resolve or when any of its addresses is private, loopback or reserved.
function pouetAdmin_linkCheckPublicIP($host)
{
    $host = trim($host, "[]");
    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        // One lookup per type: asking for both at once fails entirely when
        // the resolver errors on AAAA. A records come first, so an IPv4
        // address is preferred
        foreach ([DNS_A, DNS_AAAA] as $type) {
            foreach (@dns_get_record($host, $type) ?: [] as $record) {
                if (isset($record["ip"])) {
                    $ips[] = $record["ip"];
                }
                if (isset($record["ipv6"])) {
                    $ips[] = $record["ipv6"];
                }
            }
        }
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return null;
        }
    }
    return $ips[0] ?? null;
}

// Makes one request without following redirects and returns
// [status code, content type, redirect target or null]. A URL that is not
// http/https/ftp or whose host is not public gets status 0, the same as a
// host that does not exist, without any request being made.
function pouetAdmin_linkCheckFetch($url)
{
    $parts = parse_url($url);
    $scheme = strtolower($parts["scheme"] ?? "");
    if (!in_array($scheme, ["http", "https", "ftp"], true) || empty($parts["host"])) {
        return [0, "", null];
    }
    $ip = pouetAdmin_linkCheckPublicIP($parts["host"]);
    if (!$ip) {
        return [0, "", null];
    }

    $curl = curl_init($url);
    if (!$curl) {
        return [0, "", null];
    }
    $received = 0;
    curl_setopt_array($curl, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS | CURLPROTO_FTP,
        CURLOPT_FOLLOWLOCATION => false,
        // Connect to the address checked above whatever host curl reads from
        // the URL, so neither a DNS change since the check nor a URL that
        // curl and parse_url() read differently can reach another address
        CURLOPT_CONNECT_TO => ["::" . (str_contains($ip, ":") ? "[" . $ip . "]" : $ip) . ":"],
        CURLOPT_PROXY => "",
        // Open FTP data connections to the checked address too, not to the
        // one the server's passive mode reply names
        CURLOPT_FTP_SKIP_PASV_IP => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => "Pouet-BrokenLinkCheck/2.0",
        CURLOPT_HTTPGET => true,
        // Stop the download after 1 KB, the headers are all we need
        CURLOPT_WRITEFUNCTION => function ($curl, $data) use (&$received) {
            $received += strlen($data);
            return $received < 1024 ? strlen($data) : 0;
        },
    ]);
    curl_exec($curl);

    return [
        (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE),
        curl_getinfo($curl, CURLINFO_REDIRECT_URL) ?: null,
    ];
}

function pouetAdmin_recheckLinkProd($prod)
{
    if (php_sapi_name() == "cli") {
        printf("   * %d\n", $prod->id);
    }
    $urls = [];
    $url = verysofturlencode($prod->download);
    $lastUrl = $url;
    $returnCode = 0;
    $returnContentType = "";
    // Follow redirects one hop at a time so every hop gets checked
    for ($x = 0; $x < 10 && $url; $x++) {
        if (php_sapi_name() == "cli") {
            printf("     * try %d: %s\n", $x + 1, $url);
        }
        $urls[] = $url;
        $lastUrl = $url;
        [$returnCode, $returnContentType, $redirectUrl] = pouetAdmin_linkCheckFetch($url);
        $url = ($returnCode >= 300 && $returnCode <= 399) ? $redirectUrl : null;
    }

    if (php_sapi_name() == "cli") {
        printf("     * final result: %d, %s\n", $returnCode, $returnContentType);
    }

    // temporary hack for csdb, they tend to occasionally return 503 for
    // links that would normally work just fine
    if ($returnCode == 503 && strstr($lastUrl, "csdb") !== false) {
        return "";
    }

    $a = [];
    $a["prodID"] = $prod->id;
    $a["protocol"] = "http";
    if (strpos($lastUrl, "ftp://") === 0) {
        $a["protocol"] = "ftp";
    }
    $a["testDate"] = date("Y-m-d H:i:s");
    $a["returnCode"] = $returnCode;
    $a["returnContentType"] = $returnContentType;

    SQLLib::UpdateOrInsertRow("prods_linkcheck", $a, sprintf_esc("prodID=%d", $prod->id));

    if ($prod) {
        $out = json_encode($a);
        $out .= "\n[" . $prod->id . "] " . json_encode($urls) . " >> " . $a["returnCode"];
    } else {
        $out = $prod->id . " -> " . $a["returnCode"];
    }
    return $out;
}
function pouetAdmin_recheckLink($id)
{
    $prod = PouetProd::Spawn($id);
    return pouetAdmin_recheckLinkProd($prod);
}
function pouetAdmin_createDataDump()
{
    if (!defined("POUET_DATADUMP_PATH")) {
        return;
    }

    $dateStamp = date("Y-m-d H:i:s");
    $ymd = substr(preg_replace("/[^0-9]+/", "", $dateStamp), 0, 8);
    $dir = "dumps/" . substr($ymd, 0, 6);
    @mkdir(POUET_DATADUMP_PATH . $dir);

    // prods
    $filename = $dir . "/pouetdatadump-prods-" . $ymd . ".json.gz";
    $gz = gzopen(POUET_DATADUMP_PATH . $filename . ".inprogress", 'w9');
    gzwrite($gz, '{"dump_date":"' . $dateStamp . '","prods":[' . "\n");
    $first = true;
    $rows = SQLLib::SelectRows("select id from prods order by id");
    foreach ($rows as $row) {
        if (!$first) {
            gzwrite($gz, ",\n");
        }
        $first = false;
        $item = PouetProd::Spawn($row->id);
        $a = [&$item];

        PouetCollectPlatforms($a);
        PouetCollectAwards($a);

        $item->downloadLinks = SQLLib::selectRows(sprintf_esc("select type, link from downloadlinks where prod = %d order by type", $item->id));

        $s = new BM_Query("credits");
        $s->AddField("credits.role");
        $s->AddWhere(sprintf("credits.prodID = %d", $item->id));
        $s->Attach(["credits" => "userID"], ["users as user" => "id"]);
        $s->AddOrder("credits.role");
        $item->credits = $s->perform();

        gzwrite($gz, json_encode($item->ToAPI()));
    }
    gzwrite($gz, "\n" . ']}');
    gzclose($gz);
    rename(POUET_DATADUMP_PATH . $filename . ".inprogress", POUET_DATADUMP_PATH . $filename);
    $out[] = sprintf("dumped %d prods into %s", count($rows), $filename);

    // groups
    $filename = $dir . "/pouetdatadump-groups-" . $ymd . ".json.gz";
    $gz = gzopen(POUET_DATADUMP_PATH . $filename . ".inprogress", 'w9');
    gzwrite($gz, '{"dump_date":"' . $dateStamp . '","groups":[' . "\n");
    $first = true;
    $rows = SQLLib::SelectRows("select id from groups order by id");
    foreach ($rows as $row) {
        if (!$first) {
            gzwrite($gz, ",\n");
        }
        $first = false;
        $item = PouetGroup::Spawn($row->id);
        gzwrite($gz, json_encode($item->ToAPI()));
    }
    gzwrite($gz, "\n" . ']}');
    gzclose($gz);
    rename(POUET_DATADUMP_PATH . $filename . ".inprogress", POUET_DATADUMP_PATH . $filename);
    $out[] = sprintf("dumped %d groups into %s", count($rows), $filename);

    // parties
    $filename = $dir . "/pouetdatadump-parties-" . $ymd . ".json.gz";
    $gz = gzopen(POUET_DATADUMP_PATH . $filename . ".inprogress", 'w9');
    gzwrite($gz, '{"dump_date":"' . $dateStamp . '","parties":[' . "\n");
    $first = true;
    $rows = SQLLib::SelectRows("select id from parties order by id");
    foreach ($rows as $row) {
        if (!$first) {
            gzwrite($gz, ",\n");
        }
        $first = false;
        $item = PouetParty::Spawn($row->id);
        gzwrite($gz, json_encode($item->ToAPI()));
    }
    gzwrite($gz, "\n" . ']}');
    gzclose($gz);
    rename(POUET_DATADUMP_PATH . $filename . ".inprogress", POUET_DATADUMP_PATH . $filename);
    $out[] = sprintf("dumped %d parties into %s", count($rows), $filename);

    // boards
    $filename = $dir . "/pouetdatadump-boards-" . substr(preg_replace("/[^0-9]+/", "", $dateStamp), 0, 8) . ".json.gz";
    $gz = gzopen(POUET_DATADUMP_PATH . $filename . ".inprogress", 'w9');
    gzwrite($gz, '{"dump_date":"' . $dateStamp . '","boards":[' . "\n");
    $first = true;
    $rows = SQLLib::SelectRows("select id from boards order by id");
    foreach ($rows as $row) {
        if (!$first) {
            gzwrite($gz, ",\n");
        }
        $first = false;
        $item = PouetBoard::Spawn($row->id);
        gzwrite($gz, json_encode($item->ToAPI()));
    }
    gzwrite($gz, "\n" . ']}');
    gzclose($gz);
    rename(POUET_DATADUMP_PATH . $filename . ".inprogress", POUET_DATADUMP_PATH . $filename);
    $out[] = sprintf("dumped %d boards into %s", count($rows), $filename);

    return implode("\n", $out);
}
function pouetAdmin_recacheBBS()
{
    $topics = SQLLib::SelectRows("SELECT id FROM bbs_topics ORDER BY lastpost DESC LIMIT 20");

    $content = "Updated ";
    foreach ($topics as $topic) {
        $post = SQLLib::SelectRow("SELECT * FROM bbs_posts WHERE topic=" . (int) $topic->id . " ORDER BY added DESC");

        $a = [];
        $a["userlastpost"] = $post->author;
        $a["lastpost"] = $post->added;

        $count = SQLLib::SelectRow("SELECT count(*) AS c FROM bbs_posts WHERE topic=" . (int) $topic->id . "");
        $a["count"] = $count->c - 1;

        $content .= $topic->id . ", ";

        SQLLib::UpdateRow("bbs_topics", $a, "id=" . $topic->id);
    }

    @unlink('cache/pouetbox_latestbbs.cache');

    return $content;
}
