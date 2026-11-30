<?php
class PouetBoxIndexLatestOneliner extends PouetBoxCachable
{
    use PouetForm;

    use PouetFrontPage;
    public $data;
    public $limit;
    public $showTimestamps;
    public function __construct()
    {
        parent::__construct();
        $this->uniqueID = "pouetbox_latestoneliner";
        $this->title = "the so famous pouët.net oneliner";

        $this->limit = 5;
        $this->showTimestamps = false;
    }
    public function Validate($post)
    {
        global $currentUser;
        $message = trim($post["message"]);

        if (!is_string_meaningful($message)) {
            return ["not too meaningful, is it..."];
        }

        if (!$currentUser || !$currentUser->CanPostInOneliner()) {
            return ["just no."];
        }

        $r = SQLLib::SelectRow("SELECT who FROM oneliner ORDER BY addedDate DESC LIMIT 1");

        if ($r->who == $currentUser->id) {
            return ["ERROR! DOUBLEPOST == ROB IS JARIG!"];
        }
    }

    public function Commit($post)
    {
        global $currentUser;
        $message = trim($post["message"]);

        $a = [];
        $a["who"] = $currentUser->id;
        $a["addedDate"] = date("Y-m-d H:i:s");
        $a["message"] = $message;

        SQLLib::InsertRow("oneliner", $a);

        $this->ForceCacheUpdate();

        return [];
    }
    public function LoadFromCachedData($data)
    {
        $this->data = unserialize($data);
    }
    public function GetCacheableData()
    {
        return serialize($this->data);
    }
    public function SetParameters($data)
    {
        if (isset($data["limit"])) {
            $this->limit = $data["limit"];
        }
        if (isset($data["showTimestamps"])) {
            $this->showTimestamps = $data["showTimestamps"];
        }
    }
    public function GetParameterSettings()
    {
        return [
            "limit" => ["name" => "number of oneliners visible","default" => 5,"min" => 1,"max" => POUET_CACHE_MAX],
            "showTimestamps" => ["name" => "show timestamps","type" => "checkbox"],
        ];
    }

    public function LoadFromDB()
    {
        $s = new BM_query();
        $s->AddField("message");
        $s->AddField("addedDate");
        $s->AddTable("oneliner");
        $s->attach(["oneliner" => "who"], ["users as user" => "id"]);
        //$s->AddOrder("oneliner.addedDate desc, oneliner.id desc");
        $s->AddOrder("oneliner.id desc");
        $s->SetLimit(POUET_CACHE_MAX);
        $this->data = $s->perform();
        $this->data = array_reverse($this->data);
    }

    public function RenderBody()
    {
        echo "<ul class='boxlist'>\n";
        $data = array_slice($this->data, -1 * $this->limit, null, true);
        foreach ($data as $r) {
            if (!$r->user) {
                continue;
            }
            echo "<li class='cite-" . $r->user->id . "'>\n";
            if ($this->showTimestamps) {
                echo "<time datetime='" . $r->addedDate . "' title='" . $r->addedDate . "'>" . date("H:i", strtotime($r->addedDate)) . "</time> ";
            }
            echo $r->user->PrintLinkedAvatar() . "\n";

            $p = $r->message;
            $p = _html($p);
            //$p = bbencode($p,true);
            //$p = nl2br($p);
            $p = preg_replace("/(?<![a-z])((?:https?|ftp):\/\/\S+)/", "<a href='$1' rel='external'>link me beautiful</a>", $p);
            $p = better_wordwrap($p, 40, " ");

            echo $p;
            echo "</li>\n";
            //      if ($n == get_setting("indexoneliner")) break;
        }
        echo "</ul>\n";
        ?>
    <script>
    document.observe("dom:loaded",function(){ StubLinksToDomainName($("pouetbox_latestoneliner")); });
    </script>
    <?php
    }
    // The input's default nonsense: a random past oneliner (a row with its message,
    // addedDate and author nickname), the same for everyone during a given hour and
    // picked again when the hour changes.
    private function GetRandomPastOneliner()
    {
        global $ephemeralStorage;

        $cacheKey = self::DefaultOnelinerCacheKey();
        if ($ephemeralStorage->has($cacheKey)) {
            return $ephemeralStorage->get($cacheKey);
        }

        return self::RerollDefaultOneliner();
    }

    // Picks a new default oneliner and keeps it until the end of the current hour.
    // Also used by the "pick a new default oneliner" action on the admin page.
    public static function RerollDefaultOneliner()
    {
        global $ephemeralStorage;

        $line = self::PickRandomPastOneliner();
        $ephemeralStorage->set(self::DefaultOnelinerCacheKey(), $line, 60 * 60);
        return $line;
    }

    // v2: the cached value is a row, it used to be the message alone
    private static function DefaultOnelinerCacheKey()
    {
        return "oneliner-default-v2:" . date("YmdH");
    }

    // The default oneliner as the input shows it, quoted with its author and its age:
    // "PANTS OFF!" — Gargaj, 3y ago
    public static function DefaultOnelinerPlaceholder($line)
    {
        if (!$line->nickname || !$line->addedDate) {
            return $line->message;
        }
        return "\"" . $line->message . "\" — " . $line->nickname . ", " . timeAgoShort($line->addedDate);
    }

    // Picks a random line from the whole oneliner history.
    // Jumps to a random id and takes the first suitable line from there (wrapping around once)
    // instead of ORDER BY RAND(), which would sort the whole table.
    private static function PickRandomPastOneliner()
    {
        $fallback = (object) [
            "message" => "404: oneliner not found. the scene is dead.",
            "addedDate" => null,
            "nickname" => null,
        ];

        $bounds = SQLLib::SelectRow("SELECT MIN(id) AS lo, MAX(id) AS hi FROM oneliner");
        if (!$bounds || $bounds->lo === null) {
            return $fallback;
        }

        $pivot = random_int((int) $bounds->lo, (int) $bounds->hi);
        foreach ([$pivot, 0] as $from) {
            $r = SQLLib::SelectRow(sprintf_esc(
                "SELECT oneliner.message, oneliner.addedDate, users.nickname FROM oneliner"
                . " JOIN users ON users.id = oneliner.who"
                . " WHERE oneliner.id >= %d"
                . " AND users.level <> 'banned' AND users.permissionPostOneliner <> 0"
                . " AND CHAR_LENGTH(oneliner.message) <= 80"
                . " AND oneliner.message NOT LIKE '%%://%%'"
                . " ORDER BY oneliner.id ASC LIMIT 1",
                $from,
            ));
            if ($r) {
                return $r;
            }
        }
        return $fallback;
    }

    public function RenderFooter()
    {
        global $currentUser;
        if (!$currentUser || !$currentUser->CanPostInOneliner()) {
            echo "  <div class='foot'><a href='oneliner.php'>more</a>...</div>\n";
        } else {
            //$funnytext = "have fun";
            //$funnytext = "get a cookie coz u'll need one to post";
            //$funnytext = "demo my ipod me beautiful!";
            //$funnytext = "bbcode and unicode doesnt work on oneliner";
            //$funnytext = "Most people including myself have some sensibility";
            //$funnytext = "### song, people dancing ###";
            //$funnytext = "PANTS OFF!";
            //$funnytext = "The world may now !";
            //$funnytext = "Captain: I'm in Mensa.";
            //$funnytext = "SHOW US YOUR";
            //$funnytext = "remember: NO CAPES!";
            //$funnytext = "NO THURSDAY ARRIVALS!";
            //$funnytext = "if garfield was a criminal, we would purchase him until afghanistan.";
            //$funnytext = "crashes indeed.. but wow! NOOON..";
            //$funnytext = "time is to unicode on the onliner";
            //$funnytext = "pou\303\253t 2.0: \303\274nic\303\270de \320\270ow \321\210\305\221rks in the \317\203neli\316\256er";
            //$funnytext = "that moment when you accidentally mistyped demozoo";
            //$funnytext = "I am actually more of a rebel than ever.";
            //$funnytext = "But seriously.";
            //$funnytext = "It is just a video coming from the demoscene. We use it for the track.";
            //$funnytext = "next meme please";
            //$funnytext = "Okay? Yes!";
            //$funnytext = "and this will affect the Demoscene.";
            $funnytext = self::DefaultOnelinerPlaceholder($this->GetRandomPastOneliner());

            echo "  <div class='foot loggedin'>\n";
            echo "   <span><a href='oneliner.php'>more</a>...</span>\n";
            echo "   <form id='frmIndexOneliner' action='add.php' method='post'>\n";

            $csrf = new CSRFProtect();
            $csrf->PrintToken();

            echo "    <input type='hidden' name='type' value='oneliner'>\n";

            // the default nonsense is a placeholder, not a value, so it can't be reposted by just clicking submit;
            // the title shows it in full on hover when it's too long for the input
            $placeholder = _html($funnytext);
            echo "    <input type='text' name='message' placeholder='" . $placeholder . "' title='" . $placeholder . "' id='onelinermsg' maxlength='300' required>\n";
            echo "    <input type='submit' value='Submit'>\n";
            echo "   </form>\n";
            echo "  </div>\n";
            ?>
<script>
$("frmIndexOneliner").observe("submit",function(ev){
  if ($("onelinermsg").value.indexOf("[url")!=-1) {
    alert("BBCode doesn't work in the oneliner!");
    ev.stop();
  }
});
</script>
<?php
        }
        echo "</div>\n";
    }
};

$indexAvailableBoxes[] = "LatestOneliner";
?>
