<?php

require_once("bootstrap.inc.php");

if (get_login_id() && (!$currentUser || !$currentUser->IsModerator())) {
    redirect("index.php");
    exit();
}

// The newest accounts, with what helps tell a banned user who signed up again
// from a real newcomer: where they connect from, whether a banned account
// connects from the same network, and how much they posted so far
class PouetBoxAdminNewUsers extends PouetBox
{
    public const LIMIT = 50;
    // How many banned accounts to name on one line before "and N more"
    public const MAX_BANNED_SHOWN = 3;

    public $users = [];
    public $bannedByNetwork = [];
    public $postCounts = [];
    public $noEmail = [];

    public function __construct()
    {
        parent::__construct();
        $this->uniqueID = "pouetbox_adminnewusers";
        $this->title = "the latest " . self::LIMIT . " sign-ups";
    }

    public function LoadFromDB()
    {
        $s = new BM_Query("users");
        $s->AddField("users.lastip");
        $s->AddField("users.lasthost");
        $s->AddOrder("users.registerDate DESC");
        $s->SetLimit(self::LIMIT);
        $this->users = $s->perform();
        if (!$this->users) {
            return;
        }

        // A few hundred accounts at most: cheaper to group them here than
        // to search them once for each new account. Most recently seen first
        $s = new BM_Query("users");
        $s->AddField("users.lastip");
        $s->AddWhere("users.level = 'banned'");
        $s->AddOrder("users.lastLogin DESC");
        foreach ($s->perform() as $banned) {
            $network = PouetUser::GetNetwork($banned->lastip);
            if ($network) {
                $this->bannedByNetwork[$network][] = $banned;
            }
        }

        $ids = [];
        foreach ($this->users as $user) {
            $ids[] = (int) $user->id;
        }
        $in = implode(",", $ids);

        $counts = [
            "bbs" => "SELECT author AS id, COUNT(*) AS c FROM bbs_posts WHERE author IN (%s) GROUP BY author",
            "comments" => "SELECT who AS id, COUNT(*) AS c FROM comments WHERE who IN (%s) GROUP BY who",
            "oneliner" => "SELECT who AS id, COUNT(*) AS c FROM oneliner WHERE who IN (%s) GROUP BY who",
        ];
        foreach ($counts as $what => $sql) {
            foreach (SQLLib::SelectRows(sprintf($sql, $in)) as $row) {
                $this->postCounts[$row->id][$what] = (int) $row->c;
            }
        }

        // login.php stores the email SceneID gives at each login, so a new
        // account only has none if SceneID gave none, or one that isn't valid
        foreach (SQLLib::SelectRows(sprintf("SELECT id FROM users WHERE id IN (%s) AND email IS NULL", $in)) as $row) {
            $this->noEmail[$row->id] = true;
        }
    }

    // What makes this account worth a second look, as HTML
    public function GetFlags($user)
    {
        $flags = [];

        $banned = [];
        foreach ((array) @$this->bannedByNetwork[PouetUser::GetNetwork($user->lastip)] as $other) {
            if ($other->id != $user->id) {
                $banned[] = $other;
            }
        }
        if ($banned) {
            $names = [];
            // Every banned account counts here, however old, while the hold
            // at sign-up only counts the ones seen within the past year: the
            // date tells an old match from a fresh one
            foreach (array_slice($banned, 0, self::MAX_BANNED_SHOWN) as $other) {
                $seen = $other->lastLogin ? " (last seen " . _html(substr($other->lastLogin, 0, 10)) . ")" : "";
                $names[] = $other->PrintLinkedName() . $seen;
            }
            $more = count($banned) - count($names);
            $flags[] = "same network as banned " . implode(", ", $names) . ($more > 0 ? " and " . $more . " more" : "");
        }

        if (@$this->noEmail[$user->id]) {
            $flags[] = "no usable email from SceneID";
        }

        // Held at sign-up (PouetUser::Create), or restricted by a moderator
        if ($user->IsWaitingForApproval()) {
            $flags[] = "waiting for approval";
        } elseif (!$user->IsBanned()) {
            foreach (PouetUser::POSTING_PERMISSIONS as $permission) {
                if ($user->$permission == 0) {
                    $flags[] = "some posting rights switched off";
                    break;
                }
            }
        }

        return $flags;
    }

    public function RenderBody()
    {
        echo "<table class='boxtable'>\n";
        echo "<tr>\n";
        echo "  <th>user</th>\n";
        echo "  <th>level</th>\n";
        echo "  <th>signed up</th>\n";
        echo "  <th>last seen</th>\n";
        echo "  <th>last IP</th>\n";
        echo "  <th>bbs posts</th>\n";
        echo "  <th>comments</th>\n";
        echo "  <th>oneliners</th>\n";
        echo "  <th>worth a look</th>\n";
        echo "</tr>\n";
        foreach ($this->users as $user) {
            echo "<tr>\n";
            echo "  <td>" . $user->PrintLinkedAvatar() . " " . $user->PrintLinkedName();
            echo " [<a href='admin_user_edit.php?who=" . (int) $user->id . "'>edit</a>]</td>\n";
            echo "  <td>" . _html($user->level) . "</td>\n";
            echo "  <td>" . _html($user->registerDate) . "</td>\n";
            echo "  <td>" . _html($user->lastLogin) . "</td>\n";
            echo "  <td><a href='admin_user_edit.php?ip=" . rawurlencode((string) $user->lastip) . "'>" . _html($user->lastip) . "</a>";
            if ($user->lasthost && $user->lasthost != $user->lastip) {
                echo " (" . _html($user->lasthost) . ")";
            }
            echo "</td>\n";
            foreach (["bbs", "comments", "oneliner"] as $what) {
                echo "  <td>" . (int) @$this->postCounts[$user->id][$what] . "</td>\n";
            }
            echo "  <td>" . implode("<br>", $this->GetFlags($user)) . "</td>\n";
            echo "</tr>\n";
        }
        echo "</table>\n";
    }
}

$TITLE = "latest sign-ups";

require_once("include_pouet/header.php");
require("include_pouet/menu.inc.php");

echo "<div id='content'>\n";

if (get_login_id()) {
    $box = new PouetBoxAdminNewUsers();
    $box->Load();
    $box->Render();
} else {
    require_once("include_pouet/box-login.php");
    $box = new PouetBoxLogin();
    $box->Render();
}

echo "</div>\n";

require("include_pouet/menu.inc.php");
require_once("include_pouet/footer.php");
