<?php

require_once("bootstrap.inc.php");

if (get_login_id() && (!$currentUser || !$currentUser->IsGloperator())) {
    redirect("index.php");
    exit();
}

// Every account above the "user" level, grouped by level, so the staff can
// see who else is on it
class PouetBoxAdminStaff extends PouetBox
{
    // The levels shown, from the most rights to the least, with their group heading
    public const LEVELS = [
        "administrator" => "administrators",
        "moderator" => "moderators",
        "gloperator" => "gloperators",
    ];

    public $usersByLevel = [];

    public function __construct()
    {
        parent::__construct();
        $this->uniqueID = "pouetbox_adminstaff";
        $this->title = "the staff";
    }

    public function LoadFromDB()
    {
        $s = new BM_Query("users");
        $s->AddWhere("users.level IN ('" . implode("','", array_keys(self::LEVELS)) . "')");
        $s->AddOrder("users.nickname");
        foreach ($s->perform() as $user) {
            $this->usersByLevel[$user->level][] = $user;
        }
    }

    public function RenderBody()
    {
        global $currentUser;
        // Only moderators could see when an account last logged in before
        // this page (user edit page, latest sign-ups): keep it that way
        $showLastSeen = $currentUser->IsModerator();

        echo "<table class='boxtable'>\n";
        foreach (self::LEVELS as $level => $heading) {
            $users = @$this->usersByLevel[$level] ?: [];
            if (!$users) {
                continue;
            }
            // One tbody per level: the odd/even row colors count from the
            // start of it, so every group starts on the same color
            echo "<tbody>\n";
            echo "<tr>\n";
            echo "  <th>" . _html($heading) . " (" . count($users) . ")</th>\n";
            echo "  <th>member since</th>\n";
            if ($showLastSeen) {
                echo "  <th>last seen</th>\n";
            }
            echo "</tr>\n";
            foreach ($users as $user) {
                echo "<tr>\n";
                echo "  <td>" . $user->PrintLinkedAvatar() . " " . $user->PrintLinkedName() . "</td>\n";
                echo "  <td class='date'>" . ($user->registerDate ? _html(substr($user->registerDate, 0, 10)) : "unknown") . "</td>\n";
                if ($showLastSeen) {
                    echo "  <td class='date'>" . ($user->lastLogin ? _html(substr($user->lastLogin, 0, 10)) : "never") . "</td>\n";
                }
                echo "</tr>\n";
            }
            echo "</tbody>\n";
        }
        echo "</table>\n";
    }
}

$TITLE = "staff";

require_once("include_pouet/header.php");
require("include_pouet/menu.inc.php");

echo "<div id='content'>\n";

if (get_login_id()) {
    $box = new PouetBoxAdminStaff();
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
