<?php

require_once("bootstrap.inc.php");
require_once("include_pouet/pouet-user.php");

// A first visit has no session cookie yet, but the return URL and SceneID's
// OAuth state must survive the round trip to SceneID. Crawlers follow the
// "log in" link on every page too (~260k hits a day in Oct 2026, nearly none
// coming back logged in), so this session only lasts an hour: the first page
// after a successful login extends it to bootstrap's year. If a session is
// already active, PHP refuses the change and the session keeps its year.
@ini_set('session.gc_maxlifetime', 60 * 60);
start_session();

//$csrf = new CSRFProtect();
if (@$_GET["error"]) {
    // SceneID sends errors back here, but anyone can make a link with these
    // parameters too: error_description is free text, so it isn't shown. The
    // error code is, when it's one of the standard OAuth ones (RFC 6749,
    // section 4.1.2.1)
    $oauthErrors = ["invalid_request", "unauthorized_client", "access_denied", "unsupported_response_type", "invalid_scope", "server_error", "temporarily_unavailable"];
    $code = in_array($_GET["error"], $oauthErrors, true) ? " (" . $_GET["error"] . ")" : "";
    redirect_error("SceneID couldn't log you in" . $code . ".");
}

if (!@$_GET["code"]) {
    $_SESSION["__return"] = @$_GET["return"];
    if (method_exists($sceneID, "SetScope")) {
        $sceneID->SetScope("basic user:email");
    }
    $sceneID->PerformAuthRedirect();
    exit();
}

$rv = null;
$err = "";
try {
    $returnURL = $_SESSION["__return"];
    unset($_SESSION["__return"]);

    $sceneID->ProcessAuthResponse();

    unset($_SESSION["user"]);

    session_regenerate_id(true);

    $SceneIDuser = $sceneID->Me();

    if (!@$SceneIDuser["success"] || !@$SceneIDuser["user"]["id"]) {
        redirect_error("User not found.");
    }

    $user = PouetUser::Spawn((int) $SceneIDuser["user"]["id"]);
    $welcome = false;
    if (!$user || !$user->id) {
        $entry = glob(POUET_CONTENT_LOCAL . "avatars/*.gif");
        $r = $entry[array_rand($entry)];
        $a = basename($r);

        $user = new PouetUser();
        $user->id = (int) $SceneIDuser["user"]["id"];
        $user->nickname = substr($SceneIDuser["user"]["display_name"], 0, 16);
        $user->avatar = $a;

        $user->Create();

        $user = PouetUser::Spawn($user->id);

        $welcome = true;
    }

    if ($user->IsBanned()) {
        redirect_error("We dun like yer type 'round these parts.");
    }

    $email = trim((string) @$SceneIDuser["user"]["email"]);
    if (!$email && !empty($SceneIDuser["user"]["mail"])) {
        $email = trim((string) $SceneIDuser["user"]["mail"]);
    }
    if (!$email && !empty($SceneIDuser["user"]["emails"]) && is_array($SceneIDuser["user"]["emails"])) {
        foreach ($SceneIDuser["user"]["emails"] as $entry) {
            if (is_string($entry) && filter_var(trim($entry), FILTER_VALIDATE_EMAIL)) {
                $email = trim($entry);
                break;
            }
            if (is_array($entry)) {
                foreach (["email","value","address"] as $key) {
                    if (!empty($entry[$key]) && filter_var(trim($entry[$key]), FILTER_VALIDATE_EMAIL)) {
                        $email = trim($entry[$key]);
                        break 2;
                    }
                }
            }
        }
    }
    if (!($email && filter_var($email, FILTER_VALIDATE_EMAIL))) {
        $email = null;
    }

    SQLLib::UpdateRow("users", [
        "sceneIDLastRefresh" => date("Y-m-d H:i:s"),
        "sceneIDData" => serialize($SceneIDuser["user"]),
        "email" => $email,
    ], sprintf_esc("id=%d", $user->id));

    $_SESSION["user"] = $user;

    $currentUserSettings = SQLLib::SelectRow(sprintf_esc("select * from usersettings where id=%d", $user->id));
    if ($currentUserSettings) {
        $ephemeralStorage->set("settings:" . $user->id, $currentUserSettings);
    }

    if ($welcome) {
        redirect("welcome.php" . ($returnURL ? "?return=" . rawurlencode(basename($returnURL)) : ""));
    } else {
        redirect(basename($returnURL ? $returnURL : "index.php"));
    }

} catch (PouetSceneIDLoginGoneException $e) {
    // Back or a reload after logging in brings the same answer again
    if (get_login_id()) {
        redirect(basename($returnURL ? $returnURL : "index.php"));
    }
    redirect_error($e->GetMessage());
} catch (SceneID3Exception $e) {
    redirect_error($e->GetMessage());
}
