<?php
$timer["html"]["start"] = microtime_float();
require_once("header.bare.php");

echo "<header>\n";
echo "  <h1>pouët.net</h1>\n";

if (get_setting("logos")) {
    $timer["logo"]["start"] = microtime_float();
    $s = new BM_Query();
    $s->AddTable("logos");
    $s->AddField("logos.file as file");
    $s->attach(["logos" => "author1"], ["users as u1" => "id"]);
    $s->attach(["logos" => "author2"], ["users as u2" => "id"]);
    $s->AddOrder("rand()");
    $s->AddWhere("logos.vote_count>0");
    $s->SetLimit("1");
    list($logo) = $s->perform();

    if ($logo) {
        $credit = $logo->u1->PrintLinkedName();
        if ($logo->u2) {
            $credit .= " and " . $logo->u2->PrintLinkedName();
        }
    }
    $timer["logo"]["end"] = microtime_float();


    $random_quotes = [
        'send your logos to <a href="submit_logo.php">us</a> and be a popstar !',
        '<a href="logo_vote.php">vote</a> for the logos you like and be a lamah !',
        'pouët.net is brought to you by <a href="groups.php?which=5">mandarine</a>',
        'pouët.net is hosted on the huge <a href="http://www.scene.org/">scene.org</a> servers',
        /*
      'pou?t != scene && scene != pou?t',
      'help make KOOL DEMO-SHOCK to japanese brain',
      'i am not an atomic playboy',
      'glop me beautiful'
    */
    ];
    ?>
  <div id='logo'>
    <a href="./index.php"><img src="<?=POUET_CONTENT_URL?>logos/<?=$logo->file?>" alt="logo"></a>
    <p>logo done by <?=$credit?> :: <?=$random_quotes[ array_rand($random_quotes) ]?></p>
  </div>
<?php
} else {
    ?>
  <a href="./index.php">pouët.net</a>
<?php
}
echo "</header>\n";

if (POUET_TEST) {
    echo "<div id='testbanner'>THIS POUET IS IN TEST MODE!</div>\n";
}

// The forms such an account can't use are just missing from the pages: say why
if ($currentUser && $currentUser->IsWaitingForApproval()) {
    echo "<div id='approvalbanner'>\n";
    echo "  <strong>your account is waiting for a moderator's approval.</strong>\n";
    echo "  You can browse as usual, but until then you can't comment, post on the BBS or the oneliner, or submit anything.\n";
    echo "</div>\n";
}
?>
