<?php

require_once("bootstrap.inc.php");
require_once("include_pouet/box-modalmessage.php");

$errormessage = "";

////////////////////////////////////////////////////////////

$message = new PouetBoxModalMessage(false, true);
$message->classes[] = "errorbox";
$message->title = "An error has occurred:";
// redirect_error() leaves the message in the session, for this page only
$message->message = @$_SESSION["errorMessage"] ?: "Something went wrong, sorry.";
if (isset($_SESSION["errorMessage"])) {
    unset($_SESSION["errorMessage"]);
}

require_once("include_pouet/header.php");
require("include_pouet/menu.inc.php");

echo $message->Render();

require("include_pouet/menu.inc.php");
require_once("include_pouet/footer.php");
