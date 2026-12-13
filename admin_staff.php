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
        echo "<table class='boxtable'>\n";
        foreach (self::LEVELS as $level => $heading) {
            $users = @$this->usersByLevel[$level] ?: [];
            if (!$users) {
                continue;
            }
            echo "<tr>\n";
            echo "  <th>" . _html($heading) . " (" . count($users) . ")</th>\n";
            echo "  <th>member since</th>\n";
            echo "  <th>last seen</th>\n";
            echo "</tr>\n";
            foreach ($users as $user) {
                echo "<tr>\n";
                echo "  <td>" . $user->PrintLinkedAvatar() . " " . $user->PrintLinkedName() . "</td>\n";
                echo "  <td class='date'>" . _html(substr((string) $user->registerDate, 0, 10)) . "</td>\n";
                echo "  <td class='date'>" . ($user->lastLogin ? _html(substr($user->lastLogin, 0, 10)) : "never") . "</td>\n";
                echo "</tr>\n";
            }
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
