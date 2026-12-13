<?php

class PouetUser extends BM_Class
{
    use PouetAPI { ToAPI as protected ToAPISuper; }
    public $id;
    public $nickname;
    public $level;
    public $permissionSubmitItems;
    public $permissionOpenBBS;
    public $permissionPostBBS;
    public $permissionPostOneliner;
    public $permissionPostComments;
    public $avatar;
    public $glops;
    public $registerDate;
    public $lastLogin;
    public $udlogin;
    public $sceneIDLastRefresh;
    public $sceneIDData;
    public $thumbups;
    public $thumbdowns;
    public $ojuice;
    public $slengpung;
    public $csdb;
    public $zxdemo;
    public $demozoo;
    public $lastip;
    public $lasthost;

    // non-db fields
    public $stats = [];

    // What a new account can't do while it waits for a moderator: see Create()
    public const POSTING_PERMISSIONS = ["permissionSubmitItems","permissionOpenBBS","permissionPostBBS","permissionPostOneliner","permissionPostComments"];

    public static function getTable()
    {
        return "users";
    }
    public static function getFields()
    {
        return ["id","nickname","level","permissionSubmitItems","permissionPostBBS","permissionOpenBBS","permissionPostOneliner","permissionPostComments","avatar","glops","registerDate","lastLogin","thumbups","thumbdowns"];
    }
    public static function getExtendedFields()
    {
        return ["udlogin","sceneIDLastRefresh","sceneIDData","ojuice","slengpung","csdb","zxdemo","demozoo","lastip","lasthost"];
    }

    public function PrintAvatar()
    {
        return sprintf("<img src='" . POUET_CONTENT_URL . "avatars/%s' alt=\"%s\" loading='lazy' class='avatar'>", rawurlencode($this->avatar), _html($this->nickname));
    }
    public function PrintLinkedAvatar()
    {
        return sprintf("<a href='user.php?who=%d' class='usera' title=\"%s\">%s</a>", $this->id, _html($this->nickname), $this->PrintAvatar());
    }
    public function PrintLinkedName()
    {
        $classes = ["user"];
        if ($this->lastLogin && (time() - strtotime($this->lastLogin)) < 5 * 60) {
            $classes[] = "online";
        }
        if ($this->IsBanned()) {
            $classes[] = "banned";
        }

        $thumbCount = $this->thumbups - $this->thumbdowns;
        if ($thumbCount > 10000) {
            $classes[] = "badge-platinum";
        } elseif ($thumbCount >  5000) {
            $classes[] = "badge-gold";
        } elseif ($thumbCount >  1000) {
            $classes[] = "badge-ruby";
        } elseif ($thumbCount >   500) {
            $classes[] = "badge-silver";
        } elseif ($thumbCount >   100) {
            $classes[] = "badge-bronze";
        }

        return sprintf("<a href='user.php?who=%d' class='%s'>%s</a>", $this->id, implode(" ", $classes), _html($this->nickname));
    }
    public function Create()
    {
        $a = [];
        $a["id"] = $this->id;
        $a["nickname"] = $this->nickname;
        $a["avatar"] = $this->avatar;
        $a["registerDate"] = date("Y-m-d H:i:s");
        $a["lastip"] = $_SERVER["REMOTE_ADDR"];
        $a["lasthost"] = gethostbyaddr($_SERVER["REMOTE_ADDR"]);
        // A banned user who signs up again mostly comes back from the same
        // network, and posts within minutes. An account created from the
        // network of a banned one starts without posting rights, until a
        // moderator gives them back in admin_user_edit.php
        if (self::GetBannedUserOnSameNetwork($_SERVER["REMOTE_ADDR"])) {
            foreach (self::POSTING_PERMISSIONS as $permission) {
                $a[$permission] = 0;
            }
        }
        SQLLib::InsertRow("users", $a);
    }
    // The network an address is in: its IPv4 /24, as the start of the
    // address ("203.0.113.42" gives "203.0.113."). Null for anything else: the
    // site has no AAAA record, so nobody reaches it over IPv6
    public static function GetNetwork($ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return null;
        }
        return substr($ip, 0, strrpos($ip, ".") + 1);
    }
    // The id of a banned account that was last seen on the same network as
    // $ip within the past year, or null
    public static function GetBannedUserOnSameNetwork($ip)
    {
        $network = self::GetNetwork($ip);
        if (!$network) {
            return null;
        }
        $row = SQLLib::SelectRow(sprintf_esc(
            "SELECT id FROM users WHERE level = 'banned' AND lastip LIKE '%s%%' AND lastlogin > '%s' LIMIT 1",
            $network,
            date("Y-m-d H:i:s", strtotime("-1 year")),
        ));
        return $row ? (int) $row->id : null;
    }
    // True for an account with no posting rights at all, which is how Create()
    // leaves the ones a moderator has to approve
    public function IsWaitingForApproval()
    {
        foreach (self::POSTING_PERMISSIONS as $permission) {
            if ($this->$permission != 0) {
                return false;
            }
        }
        return !$this->IsBanned();
    }
    public function CalculateGlops()
    {
        $glops = 0;
        $this->stats["prods"]       = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM prods WHERE addedUser=%d", $this->id))->c;
        $this->stats["groups"]      = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM groups WHERE addedUser=%d", $this->id))->c;
        $this->stats["parties"]     = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM parties WHERE addedUser=%d", $this->id))->c;
        $this->stats["screenshots"] = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM screenshots WHERE user=%d", $this->id))->c;
        $this->stats["nfos"]        = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM nfos WHERE user=%d", $this->id))->c;
        $this->stats["comments"]    = SQLLib::SelectRow(sprintf_esc("SELECT COUNT(DISTINCT which) AS c  FROM comments WHERE who=%d", $this->id))->c;
        $this->stats["logos"]       = SQLLib::SelectRow(sprintf_esc("SELECT COUNT(*) AS c FROM logos WHERE (author1=%d or author2=%d)", $this->id, $this->id))->c;
        $this->stats["logosVote"]   = SQLLib::SelectRow(sprintf_esc("SELECT COUNT(*) AS c FROM logos WHERE vote_count > 0 and (author1=%d or author2=%d)", $this->id, $this->id))->c;
        $this->stats["requestGlops"] = SQLLib::SelectRow(sprintf_esc("SELECT COUNT(*) AS c FROM modification_requests WHERE userID=%d AND approved = 1 AND requestType in ('prod_add_credit')", $this->id))->c;
        $this->stats["topics"]      = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM bbs_topics WHERE userfirstpost=%d", $this->id))->c;
        $this->stats["posts"]       = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM bbs_posts WHERE author=%d", $this->id))->c;
        $this->stats["oneliners"]   = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM oneliner WHERE who=%d", $this->id))->c;
        $this->stats["lists"]       = SQLLib::SelectRow(sprintf_esc("SELECT count(0) AS c FROM lists WHERE owner=%d", $this->id))->c;
        if ($this->udlogin) {
            $ud = SQLLib::SelectRow(sprintf_esc("SELECT points FROM ud WHERE login='%s'", $this->udlogin));
            $this->stats["ud"] = $ud ? (int) round($ud->points / 1000) : 0;
        } else {
            $this->stats["ud"] = 0;
        }

        $glops +=  2 * $this->stats["prods"];
        $glops +=  1 * $this->stats["groups"];
        $glops +=  1 * $this->stats["parties"];
        $glops +=  1 * $this->stats["screenshots"];
        $glops +=  1 * $this->stats["nfos"];
        $glops +=  1 * $this->stats["comments"];
        $glops += 20 * $this->stats["logosVote"];
        $glops +=  1 * $this->stats["ud"];
        $glops +=  1 * $this->stats["requestGlops"];

        return $glops;
    }
    public function CalculateThumbs()
    {
        $s = new BM_Query();
        $s->AddTable("credits");
        $s->AddField("sum(voteup) as up");
        $s->AddField("sum(votedown) as down");
        $s->Attach(["credits" => "prodID"], ["prods as prod" => "id"]);
        $s->AddWhere(sprintf("credits.userID = %d", $this->id));
        $s->AddOrder("credits_prod.addedDate desc");
        $data = $s->perform();

        return $data[0];
    }
    public function UpdateGlops()
    {
        $this->glops = $this->CalculateGlops();
        SQLLib::UpdateRow("users", ["glops" => $this->glops], sprintf_esc("id=%d", $this->id));
    }
    public function UpdateThumbs()
    {
        $thumbs = $this->CalculateThumbs();

        $this->thumbups = (int) $thumbs->up;
        $this->thumbdowns = (int) $thumbs->down;

        SQLLib::UpdateRow("users", ["thumbups" => $this->thumbups,"thumbdowns" => $this->thumbdowns], sprintf_esc("id=%d", $this->id));
    }
    public function GetSceneIDData($cached = true)
    {
        if ($cached && $this->sceneIDLastRefresh) {
            if (time() - strtotime($this->sceneIDLastRefresh) < 60 * 60 * 12) {
                if ($this->sceneIDData) {
                    return unserialize($this->sceneIDData);
                }
            }
        }

        global $sceneID;
        try {
            $sceneID->GetClientCredentialsToken();
            $data = $sceneID->User($this->id);
            if ($data && @$data["user"]) {
                SQLLib::UpdateRow("users", [
                    "sceneIDLastRefresh" => date("Y-m-d H:i:s"),
                    "sceneIDData" => serialize($data["user"]),
                ], sprintf_esc("id=%d", $this->id));
                return $data["user"];
            }

            return [];
        } catch (SceneID3Exception $e) {
            // If there's a failure, just return cached data
            LOG::Warning($e->getMessage());
            return $this->sceneIDData ? unserialize($this->sceneIDData) : [];
        }
    }



    public function GetLevel()
    {
        return $this->level;
    }
    public function IsGloperator()
    {
        return ($this->level == "gloperator" || $this->level == "moderator" || $this->level == "administrator");
    }
    public function IsModerator()
    {
        return ($this->level == "moderator" || $this->level == "administrator");
    }
    public function IsAdmin()
    {
        return ($this->level == "administrator");
    }
    public function IsAdministrator()
    {
        return $this->IsAdmin();
    }
    public function IsBanned()
    {
        return ($this->level == "banned");
    }



    public function CanPostInOneliner()
    {
        return $this->permissionPostOneliner != 0;
    }
    public function CanOpenNewBBSTopic()
    {
        return $this->permissionOpenBBS != 0;
    }
    public function CanPostInBBS()
    {
        return $this->permissionPostBBS != 0;
    }
    public function CanPostInProdComments()
    {
        return $this->permissionPostComments != 0;
    }
    public function CanSubmitItems()
    {
        return $this->permissionSubmitItems != 0;
    }
    public function CanDeleteItems()
    {
        return $this->IsModerator();
    }
    public function CanEditItems()
    {
        return $this->IsGloperator();
    }
    public function CanEditBBS()
    {
        return $this->IsModerator();
    }

    public function ToAPI()
    {
        $array = $this->ToAPISuper();
        unset($array["lastLogin"]);
        unset($array["lastip"]);
        unset($array["lasthost"]);
        unset($array["sceneIDLastRefresh"]);
        unset($array["sceneIDData"]);
        // api.pouet.net and the data dumps publish this: a 0 would point at
        // the accounts held at sign-up, and at whoever a moderator restricted
        foreach (self::POSTING_PERMISSIONS as $permission) {
            unset($array[$permission]);
        }
        return $array;
    }
};

BM_AddClass("PouetUser");
