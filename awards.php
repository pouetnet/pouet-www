<?php

require_once("bootstrap.inc.php");

class PouetBoxAwards extends PouetBox
{
    public $prods;
    public function __construct()
    {
        parent::__construct();
        $this->uniqueID = "pouetbox_awards";
        $this->title = "awards";
    }

    public function LoadFromDB()
    {
        $s = new BM_Query();
        $s->AddTable("awards");
        $s->AddField("awards.awardType");
        $s->AddField("awards.categoryID");
        $s->AddField("COALESCE(awards_categories.year,date_format(awards_prod.releaseDate,'%Y')) AS year");
        $s->attach(["awards" => "prodID"], ["prods as prod" => "id"]);
        $s->AddOrder("COALESCE(awards_categories.year,date_format(awards_prod.releaseDate,'%Y')) DESC");
        $s->AddJoin("left", "awards_categories", "awards_categories.id = awards.categoryID");
        $s->AddOrder("awards_categories.series");
        $s->AddOrder("awards_categories.category");
        $s->AddOrder("awards.awardType");
        $s->AddOrder("awards_prod.name");
        $this->prods = $s->perform();

        $a = [];
        foreach ($this->prods as $v) {
            $a[] = &$v->prod;
        }
        PouetCollectPlatforms($a);
    }

    public function RenderBody()
    {
        global $AWARDS_CATEGORIES;

        echo "\n\n";
        echo "<table class='boxtable'>\n";
        $lastYear = false;
        $lastCategory = "";
        // Each year heading is a tbody of its own, and so is each category:
        // the odd/even row colors count from the start of it, so every
        // category starts on the same color
        $inCategory = false;
        foreach ($this->prods as $row) {
            // No year at all for a prod with no release date in a category
            // without a year: those come last, under "unknown year"
            $year = (int) $row->year;
            if ($lastYear !== $year) {
                $lastYear = $year;
                // A category without a year takes each prod's release year,
                // so it can go on under the next year: name it there again
                $lastCategory = "";
                if ($inCategory) {
                    echo "</tbody>\n";
                    $inCategory = false;
                }
                if ($year) {
                    printf("<tbody><tr><th colspan='3' class='year' id='%d'>%d</th></tr></tbody>\n", $year, $year);
                } else {
                    echo "<tbody><tr><th colspan='3' class='year' id='unknown-year'>unknown year</th></tr></tbody>\n";
                }
            }
            $category = $AWARDS_CATEGORIES[$row->categoryID];
            if ($lastCategory != $row->categoryID) {
                $lastCategory = $row->categoryID;
                if ($inCategory) {
                    echo "</tbody>\n";
                }
                echo "<tbody>\n";
                $inCategory = true;
                printf("<tr id='%s'><th colspan='3' class='category'>%s</th></tr>\n", hashify($category->series . " " . $row->year . " " . $category->category), $category->series . " - " . $category->category);
            }
            $p = $row->prod;
            if (!$p) {
                continue;
            }
            echo "<tr>\n";
            echo "<td>\n";

            printf("<span class='icon %s %s'></span>\n", $category->cssClass, $row->awardType);
            echo $p->RenderTypeIcons();
            echo "<span class='prod'>" . $p->RenderLink() . "</span>\n";
            echo "</td>\n";

            echo "<td>\n";
            echo $p->RenderGroupsShortProdlist();
            echo "</td>\n";

            echo "<td>\n";
            echo $p->RenderPlatformIcons();
            echo "</td>\n";
            echo "</tr>\n";
        }
        if ($inCategory) {
            echo "</tbody>\n";
        }
        echo "</table>\n";
    }
};

$TITLE = "awards and viewing tips";

require_once("include_pouet/header.php");
require("include_pouet/menu.inc.php");

echo "<div id='content'>\n";

$box = new PouetBoxAwards();
$box->Load();
$box->Render();

echo "</div>\n";

require("include_pouet/menu.inc.php");
require_once("include_pouet/footer.php");
