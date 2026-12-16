<?php
include_once __DIR__ . '/auth.php';
include_once $include_prefix . 'lib/common.functions.php';
include_once $include_prefix . 'lib/game.functions.php';
include_once $include_prefix . 'lib/scorekeeper.functions.php';
include_once $include_prefix . 'lib/team.functions.php';
include_once $include_prefix . 'lib/player.functions.php';
include_once $include_prefix . 'lib/location.functions.php';
include_once $include_prefix . 'lib/scoresheethistory.functions.php';
include_once $include_prefix . 'lib/configuration.functions.php';

if (empty($_GET["game"])) {
    showPage(_("Fill in the scoresheet"), "<p class='warning'>" . _("Game not found") . ".</p>");
    return;
}

function IsCanonicalScoresheetTime($value)
{
    if (!preg_match('/^\d+(?:\.\d+){0,2}$/', $value)) {
        return false;
    }
    $parts = explode(".", $value);
    $seconds = (int) end($parts);
    if (count($parts) > 1 && $seconds >= 60) {
        return false;
    }
    if (count($parts) === 3 && (int) $parts[1] >= 60) {
        return false;
    }
    return true;
}

function ScoreSheetSpiritTimeoutValues($gameId, $home, $maxslots)
{
    $values = [];
    foreach (GameSpiritTimeoutsArray($gameId) as $timeout) {
        if ((int) $timeout['ishome'] === (int) $home && count($values) < $maxslots) {
            $values[] = SecToMin($timeout['time']);
        }
    }
    for ($i = count($values); $i < $maxslots; $i++) {
        $values[] = "";
    }
    return $values;
}

function ScoreSheetTimeoutValues($gameId, $home, $maxslots)
{
    $values = [];
    foreach (GameTimeouts($gameId) as $timeout) {
        if ((int) $timeout['ishome'] === (int) $home && count($values) < $maxslots) {
            $values[] = SecToMin($timeout['time']);
        }
    }
    for ($i = count($values); $i < $maxslots; $i++) {
        $values[] = "";
    }
    return $values;
}

// Slot fields keep the position they were typed in, unlike the stored rows,
// which are compacted to the front.
function ScoreSheetPostedSlotValues($prefix, $maxslots)
{
    $values = [];
    for ($i = 0; $i < $maxslots; $i++) {
        $values[] = (string) ($_POST[$prefix . $i] ?? "");
    }
    return $values;
}

$gameId = intval($_GET["game"]);

if (!hasEditGameEventsRight($gameId)) {
    die('Insufficient rights to edit game');
}

$LAYOUT_ID = ADDSCORESHEET;
$title = _("Fill in the scoresheet");
$maxtimeouts = 6;
$maxspirittimeouts = 4;
$maxscores = 41;
$season = GameSeason($gameId);
$seasoninfo = SeasonInfo($season);
$hideTimeOnScoresheet = !empty($seasoninfo['hide_time_on_scoresheet']);
ob_start();
//common page
pageTopHeadOpen($title);
include_once 'script/disable_enter.js.inc';
?>
<script type="text/javascript">
  var hideTimeOnScoresheet = <?php echo !empty($seasoninfo['hide_time_on_scoresheet']) ? "true" : "false"; ?>;
  function focusIfExists(id) {
    var field = document.getElementById(id);
    if (field) {
      field.focus();
      focused = field;
    }
  }

  function focusAfterScoreRadio(field) {
    var index = field.id.substring(5);
    focusIfExists("pass"+index);
  }

  function validTime(field) {
    field.value = field.value.replace(/[^0-9]/g, '.');
  }

  function validNumber(field) {
    field.value = field.value.replace(/[^0-9]/g, '');
  }

  function validNumberX(field) {
    field.value = field.value.replace(/[^0-9xX]/g, '');
  }

  function highlightError(id) {
    var errorDiv = document.getElementById(id);
    errorDiv.style.backgroundColor = "#FF0000";
  }

  function updateScores(index) {
    var i = 0;
    var h = 0;
    var a = 0;

    for (i = 0; i < <?php echo $maxscores; ?>; i++) {
      var hradio = document.getElementById("hteam" + i);
      var aradio = document.getElementById("ateam" + i);

      if (hradio.checked) {
        h++;
      } else if (aradio.checked) {
        a++;
      } else {
        break;
      }

      var input = document.getElementById("sit" + i);
      input.value = h + " - " + a;
    }
  }

  function eraseLast() {
    var answer = confirm('<?php echo _("Are you sure you want to delete the last goal?"); ?>');
    if (answer) {

      var i = (<?php echo $maxscores; ?> - 1);

      for (i; i >= 0; i = i - 1) {
        var hradio = document.getElementById("hteam" + i);
        var aradio = document.getElementById("ateam" + i);

        if (aradio.checked || hradio.checked) {
          var input = document.getElementById("sit" + i);
          input.value = "";
          var input = document.getElementById("pass" + i);
          input.value = "";
          var input = document.getElementById("goal" + i);
          input.value = "";
          if (!hideTimeOnScoresheet) {
            var input = document.getElementById("time" + i);
            if (input) {
              input.value = "";
            }
          }
          aradio.checked = false;
          hradio.checked = false;
          break;
        }
      }
    }
  }

  var focused;
  onload = function() {
    var el = document.getElementById('scoresheet').elements;
    for (var i = 0; i < el.length; i++) {
      el[i].onfocus = function() {
        focused = this
      };
    }
  };

  function chgFocus(event) {
    var code = event.keyCode ? event.keyCode : event.charCode;
    //alert(code);
    switch (code) {

      case 43:
        var elem = document.getElementById('scoresheet').elements;
        if (!focused) {
          focused = elem[0];
        }
        for (var i = 0; i < elem.length; i++) {
          if (elem[i] == focused) {

            i++;
            while (i < elem.length && (elem[i].disabled || elem[i].type == 'submit' || elem[i].type == 'reset')) {
              i++;
            }
            if (i < elem.length) {
              elem[i].focus();
              focused = elem[i];
            }
            break;
          }
        }
        break;
      case 13:
        var elem = document.getElementById('scoresheet').elements;
        if (!focused) {
          focused = elem[0];
        }
        if (focused.type == 'radio') {
          focused.checked = true;
          updateScores(0);
          focusAfterScoreRadio(focused);
        }
        break;
    }
  }

  function keyfilter(e) {
    var evt = window.event ? event : e;
    var code = evt.keyCode ? evt.keyCode : evt.charCode;
    //alert(code);
    if (code == 43) {
      return false;
    }
    var node = (evt.target) ? evt.target : ((evt.srcElement) ? evt.srcElement : null);
    if ((code == 13) && ((node.type == "text") || (node.type == "checkbox") || (node.type == "radio"))) {
    evt.preventDefault();
    if (node.type=="radio") {
      node.checked = true;
      updateScores(0);
      focusAfterScoreRadio(node);
    } else if (node.type=="text") {
      t = node.id.substring(0,4);
      n = node.id.substring(4);
      switch (t) {
        case "pass":
          focusIfExists("goal"+n);
          break;
        case "goal":
          if (hideTimeOnScoresheet) {
            focusIfExists("hteam"+(+n+1));
          } else {
            focusIfExists("time"+n);
          }
          break;
        case "time":
          focusIfExists("hteam"+(+n+1));
          break;
      }
    }
  }
}
  document.onkeypress = keyfilter;
function clickButton(id){
  var button = document.getElementById(id);
  if (button && !button.checked) {
    button.checked = true;
    updateScores(0);
  }
}
  //-->
</script>
<?php
$scrolling = "onkeypress='chgFocus(event);'";
pageTopHeadClose($title, false, $scrolling);
leftMenu($LAYOUT_ID);
contentStart();
//content
$menutabs[_("Result")] = "?view=user/addresult&game=$gameId";
$menutabs[_("Players")] = "?view=user/addplayerlists&game=$gameId";
$menutabs[_("Scoresheet")] = "?view=user/addscoresheet&game=$gameId";
if (!empty($seasoninfo['spiritmode'])) {
    $spiritUrl = SpiritEntryUrl($gameId);
    if (!empty($spiritUrl)) {
        $menutabs[_("Spirit score")] = $spiritUrl;
    }
}
if (ShowDefenseStats()) {
    $menutabs[_("Defence sheet")] = "?view=user/adddefensesheet&game=$gameId";
}

if (CanIssueGameScorekeeperToken($gameId)) {
    $menutabs[_("Scorekeeping link")] = "?view=user/scorekeepinglink&game=$gameId";
}
pageMenu($menutabs);




// Read before any of the state the form renders, so a change landing between
// the two can only make the token older than the page, never newer.
$historyToken = ScoresheetHistoryToken($gameId);
$game_result = GameResult($gameId);

$errIds = [];
$comment_feedback = "";
$game_comment = CommentRaw(COMMENT_TYPE_GAME, $gameId);
$game_comment_meta = GameCommentMeta($gameId, COMMENT_TYPE_GAME);
$game_comment_meta_html = CommentMetaHtml($game_comment_meta);
$can_create_comment = CanCreateGameComment($gameId);
$can_manage_comment = CanManageGameComment($gameId, COMMENT_TYPE_GAME);
$show_comment_form = ($can_create_comment || $can_manage_comment);
$scoreRows = [];
$scoresheetSaved = false;
$tokenConflict = false;
$ratioConflict = false;
$postedOpening = $_POST['mixed_ratio_opening'] ?? null;
$shownOpening = $_POST['shown_mixed_ratio'] ?? false;
$shownPlayers = (int) ($_POST['shown_mixed_players'] ?? 0);
$openingChanged = $postedOpening !== null && $postedOpening !== $shownOpening;
//process itself if submit was pressed
if (!empty($_POST['save'])) {
    $time_delim = [",", ";", ":"];
    $htime = null;
    if (!$hideTimeOnScoresheet) {
        $postedHalftime = trim($_POST['halftime'] ?? "");
        $postedHalftime = str_replace($time_delim, ".", $postedHalftime);
        if ($postedHalftime !== "") {
            if (IsCanonicalScoresheetTime($postedHalftime)) {
                $htime = TimeToSec($postedHalftime);
            } else {
                echo "<p class='warning'>" . _("Halftime") . ": " . _("time is not in a valid format") . "!</p>";
                $errIds[] = "halftime";
            }
        }

        $timeoutFields = ["hto" => [$maxtimeouts, _("Timeouts")], "ato" => [$maxtimeouts, _("Timeouts")]];
        if (!empty($seasoninfo['spiritmode'])) {
            $timeoutFields["shto"] = [$maxspirittimeouts, _("Spirit stoppages")];
            $timeoutFields["sato"] = [$maxspirittimeouts, _("Spirit stoppages")];
        }
        $timeoutErrorLabels = [];
        foreach ($timeoutFields as $prefix => [$slots, $label]) {
            for ($i = 0; $i < $slots; $i++) {
                $postedTimeout = str_replace($time_delim, ".", trim($_POST[$prefix . $i] ?? ""));
                if ($postedTimeout !== "" && !IsCanonicalScoresheetTime($postedTimeout)) {
                    $timeoutErrorLabels[$label] = true;
                    $errIds[] = $prefix . $i;
                }
            }
        }
        foreach (array_keys($timeoutErrorLabels) as $label) {
            echo "<p class='warning'>" . $label . ": " . _("time is not in a valid format") . "!</p>";
        }
    }

    $h = 0;
    $a = 0;
    $prevtime = 0;
    for ($i = 0; $i < $maxscores; $i++) {
        $iscallahan = 0;
        $team = $_POST['team' . $i] ?? "";
        if (empty($team)) {
            continue;
        }

        $pass = -1;
        $goal = -1;
        $time = "";
        $postedPass = $_POST['pass' . $i] ?? "";
        $postedGoal = $_POST['goal' . $i] ?? "";
        $postedPassHtml = utf8entities((string) $postedPass);
        $postedGoalHtml = utf8entities((string) $postedGoal);

        if ($postedPass !== "") {
            $pass = $postedPass;
        }
        if ($postedGoal !== "") {
            $goal = $postedGoal;
        }

        if ($hideTimeOnScoresheet) {
            $time = $prevtime + 1;
        } else {
            $postedTime = trim($_POST['time' . $i] ?? "");
            $time = str_replace($time_delim, ".", $postedTime);

            if ($postedTime === "") {
                echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("time is missing") . "!</p>";
            } elseif (!IsCanonicalScoresheetTime($time)) {
                echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("time is not in a valid format") . "!</p>";
                $errIds[] = "time$i";
            }

            $time = TimeToSec($time);
            // A missing point time parses to zero, so only compare points
            // that actually carry a time - otherwise every point without
            // one would falsely collide with the others.
            if ($time > 0) {
                if ($htime !== null && $time == $htime) {
                    echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("time cannot be the same as halftime ending") . "!</p>";
                    $errIds[] = "time$i";
                }

                if ($time <= $prevtime) {
                    echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("time cannot be the same or earlier than the previous point") . "!</p>";
                    $errIds[] = "time$i";
                }
            }
        }

        if (strcasecmp($pass, 'xx') == 0 || strcasecmp($pass, 'x') == 0) {
            $iscallahan = 1;
        }

        // A point without a time must not reset the running comparison, or a
        // later point could go backwards unnoticed.
        if ($time > 0) {
            $prevtime = $time;
        }

        if ($team == 'H') {
            $h++;
            if (!$iscallahan) {
                $pass = GamePlayerFromNumber($gameId, $game_result['hometeam'], $pass);
                if ($pass === null && $postedPass !== "") {
                    echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("assisting player's number") . " '" . $postedPassHtml . "' " . _("Not on the roster") . "!</p>";
                }
            } else {
                $pass = -1;
            }

            $goal = GamePlayerFromNumber($gameId, $game_result['hometeam'], $goal);
            if ($goal === null && $postedGoal !== "") {
                echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("scorer's number") . " '" . $postedGoalHtml . "' " . _("Not on the roster") . "!</p>";
            } elseif ($postedGoal === "") {
                echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("scorer's number is missing") . "!</p>";
            }

            if ($pass !== -1 && $pass !== null && $goal !== null && $pass === $goal) {
                echo "<p class='warning'>" . _("Point") . " ",$i + 1,": " . _("Scorer and assist have the same number") . " '" . $postedGoalHtml . "'!</p>";
                $errIds[] = "pass$i";
                $errIds[] = "goal$i";
            }

            $scoreRows[] = [
                'assist' => $pass,
                'scorer' => $goal,
                'time' => $time,
                'num' => $i + 1,
                'homescore' => $h,
                'visitorscore' => $a,
                'ishomegoal' => 1,
                'iscallahan' => $iscallahan,
                'postedpass' => (string) $postedPass,
                'postedgoal' => (string) $postedGoal,
                'postedtime' => (string) ($_POST['time' . $i] ?? ""),
            ];
        } elseif ($team == 'A') {
            $a++;
            if (!$iscallahan) {
                $pass = GamePlayerFromNumber($gameId, $game_result['visitorteam'], $pass);
                if ($pass === null && $postedPass !== "") {
                    echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("assisting player's number") . " '" . $postedPassHtml . "' " . _("Not on the roster") . "!</p>";
                }
            } else {
                $pass = -1;
            }

            $goal = GamePlayerFromNumber($gameId, $game_result['visitorteam'], $goal);
            if ($goal === null && $postedGoal !== "") {
                echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("scorer's number") . " '" . $postedGoalHtml . "' " . _("Not on the roster") . "!</p>";
            } elseif ($postedGoal === "") {
                echo "<p class='warning'>" . _("Point") . " ", $i + 1, ": " . _("scorer's number is missing") . "!</p>";
            }

            if ($pass !== -1 && $pass !== null && $goal !== null && $pass === $goal) {
                echo "<p class='warning'>" . _("Point") . " ",$i + 1,": " . _("Scorer and assist have the same number") . " '" . $postedGoalHtml . "'!</p>";
                $errIds[] = "pass$i";
                $errIds[] = "goal$i";
            }

            $scoreRows[] = [
                'assist' => $pass,
                'scorer' => $goal,
                'time' => $time,
                'num' => $i + 1,
                'homescore' => $h,
                'visitorscore' => $a,
                'ishomegoal' => 0,
                'iscallahan' => $iscallahan,
                'postedpass' => (string) $postedPass,
                'postedgoal' => (string) $postedGoal,
                'postedtime' => (string) ($_POST['time' . $i] ?? ""),
            ];
        }
    }

    // Compared here, before the save's own writes: every mutator below
    // records its own history row, so a later comparison would read the
    // save's own writes as somebody else's change. Only checked once the
    // payload validates, so a sheet refused over its points is not also told
    // it is stale.
    //
    // A payload with no token is a conflict too, not a bypass: it is a form
    // rendered before this check existed, which is exactly the stale sheet
    // it is here to stop.
    //
    // Re-read rather than reusing the page-top value, which is older than
    // the whole payload validation above.
    if (empty($errIds)) {
        $historyToken = ScoresheetHistoryToken($gameId);
        $tokenConflict = !isset($_POST['history_token'])
            || (int) $_POST['history_token'] !== $historyToken;
    }

    // Validate the whole payload before replacing stored data. Unknown roster
    // numbers are non-blocking warnings and are stored as empty player fields.
    if (!empty($errIds)) {
        echo "<p class='warning'>" . _("Scoresheet not saved. Correct the highlighted points and save again.") . "</p>";
    } elseif ($tokenConflict) {
        echo "<p class='warning'>" . _("Scoresheet not saved: the game has changed since this page was opened.") . "</p>";
        echo "<p>" . _("Your entries are kept below. Save again to overwrite the other changes, or reload to discard yours.") . "</p>";
        echo "<p><a href='?view=user/scoresheethistory&amp;game=$gameId'>" . _("Scoresheet history") . "</a>"
            . " | <a href='?view=user/addscoresheet&amp;game=$gameId'>" . _("Reload the scoresheet") . "</a></p>";
    } elseif ($openingChanged && !GameSetMixedRatioOpening(
        $gameId,
        $postedOpening === '' ? null : $postedOpening,
        $shownOpening === '' ? null : $shownOpening,
        $shownPlayers,
    )) {
        $ratioConflict = true;
        echo "<p class='warning'>" . _("Could not save the opening ratio. Review the current settings and try again.") . "</p>";
    } else {
        $delete_comment = !empty($_POST['delete_game_comment']);
        if (isset($_POST['gamecomment']) || $delete_comment) {
            $saved = SetGameComment(COMMENT_TYPE_GAME, $gameId, $_POST['gamecomment'] ?? "", $delete_comment);
            if (!$saved) {
                $comment_feedback = "<p class='warning'>" . _("Comment not saved.") . "</p>\n";
            }
        }
        LogGameUpdate($gameId, "scoresheet saved", "addscoresheet");
        //set scoresheet keeper
        GameSetScoreSheetKeeper($gameId, $_POST['secretary'] ?? null);

        if (!$hideTimeOnScoresheet) {
            //set halftime
            GameSetHalftime($gameId, $htime);
        }

        if (!empty($_POST['starting'])) {
            $starting = $_POST['starting'];
            if ($starting == "H") {
                GameSetStartingTeam($gameId, 1);
            } elseif ($starting == "V") {
                GameSetStartingTeam($gameId, 0);
            }
        }

        if (!$hideTimeOnScoresheet) {
            //remove all old timeouts (if any)
            GameRemoveAllTimeouts($gameId);

            //insert home timeouts
            $j = 0;
            for ($i = 0; $i < $maxtimeouts; $i++) {
                $time = trim($_POST['hto' . $i] ?? "");
                $time = str_replace($time_delim, ".", $time);

                if (!empty($time)) {
                    $j++;
                    GameAddTimeout($gameId, $j, TimeToSec($time), 1);
                }
            }

            //insert away timeouts
            $j = 0;
            for ($i = 0; $i < $maxtimeouts; $i++) {
                $time = trim($_POST['ato' . $i] ?? "");
                $time = str_replace($time_delim, ".", $time);

                if (!empty($time)) {
                    $j++;
                    GameAddTimeout($gameId, $j, TimeToSec($time), 0);
                }
            }

            if (!empty($seasoninfo['spiritmode'])) {
                GameRemoveAllSpiritTimeouts($gameId);

                $j = 0;
                for ($i = 0; $i < $maxspirittimeouts; $i++) {
                    $time = trim($_POST['shto' . $i] ?? "");
                    $time = str_replace($time_delim, ".", $time);
                    if (!empty($time)) {
                        $j++;
                        GameAddSpiritTimeout($gameId, $j, TimeToSec($time), 1);
                    }
                }

                $j = 0;
                for ($i = 0; $i < $maxspirittimeouts; $i++) {
                    $time = trim($_POST['sato' . $i] ?? "");
                    $time = str_replace($time_delim, ".", $time);
                    if (!empty($time)) {
                        $j++;
                        GameAddSpiritTimeout($gameId, $j, TimeToSec($time), 0);
                    }
                }
            }
        }

        //remove all old scores (if any)
        GameRemoveAllScores($gameId);

        //insert scores
        foreach ($scoreRows as $scoreRow) {
            GameAddScore(
                $gameId,
                $scoreRow['assist'],
                $scoreRow['scorer'],
                $scoreRow['time'],
                $scoreRow['num'],
                $scoreRow['homescore'],
                $scoreRow['visitorscore'],
                $scoreRow['ishomegoal'],
                $scoreRow['iscallahan'],
            );
        }

        $isongoing = isset($_POST['isongoing']) ? 1 : 0;
        if ($isongoing) {
            echo "<p>" . sprintf(_("Game ongoing. Current score: %s - %s."), $h, $a) . ".</p>";
            $ok = GameUpdateResult($gameId, $h, $a);
        } elseif ($game_result['isongoing'] || (!intval($game_result['hasstarted']) && count($scoreRows) > 0)) {
            // A paper sheet typed in for a game that never started is the final result too.
            $ok = GameSetResult($gameId, $h, $a);
            if ($ok) {
                echo "<p>" . sprintf(_("Final result saved: %s - %s."), $h, $a) . ".</p>";
            }
        } elseif (count($scoreRows) > 0 && ((int) $game_result['homescore'] !== $h || (int) $game_result['visitorscore'] !== $a)) {
            // The sheet of a finished game may list only some points, so it does not overwrite the result.
            echo "<p class='warning'>" . sprintf(
                _("The scoresheet ends at %s - %s, but the final result is %s - %s. Correct the result if the scoresheet is complete."),
                $h,
                $a,
                (int) $game_result['homescore'],
                (int) $game_result['visitorscore'],
            ) . " <a href='?view=user/addresult&amp;game=$gameId'>" . _("Result") . "</a></p>";
        }

        echo "<p>" . _("Scoresheet saved") . " (" . _("at") . " " . DefTimestamp() . ")!</p>";
        echo "<a href='?view=gameplay&amp;game=$gameId'>" . _("Gameplay") . "</a>";
        $scoresheetSaved = true;
        $historyToken = ScoresheetHistoryToken($gameId);
        $game_comment = CommentRaw(COMMENT_TYPE_GAME, $gameId);
        $game_comment_meta = GameCommentMeta($gameId, COMMENT_TYPE_GAME);
        $game_comment_meta_html = CommentMetaHtml($game_comment_meta);
    }
}
$game_result = GameResult($gameId);
$mixedRatio = GameMixedRatio($game_result);
$place = ReservationInfo($game_result['reservation']);
$home_playerlist = GamePlayers($gameId, $game_result['hometeam']);
$away_playerlist = GamePlayers($gameId, $game_result['visitorteam']);

// get team abbreviations
if (!($homeshortname = utf8entities(TeamAbbreviation($game_result['hometeam'])))) {
    $homeshortname = _("Home");
}
if (!($visitorshortname = utf8entities(TeamAbbreviation($game_result['visitorteam'])))) {
    $visitorshortname = _("Away");
}

if (count($home_playerlist) == 0) {
    echo "<p class='warning'>" . utf8entities($game_result['hometeamname']) . " " . _("has no played players for this game.") . " <a href='?view=user/addplayerlists&amp;game=" . $gameId . "'>" . _("Enter the players for this game.") . "</a></p>";
}
if (count($away_playerlist) == 0) {
    echo "<p class='warning'>" . utf8entities($game_result['visitorteamname']) . " " . _("has no played players for this game.") . " <a href='?view=user/addplayerlists&amp;game=" . $gameId . "'>" . _("Enter the players for this game.") . "</a></p>";
}


echo "<form id='scoresheet' action='?view=user/addscoresheet&amp;game=$gameId' method='post'>";
// A refused save re-renders every field from what was posted, not from the
// stored game: the refusal message promises the whole sheet is kept.
$repopulate = !empty($_POST['save']) && !$scoresheetSaved;
// A save refused over its points keeps the token it was entered against, so
// the correction is still judged against that state. A save refused over a
// conflict carries the one it was compared against, which is what makes the
// retry a deliberate overwrite rather than an endless refusal. A tokenless
// form refused over its points carries 0, so its correction is still treated
// as the stale sheet.
if ($repopulate && !$tokenConflict) {
    $formToken = (int) ($_POST['history_token'] ?? 0);
} else {
    $formToken = $historyToken;
}
echo "<input type='hidden' name='history_token' value='" . $formToken . "'/>";
echo "<table cellspacing='5' cellpadding='5'>";

echo "<tr><td colspan='2'><h1>" . _("Game scoresheet") . " #$gameId</h1></td></tr>";
echo "<tr><td valign='top'>\n";

//team, place, time info and scoresheet keeper's name
echo "<table cellspacing='0' width='100%' border='1'>";
echo "<tr><th>" . _("Home team") . "</th></tr>";
echo "<tr><td>" . utf8entities($game_result['hometeamname']) . " (" . $homeshortname . ")</td></tr>";
echo "<tr><th>" . _("Away team") . "</th></tr>";
echo "<tr><td>" . utf8entities($game_result['visitorteamname']) . " (" . $visitorshortname . ")</td></tr>";
echo "<tr><th>" . _("Field") . "</th></tr>";
echo "<tr><td>" . ($place !== null ? utf8entities(ReservationPlaceText($place['name'], $place['fieldname'])) : "") . "</td></tr>";
echo "<tr><th>" . _("Scheduled start date and time") . "</th></tr>";
echo "<tr><td>" . ShortDate($game_result['time']) . " " . DefHourFormat($game_result['time']) . "</td></tr>";
echo "<tr><th>" . _("Scorekeeper(s)") . "</th></tr>";
$secretaryValue = $repopulate ? (string) ($_POST['secretary'] ?? "") : (string) $game_result['official'];
echo "<tr><td><input class='input' style='width: 97%' type='text' name='secretary' id='secretary' value='" . utf8entities($secretaryValue) . "'/></td></tr>";
echo "</table>\n";

if ($show_comment_form) {
    echo "<table cellspacing='0' width='100%' border='1'>";
    echo "<tr><th>" . _("Game note") . "</th></tr>";
    if (!empty($game_comment_meta_html)) {
        echo "<tr><td>" . $game_comment_meta_html . "</td></tr>";
    }
    echo "<tr><td><textarea class='input' style='width: 98%' rows='5' name='gamecomment' maxlength='" . COMMENT_MAX_LENGTH . "' placeholder='" . _("Optional - note unusual events or interruptions.") . "'>" . htmlentities($repopulate ? (string) ($_POST['gamecomment'] ?? "") : $game_comment) . "</textarea></td></tr>";
    $deleteChecked = ($repopulate && !empty($_POST['delete_game_comment'])) ? " checked='checked'" : "";
    if ($can_manage_comment && (!empty($game_comment) || $deleteChecked !== "")) {
        echo "<tr><td><label><input type='checkbox' name='delete_game_comment' value='1'$deleteChecked/> " . _("Delete comment") . "</label></td></tr>";
    }
    echo "</table>\n";
    echo $comment_feedback;
}

//starting team
$hoffence = "";
$voffence = "";
$ishome = GameIsFirstOffenceHome($gameId);
if ($repopulate) {
    $postedStarting = (string) ($_POST['starting'] ?? "");
    $ishome = $postedStarting === "H" ? 1 : ($postedStarting === "V" ? 0 : null);
}
if ($ishome === 1) {
    $hoffence = "checked='checked'";
} elseif ($ishome === 0) {
    $voffence = "checked='checked'";
}

echo "<table cellspacing='0' width='100%' border='1'>\n";
echo "<tr><th colspan='2'>" . _("Starting team on offence") . "</th></tr>";
echo "<tr><td style='width: 40px' class='center'><input id='hstart' name='starting' type='radio' $hoffence value='H' /></td>";

echo "<td>" . utf8entities($game_result['hometeamname']) . "</td></tr>";
echo "<tr><td style='width: 40px' class='center'><input id='vstart' name='starting' type='radio' $voffence value='V' /></td>";
echo "<td>" . utf8entities($game_result['visitorteamname']) . "</td></tr>";
if ($mixedRatio !== null) {
    $currentOpening = $mixedRatio['opening'] ?? '';
    $keepPostedOpening = $repopulate && !$ratioConflict && $openingChanged
        && in_array($postedOpening, ['', 'F', 'M'], true) && in_array($shownOpening, ['', 'F', 'M'], true);
    $opening = $keepPostedOpening ? $postedOpening : $currentOpening;
    $expectedOpening = $keepPostedOpening ? $shownOpening : $currentOpening;
    $expectedPlayers = $keepPostedOpening ? $shownPlayers : $mixedRatio['players'];
    echo "<tr><th colspan='2'><label for='mixed_ratio_opening'>" . _("Opening ratio") . "</label></th></tr>";
    echo "<tr><td colspan='2'><input type='hidden' name='shown_mixed_ratio' value='" . utf8entities($expectedOpening) . "'/>"
        . "<input type='hidden' name='shown_mixed_players' value='$expectedPlayers'/>"
        . "<select id='mixed_ratio_opening' name='mixed_ratio_opening'>";
    foreach (['' => _("Not specified"), 'F' => GameMixedRatioText($mixedRatio['players'], 'F'), 'M' => GameMixedRatioText($mixedRatio['players'], 'M')] as $value => $text) {
        $selected = $opening === $value ? " selected='selected'" : "";
        echo "<option value='$value'$selected>" . utf8entities($text) . "</option>";
    }
    echo "</select></td></tr>\n";
}
echo "</table>\n";

if (!$hideTimeOnScoresheet) {
    //timeouts
    echo "<table cellspacing='0' width='100%' border='1'>";
    echo "<tr><th colspan='", $maxtimeouts + 1, "'>" . _("Timeouts") . "</th></tr>\n";

    $homeTimeouts = $repopulate
        ? ScoreSheetPostedSlotValues('hto', $maxtimeouts)
        : ScoreSheetTimeoutValues($gameId, 1, $maxtimeouts);
    $awayTimeouts = $repopulate
        ? ScoreSheetPostedSlotValues('ato', $maxtimeouts)
        : ScoreSheetTimeoutValues($gameId, 0, $maxtimeouts);

    echo "<tr><th>" . $homeshortname . "</th>\n";
    for ($i = 0; $i < $maxtimeouts; $i++) {
        //two last empty slots are smaller for visual reasons
        $size = ($homeTimeouts[$i] === "" && $i > ($maxtimeouts - 3)) ? "1" : "4";
        echo "<td><input class='input' onkeyup=\"validTime(this);\" type='text' inputmode='decimal' pattern='[0-9.,:;]*' size='$size' maxlength='8' id='hto$i' name='hto$i' value='" . utf8entities($homeTimeouts[$i]) . "' /></td>\n";
    }
    echo "</tr>\n";

    echo "<tr><th>" . $visitorshortname . "</th>\n";
    for ($i = 0; $i < $maxtimeouts; $i++) {
        $size = ($awayTimeouts[$i] === "" && $i > ($maxtimeouts - 3)) ? "1" : "4";
        echo "<td><input class='input' onkeyup=\"validTime(this);\" type='text' inputmode='decimal' pattern='[0-9.,:;]*' size='$size' maxlength='8' id='ato$i' name='ato$i' value='" . utf8entities($awayTimeouts[$i]) . "' /></td>\n";
    }
    echo "</tr>";
    echo "</table>";
}

if (!$hideTimeOnScoresheet && !empty($seasoninfo['spiritmode'])) {
    $homeSpiritTimeouts = $repopulate
        ? ScoreSheetPostedSlotValues('shto', $maxspirittimeouts)
        : ScoreSheetSpiritTimeoutValues($gameId, 1, $maxspirittimeouts);
    $awaySpiritTimeouts = $repopulate
        ? ScoreSheetPostedSlotValues('sato', $maxspirittimeouts)
        : ScoreSheetSpiritTimeoutValues($gameId, 0, $maxspirittimeouts);

    echo "<table cellspacing='0' width='100%' border='1'>";
    echo "<tr><th colspan='" . ($maxspirittimeouts + 1) . "'>" . _("Spirit stoppages") . "</th></tr>\n";

    echo "<tr><th>" . $homeshortname . "</th>\n";
    for ($i = 0; $i < $maxspirittimeouts; $i++) {
        if ($i > ($maxspirittimeouts - 3)) {
            echo "<td><input class='input' onkeyup=\"validTime(this);\" type='text' inputmode='decimal' pattern='[0-9.,:;]*' size='4' maxlength='8' id='shto$i' name='shto$i' value='" . utf8entities($homeSpiritTimeouts[$i]) . "' /></td>\n";
        } else {
            echo "<td><input class='input' onkeyup=\"validTime(this);\" type='text' inputmode='decimal' pattern='[0-9.,:;]*' size='8' maxlength='8' id='shto$i' name='shto$i' value='" . utf8entities($homeSpiritTimeouts[$i]) . "' /></td>\n";
        }
    }
    echo "</tr>\n";

    echo "<tr><th>" . $visitorshortname . "</th>\n";
    for ($i = 0; $i < $maxspirittimeouts; $i++) {
        if ($i > ($maxspirittimeouts - 3)) {
            echo "<td><input class='input' onkeyup=\"validTime(this);\" type='text' inputmode='decimal' pattern='[0-9.,:;]*' size='4' maxlength='8' id='sato$i' name='sato$i' value='" . utf8entities($awaySpiritTimeouts[$i]) . "' /></td>\n";
        } else {
            echo "<td><input class='input' onkeyup=\"validTime(this);\" type='text' inputmode='decimal' pattern='[0-9.,:;]*' size='8' maxlength='8' id='sato$i' name='sato$i' value='" . utf8entities($awaySpiritTimeouts[$i]) . "' /></td>\n";
        }
    }
    echo "</tr>\n";
    echo "</table>\n";
}

if (!$hideTimeOnScoresheet) {
    //halftime
    echo "<table cellspacing='0' width='100%' border='1'>\n";
    echo "<tr><th>" . _("Halftime ended at") . "</th></tr>";
    $halftimeDisplay = $repopulate
        ? (string) ($_POST['halftime'] ?? "")
        : ($game_result['halftime'] !== null ? SecToMin($game_result['halftime']) : "");
    echo "<tr><td><input class='input' onkeyup=\"validTime(this);\"
	maxlength='8' type='text' inputmode='decimal' pattern='[0-9.,:;]*' name='halftime' id='halftime' value='" . utf8entities($halftimeDisplay) . "'/></td></tr>";
    echo "</table>\n";
}

//result
echo "<table cellspacing='0' width='100%' border='1'>\n";
if ($game_result['isongoing']) {
    echo "<tr><th>" . _("Current score") . "</th></tr>";
} else {
    echo "<tr><th>" . _("Final score") . "</th></tr>";
}
echo "<tr><td>" . $game_result['homescore'] . " - " . $game_result['visitorscore'] . "</td></tr>";
echo "</table>\n";

//buttons
echo "<table cellspacing='0' cellpadding='10' width='100%'>\n";
echo "<tr><td><input class='input' type='checkbox' name='isongoing' ";
if ($repopulate ? isset($_POST['isongoing']) : $game_result['isongoing']) {
    echo "checked='checked'";
}
echo "/> " . _("Game ongoing") . "</td><td></td></tr>";
echo "<tr>";
echo "<td><input class='button' type='submit' value='" . _("Save scores") . "' name='save'/></td>";
echo "<td><input class='button' type='reset' value='" . _("Cancel") . "' name='reset'/></td>";
echo "</tr>";
echo "<tr><td colspan='2'>
		<a href='javascript://' onclick=\"eraseLast()\">" . _("Delete last goal") . "</a></td></tr>";

echo "<tr><td colspan='2'>
<p>" . _("Fill in the scoresheet") . ":</p>
<ul>
<li>" . _("In addition to the Tab key, you can use the + key to move between fields and the Enter key to select a radio button.") . "</li>
<li>" . _("As a separator in the time field you can use ") . " .,:; " . _("characters") . ".</li>
<li>" . _("Input XX as the assist in Callahan goals") . ".</li>
<li>" . _("You can save the scoresheet at any time while entering it") . "</li></ul></td></tr>";
echo "<tr><td colspan='2'><p><a href='?view=user/respgames'>" . _("Back to game responsibilities") . "</a></p></td></tr>";
$lasthistory = ScoresheetHistoryList($gameId, 1);
if (!empty($lasthistory)) {
    echo "<tr><td colspan='2'><p><a href='?view=user/scoresheethistory&amp;game=$gameId'>" . _("Scoresheet history") . "</a></p>"
        . "<p><em>" . sprintf(_("Last changed: %s"), utf8entities(DefTimeFormat($lasthistory[0]['time']))) . "</em></p></td></tr>";
}
echo "</table>\n";

//scores
$style_left = "border-left-style:solid;border-left-width:1px;border-left-color:#000000;";
$style_left .= "border-right-style:dashed;border-right-width:1px;border-right-color:#E0E0E0;";
$style_left .= "border-top-style:solid;border-top-width:1px;border-top-color:#000000;";
$style_left .= "border-bottom-style:solid;border-bottom-width:1px;border-bottom-color:#000000;";

$style_mid = "border-top-style:solid;border-top-width:1px;border-top-color:#000000;";
$style_mid .= "border-bottom-style:solid;border-bottom-width:1px;border-bottom-color:#000000;";
$style_mid .= "border-left-style:dashed;border-left-width:1px;border-left-color:#E0E0E0;";
$style_mid .= "border-right-style:dashed;border-right-width:1px;border-right-color:#E0E0E0;";

$style_right = "border-right-style:solid;border-right-width:1px;border-right-color:#000000;";
$style_right .= "border-top-style:solid;border-top-width:1px;border-top-color:#000000;";
$style_right .= "border-bottom-style:solid;border-bottom-width:1px;border-bottom-color:#000000;";
$style_right .= "border-left-style:dashed;border-left-width:1px;border-left-color:#E0E0E0;";

echo "</td><td>";
echo "<table style='border-collapse:collapse' cellspacing='0' cellpadding='2' border='0'>\n";
echo "<tr><th style='background-color:#FFFFFF;border-style:none;border-width:0;border-color:#FFFFFF'></th>";
echo "<th style='$style_left'>" . $homeshortname . "</th><th style='$style_mid'>" . $visitorshortname . "</th>";
echo "<th style='$style_mid'>" . _("Assist") . "</th><th style='$style_mid'>" . _("Scorer") . "</th>";
if (!$hideTimeOnScoresheet) {
    echo "<th style='$style_mid'>" . _("Time") . "</th>";
}
echo "<th style='$style_right'>" . _("Score") . "</th></tr>\n";

$scores = GameGoals($gameId);
if ($repopulate) {
    $scores = $scoreRows;
}

$i = 0;
foreach ($scores as $row) {

    echo "<tr>";
    echo "<td class='center' style='width: 25px;color:#B0B0B0;'>", $i + 1, "</td>\n";

    if (intval($row['ishomegoal'])) {
        echo "<td style='width:40px;$style_left' class='center' onclick=\"clickButton('hteam$i');\"><input onclick=\"updateScores($i);\" id='hteam$i' name='team$i' type='radio' checked='checked' value='H' /></td>";
        echo "<td style='width:40px;$style_mid' class='center' onclick=\"clickButton('ateam$i');\"><input onclick=\"updateScores($i);\" id='ateam$i' name='team$i' type='radio' value='A' /></td>";
    } else {
        echo "<td style='width:40px;$style_left' class='center' onclick=\"clickButton('hteam$i');\"><input onclick=\"updateScores($i);\" id='hteam$i' name='team$i' type='radio' value='H' /></td>";
        echo "<td style='width:40px;$style_mid' class='center' onclick=\"clickButton('ateam$i');\"><input onclick=\"updateScores($i);\" id='ateam$i' name='team$i' type='radio' checked='checked' value='A' /></td>";
    }

    if (intval($row['iscallahan'])) {
        $n = !empty($row['postedpass']) ? $row['postedpass'] : "XX";
    } else {
        if (array_key_exists('postedpass', $row)) {
            $n = $row['postedpass'];
        } else {
            $n = PlayerNumber($row['assist'], $gameId);
            if ($n < 0) {
                $n = "";
            }
        }
    }
    echo "<td class='center' style='width:50px;$style_mid'><input class='input' onkeyup=\"validNumberX(this);\" inputmode='text' pattern='[0-9xX]*' id='pass$i' name='pass$i' maxlength='3' size='4' value='" . utf8entities($n) . "'/></td>";

    if (array_key_exists('postedgoal', $row)) {
        $n = $row['postedgoal'];
    } else {
        $n = PlayerNumber($row['scorer'], $gameId);
        if ($n < 0) {
            $n = "";
        }
    }

    echo "<td class='center' style='width:50px;$style_mid'><input class='input' onkeyup=\"validNumber(this);\" inputmode='numeric' pattern='[0-9]*' id='goal$i' name='goal$i' maxlength='2' size='3' value='" . utf8entities($n) . "'/></td>";
    if (!$hideTimeOnScoresheet) {
        echo "<td style='width:60px;$style_mid'><input class='input' onkeyup=\"validTime(this);\" inputmode='decimal' pattern='[0-9.,:;]*' id='time$i' name='time$i' maxlength='8' size='8' value='" . utf8entities(array_key_exists('postedtime', $row) ? $row['postedtime'] : SecToMin($row['time'])) . "'/></td>";
    }
    echo "<td class='center' style='width:60px;$style_right'><input class='fakeinput center' id='sit$i' name='sit$i' size='7' disabled='disabled'
	value='" . utf8entities($row['homescore']) . " - " . $row['visitorscore'] . "'/></td>";

    echo "</tr>\n";
    $i++;
}

for ($i; $i < $maxscores; $i++) {
    echo "<tr>";
    echo "<td class='center' style='width:25px;color:#B0B0B0;'>", $i + 1, "</td>\n";
    echo "<td class='center' style='width:40px;$style_left' onclick=\"clickButton('hteam$i');\"><input onclick=\"updateScores($i);\" id='hteam$i' name='team$i' type='radio' value='H' /></td>";
    echo "<td class='center' style='width:40px;$style_mid' onclick=\"clickButton('ateam$i');\"><input onclick=\"updateScores($i);\" id='ateam$i' name='team$i' type='radio' value='A' /></td>";
    echo "<td class='center' style='width:50px;$style_mid'><input class='input' onkeyup=\"validNumberX(this);\" inputmode='text' pattern='[0-9xX]*' id='pass$i' name='pass$i' size='3' maxlength='2'/></td>";
    echo "<td  class='center' style='width:50px;$style_mid'><input class='input' onkeyup=\"validNumber(this);\" inputmode='numeric' pattern='[0-9]*' id='goal$i' name='goal$i' size='3' maxlength='2'/></td>";
    if (!$hideTimeOnScoresheet) {
        echo "<td style='width:60px;$style_mid'><input class='input' onkeyup=\"validTime(this);\" inputmode='decimal' pattern='[0-9.,:;]*' id='time$i' name='time$i' maxlength='8' size='8'/></td>";
    }
    echo "<td class='center' style='width:60px;$style_right'><input class='fakeinput center' id='sit$i' name='sit$i' size='7' disabled='disabled'/></td>";
    echo "</tr>\n";
}
echo "</table>\n";
echo "</td></tr></table></form>\n";

foreach ($errIds as $id) {
    echo "<script type=\"text/javascript\">highlightError(\"$id\");</script>";
}

//common end
contentEnd();
pageEnd();
ob_end_flush();
?>
