<?php

include_once __DIR__ . '/auth.php';
$html = "";

$gameId = scorekeeperRequestGameId();
$_SESSION['game'] = $gameId;

$ratioError = "";
if (isset($_POST['save'])) {
    if (isset($_POST['mixed_ratio_opening'])) {
        $opening = $_POST['mixed_ratio_opening'];
        $expected = $_POST['shown_mixed_ratio'] ?? false;
        if (!GameSetMixedRatioOpening(
            $gameId,
            $opening === '' ? null : $opening,
            $expected === '' ? null : $expected,
            (int) ($_POST['shown_mixed_players'] ?? 0),
        )) {
            $ratioError = "<p class='warning'>" . _("Could not save the opening ratio. Review the current settings and try again.") . "</p>";
        }
    }
    if ($ratioError === "") {
        $starting = $_POST['team'] ?? null;
        if ($starting === "H") {
            GameSetStartingTeam($gameId, 1);
        } elseif ($starting === "V") {
            GameSetStartingTeam($gameId, 0);
        }
        header("location:?view=addscoresheet&game=" . $gameId);
        exit;
    }
}

$game_result = GameResult($gameId);
$ratio = GameMixedRatio($game_result);
$offence = match (GameIsFirstOffenceHome($gameId)) {
    1 => 'H',
    0 => 'V',
    default => '',
};

$html .= "<div data-role='header'>\n";
$html .= "<h1>" . _("First offence") . ": " . utf8entities($game_result['hometeamname']) . " - " . utf8entities($game_result['visitorteamname']) . "</h1>\n";
$html .= "</div><!-- /header -->\n\n";

$html .= "<div data-role='content'>\n";
$html .= $ratioError;

$html .= "<form action='?view=addfirstoffence&amp;game=" . $gameId . "' method='post' data-ajax='false'>\n";
$html .= "<label for='starting_team'>" . _("Starting team on offence") . "</label>"
    . "<select id='starting_team' name='team'>";
$placeholderSelection = $offence === '' ? " selected='selected'" : "";
$html .= "<option value='' disabled$placeholderSelection>" . _("Not specified") . "</option>";
foreach (['H' => $game_result['hometeamname'], 'V' => $game_result['visitorteamname']] as $value => $name) {
    $selected = $offence === $value ? " selected='selected'" : "";
    $html .= "<option value='$value'$selected>" . utf8entities($name) . "</option>";
}
$html .= "</select>";
if ($ratio !== null) {
    $html .= "<input type='hidden' name='shown_mixed_ratio' value='" . utf8entities($ratio['opening'] ?? '') . "'/>"
        . "<input type='hidden' name='shown_mixed_players' value='" . $ratio['players'] . "'/>"
        . "<label for='mixed_ratio_opening'>" . _("Opening ratio") . "</label>"
        . "<select id='mixed_ratio_opening' name='mixed_ratio_opening'>";
    foreach (['' => _("Not specified"), 'F' => GameMixedRatioText($ratio['players'], 'F'), 'M' => GameMixedRatioText($ratio['players'], 'M')] as $value => $text) {
        $selected = ($ratio['opening'] ?? '') === $value ? " selected='selected'" : "";
        $html .= "<option value='$value'$selected>" . utf8entities($text) . "</option>";
    }
    $html .= "</select>";
}
$html .= "<input type='submit' name='save' data-ajax='false' value='" . _("Save") . "'/>";
$html .= "<a class='back-score-button' href='?view=addscoresheet&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Back to scoresheet") . "</a>";
$html .= "</form>";
$html .= "</div><!-- /content -->\n\n";

echo $html;
