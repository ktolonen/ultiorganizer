<?php

include_once __DIR__ . '/auth.php';
include_once 'lib/season.functions.php';
include_once 'lib/team.functions.php';
include_once 'lib/club.functions.php';
include_once 'lib/pool.functions.php';
include_once 'lib/series.functions.php';
include_once 'lib/data.functions.php';
$LAYOUT_ID = DBEQUALIZER;
$title = _("Database equalization");
$filter = 'teams';
$baseurl = "?view=admin/dbequalize";
$html = "";
$result = "";

if (!isSuperAdmin()) {
    Forbidden(isset($_SESSION['uid']) ? $_SESSION['uid'] : 'anonymous');
}


if (!empty($_GET["filter"])) {
    $filter = $_GET["filter"];
} elseif (!empty($_POST["filter"])) {
    $filter = $_POST["filter"];
}
if (!in_array($filter, ['teams', 'clubs', 'pools', 'series', 'profiles', 'orphans'], true)) {
    $filter = 'teams';
}

$reference = is_string($_GET['reference'] ?? null) ? $_GET['reference'] : '';
$page = filter_var($_GET['page'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]) ?: 0;
if ($filter === 'orphans' && isset($_POST['cleanorphans'])) {
    $expected = $_SESSION['orphanCleanupToken'] ?? '';
    $submitted = $_POST['orphanCleanupToken'] ?? '';
    if ($expected === '' || !is_string($submitted) || !hash_equals($expected, $submitted)) {
        $result .= "<p class='warning'>" . _("Deletion failed.") . "</p>";
    } else {
        unset($_SESSION['orphanCleanupToken']);
        $all = $_POST['cleanorphans'] === 'all';
        $selected = $all ? null : (is_array($_POST['rows'] ?? null) ? $_POST['rows'] : []);
        $count = CleanDatabaseOrphans($reference, $selected);
        if ($all) {
            $page = 0;
        }
        $result .= "<p>" . sprintf(_("Cleaned up %d orphan rows."), $count) . "</p>";
    }
} elseif (isset($_POST['deleteorphan']) && isSuperAdmin() && $filter == 'profiles') {
    $deleted = DBRunTransaction(fn() => DeleteUnreferencedPlayerProfiles());
    $orphanCount = count($deleted);

    if ($orphanCount > 0) {
        foreach ($deleted as $profile) {
            DeleteProfileUpload('players', $profile['profile_id'], $profile['profile_image']);
        }
        $result .= "<p>" . sprintf(_("Deleted %d orphan profiles"), $orphanCount) . "</p>";
    } else {
        $result .= "<p>" . _("No orphan profiles found") . "</p>";
    }
    $result .= "<hr/>";
} elseif (isset($_POST['mergeprofiles']) && !empty($_POST['ids']) && isSuperAdmin() && $filter === 'profiles') {
    $selectedIds = array_map('intval', $_POST['ids']);
    $idList = array_filter($selectedIds, function ($value) {
        return $value > 0;
    });

    if (!empty($idList)) {
        // Load all duplicate profiles (same firstname+lastname) with reference counts.
        $duplicates = DBQuery("
			SELECT pr.profile_id, pr.firstname, pr.lastname,
			       COALESCE(ps.cnt, 0) AS stats_refs,
			       COALESCE(p.cnt, 0) AS player_refs
			FROM uo_player_profile pr
			JOIN (
				SELECT LOWER(firstname) AS fn, LOWER(lastname) AS ln
				FROM uo_player_profile
				WHERE firstname IS NOT NULL AND lastname IS NOT NULL
				GROUP BY fn, ln
				HAVING COUNT(*) > 1
			) dup ON dup.fn = LOWER(pr.firstname) AND dup.ln = LOWER(pr.lastname)
			LEFT JOIN (SELECT profile_id, COUNT(*) AS cnt FROM uo_player_stats GROUP BY profile_id) ps ON ps.profile_id = pr.profile_id
			LEFT JOIN (SELECT profile_id, COUNT(*) AS cnt FROM uo_player GROUP BY profile_id) p ON p.profile_id = pr.profile_id
		");

        $groups = [];
        while ($row = mysqli_fetch_assoc($duplicates)) {
            $key = strtolower($row['firstname']) . '|' . strtolower($row['lastname']);
            $row['total_refs'] = (int) $row['stats_refs'] + (int) $row['player_refs'];

            if (!array_key_exists($key, $groups)) {
                $groups[$key] = [
                    'keep' => null,
                    'rows' => [],
                ];
            }

            // Pick the keep-id with the highest total refs (then stats refs, then lowest profile_id for determinism).
            if (
                $groups[$key]['keep'] === null
                || $row['total_refs'] > $groups[$key]['keep']['total_refs']
                || ($row['total_refs'] == $groups[$key]['keep']['total_refs'] && $row['stats_refs'] > $groups[$key]['keep']['stats_refs'])
                || ($row['total_refs'] == $groups[$key]['keep']['total_refs'] && $row['stats_refs'] == $groups[$key]['keep']['stats_refs'] && $row['profile_id'] < $groups[$key]['keep']['profile_id'])
            ) {
                $groups[$key]['keep'] = $row;
            }

            $groups[$key]['rows'][] = $row;
        }

        $selectedLookup = array_flip($selectedIds);

        foreach ($groups as $groupKey => $data) {
            $keep = $data['keep'];

            foreach ($data['rows'] as $row) {
                if (!array_key_exists($row['profile_id'], $selectedLookup)) {
                    continue;
                }
                if ($row['profile_id'] == $keep['profile_id']) {
                    continue;
                }

                $fromId = (int) $row['profile_id'];
                $keepId = (int) $keep['profile_id'];
                $playersMoved = (int) DBQueryToValue(sprintf("SELECT COUNT(*) FROM uo_player WHERE profile_id=%d", $fromId));
                $statsMoved = (int) DBQueryToValue(sprintf("SELECT COUNT(*) FROM uo_player_stats WHERE profile_id=%d", $fromId));

                DBQuery(sprintf("UPDATE uo_player SET profile_id=%d WHERE profile_id=%d", $keepId, $fromId));
                DBQuery(sprintf("UPDATE uo_player_stats SET profile_id=%d WHERE profile_id=%d", $keepId, $fromId));

                $result .= "<p>" . _("Profile") . " " . utf8entities($fromId) . " --> " . utf8entities($keepId) . " (" . utf8entities($row['firstname']) . " " . utf8entities($row['lastname']) . "): " . sprintf(_("moved %d players, %d stats"), $playersMoved, $statsMoved) . "</p>";
            }
        }
    }

    $result .= "<hr/>";
} elseif ($filter !== 'orphans' && isset($_POST['rename']) && !empty($_POST['ids']) && isSuperAdmin()) {
    $ids = $_POST["ids"];
    $name = $_POST["newname"];
    foreach ($ids as $id) {
        if ($filter == 'teams') {
            $result .= "<p>" . utf8entities(TeamName($id)) . " --> " . utf8entities($name) . "</p>";
            SetTeamName($id, $name);
        } elseif ($filter == 'clubs') {
            if ($id != $name) {
                $result .= "<p>" . utf8entities(ClubName($id)) . " --> " . utf8entities(ClubName($name)) . "</p>";
                $teams = TeamListAll();
                while ($team = mysqli_fetch_assoc($teams)) {
                    if ($team['club'] == $id) {
                        SetTeamOwner($team['team_id'], $name);
                    }
                }
                if (CanDeleteClub($id)) {
                    $result .= "<p>" . utf8entities(ClubName($id)) . " " . _("removed") . "</p>";
                    RemoveClub($id);
                } else {
                    $result .= "<p class='warning'>" . utf8entities(ClubName($id)) . " " . _("cannot delete") . "</p>";
                }
            }
        } elseif ($filter == 'pools') {
            $result .= "<p>" . utf8entities(PoolName($id)) . " --> " . utf8entities($name) . "</p>";
            SetPoolName($id, $name);
        } elseif ($filter == 'series') {
            $result .= "<p>" . utf8entities(SeriesName($id)) . " --> " . utf8entities($name) . "</p>";
            SetSeriesName($id, $name);
        }
    }
    $result .= "<hr/>";
} elseif ($filter !== 'orphans' && isset($_POST['remove']) && !empty($_POST['ids']) && isSuperAdmin()) {
    $ids = $_POST["ids"];
    $type = $_POST["filter"];
    $name = $_POST["newname"];
    foreach ($ids as $id) {
        if ($filter == 'teams') {
            $label = TeamName($id);
            if ($label !== null && DeleteTeam($id)) {
                $result .= "<p>" . utf8entities($label) . " " . _("removed") . "</p>";
            } else {
                $result .= "<p class='warning'>" . utf8entities(TeamName($id)) . " " . _("cannot delete") . "</p>";
            }
        } elseif ($filter == 'clubs') {
            $label = ClubName($id);
            if ($label !== null && RemoveClub($id)) {
                $result .= "<p>" . utf8entities($label) . " " . _("removed") . "</p>";
            } else {
                $result .= "<p class='warning'>" . utf8entities(ClubName($id)) . " " . _("cannot delete") . "</p>";
            }
        } elseif ($filter == 'pools') {
            $label = PoolName($id);
            if ($label !== null && DeletePool($id)) {
                $result .= "<p>" . utf8entities($label) . " " . _("removed") . "</p>";
            } else {
                $result .= "<p class='warning'>" . utf8entities(PoolName($id)) . " " . _("cannot delete") . "</p>";
            }
        } elseif ($filter == 'series') {
            $label = SeriesName($id);
            if ($label !== null && DeleteSeries($id)) {
                $result .= "<p>" . utf8entities($label) . " " . _("removed") . "</p>";
            } else {
                $result .= "<p class='warning'>" . utf8entities(SeriesName($id)) . " " . _("cannot delete") . "</p>";
            }
        }
    }
    $result .= "<hr/>";
}

pageTopHeadOpen($title);
include 'script/common.js.inc';
pageTopHeadClose($title);
leftMenu($LAYOUT_ID);
contentStart();
$html .= $result;
$filters = [
    'teams' => _("Teams"),
    'clubs' => _("Clubs"),
    'pools' => _("Pools"),
    'series' => _("Division"),
    'profiles' => _("Profiles"),
    'orphans' => _("Orphan check"),
];
$html .= "<div class='grouplinks'>";
foreach ($filters as $key => $label) {
    $class = $key === $filter ? 'groupinglink current' : 'groupinglink';
    $current = $key === $filter ? " aria-current='page'" : '';
    $html .= "<a class='$class'$current href='" . utf8entities($baseurl) . "&amp;filter=$key'>" . utf8entities($label) . "</a> ";
}
$html .= "</div>\n";

if ($filter === 'orphans') {
    $orphanUrl = $baseurl . '&filter=orphans';
    $html .= "<h2>" . _("Orphan check") . "</h2>";
    $details = $reference === '' ? null : DatabaseOrphanRows($reference, $page);
    if ($details === null) {
        $html .= "<p>" . _("Select a nonzero count to inspect its rows.") . "</p>";
        $html .= "<table><thead><tr><th>" . _("Reference") . "</th><th>" . _("Rows") . "</th></tr></thead><tbody>";
        foreach (DatabaseOrphanCounts() as $row) {
            $count = (int) $row['row_count'];
            $countUrl = $orphanUrl . '&reference=' . rawurlencode($row['reference_name']);
            $html .= "<tr><td>" . utf8entities($row['reference_name']) . "</td><td class='right'>"
                . ($count > 0 ? "<a href='" . utf8entities($countUrl) . "'>$count</a>" : '0') . "</td></tr>";
        }
        $html .= "</tbody></table>";
    } else {
        $detailUrl = $orphanUrl . '&reference=' . rawurlencode($reference);
        $html .= "<p><a href='" . utf8entities($orphanUrl) . "'>" . _("Back") . "</a></p>";
        $category = $details['record'] . ' / ' . ($details['target'] === null
            ? $details['issue']
            : sprintf(_("Missing reference: %s"), $details['target']));
        $html .= "<h3>" . utf8entities($category) . "</h3>";
        $canClean = in_array(true, array_map(fn($row) => (bool) $row['can_clean'], $details['rows']), true);
        $clearsFollower = $details['action'] === 'follower';
        $formUrl = utf8entities($detailUrl . "&page=$page");
        $token = '';
        if ($canClean || $details['eligible_count'] > 0) {
            $_SESSION['orphanCleanupToken'] ??= bin2hex(random_bytes(16));
            $token = "<input type='hidden' name='orphanCleanupToken' value='" . utf8entities($_SESSION['orphanCleanupToken']) . "'/>";
        }
        $actionNote = match ($details['action']) {
            'follower' => _("Cleanup clears the following pool reference and keeps the pool."),
            'profile' => _("Cleanup deletes the unreferenced player profile and its uploaded profile image."),
            'url' => _("Cleanup deletes the link only if no game media entry uses it."),
            default => '',
        };
        if ($actionNote !== '' && $details['rows'] !== []) {
            $html .= "<p>" . utf8entities($actionNote) . "</p>";
        }
        if ($details['eligible_count'] > 0) {
            $confirmAll = utf8entities(json_encode(implode("\n\n", array_filter([
                $category . " (" . $details['eligible_count'] . ")",
                $clearsFollower
                    ? _("Clear all eligible stale references in this category across all pages?")
                    : _("Delete all eligible orphan rows in this category across all pages?"),
                $actionNote,
            ]))));
            $label = $clearsFollower ? _("Clear all eligible references") : _("Delete all eligible rows");
            $html .= "<form method='post' action='$formUrl' onsubmit='return confirm($confirmAll)'>$token"
                . "<p><button class='button' type='submit' name='cleanorphans' value='all'>"
                . utf8entities($label) . " (" . $details['eligible_count'] . ")</button></p></form>";
        }
        if ($details['rows'] === []) {
            $html .= "<p>" . _("No orphan rows found.") . "</p>";
        } elseif (!$canClean) {
            $html .= "<p>" . _("These rows require manual review.") . "</p>";
        } else {
            $confirm = utf8entities(json_encode(implode("\n\n", array_filter([
                $clearsFollower ? _("Clear the selected stale references?") : _("Delete the selected orphan rows?"),
                $actionNote,
            ]))));
            $html .= "<form id='orphan-rows' method='post' action='$formUrl' onsubmit='"
                . "var rows = this.querySelectorAll(&quot;input[data-orphan-row]:checked&quot;);"
                . " if (!rows.length) return false;"
                . " var examples = [];"
                . " for (var i = 0; i < Math.min(rows.length, 3); i++) examples.push(rows[i].labels[0].innerText);"
                . " if (rows.length > examples.length) examples.push(&quot;&hellip;&quot;);"
                . " return confirm(" . utf8entities(json_encode($category))
                . " + &quot; (&quot; + rows.length + &quot;)\\n\\n&quot; + examples.join(&quot;\\n\\n&quot;)"
                . " + &quot;\\n\\n&quot; + $confirm);'>$token";
            $label = $clearsFollower ? _("Clear selected references") : _("Delete selected");
            $html .= "<p><button class='button' type='submit' name='cleanorphans' value='1'>" . $label . "</button></p>";
        }
        if ($details['rows'] !== []) {
            $html .= "<table><thead><tr>";
            if ($canClean) {
                $html .= "<th><input type='checkbox' aria-label='" . utf8entities(_("Select all")) . "' onclick="
                    . '"var rows = this.form.querySelectorAll(\'input[data-orphan-row]\');'
                    . ' for (var i = 0; i < rows.length; i++) rows[i].checked = this.checked;" /></th>';
            }
            $html .= "<th>" . _("Record") . "</th></tr></thead><tbody>";
            foreach ($details['rows'] as $index => $row) {
                $eligible = (bool) $row['can_clean'];
                unset($row['can_clean']);
                $preview = $details['previews'][$index];
                $fields = [];
                foreach ($preview['fields'] as [$label, $value, $name]) {
                    if ($name !== null && $name !== '') {
                        $value = U_($name) . ($value === null ? '' : " ($value)");
                    }
                    $fields[] = utf8entities($label . ' ' . $value);
                }
                $html .= "<tr>";
                if ($canClean) {
                    $html .= "<td>";
                    if ($eligible) {
                        $html .= "<input type='checkbox' id='orphan-row-$index' name='rows[]' data-orphan-row value='"
                            . utf8entities(json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE)) . "'/>";
                    }
                    $html .= "</td>";
                }
                $lines = [];
                if ($preview['title'] !== $details['record'] || $fields === []) {
                    $lines[] = "<strong>" . utf8entities($preview['title']) . "</strong>";
                }
                if ($fields !== []) {
                    $lines[] = implode(' &middot; ', $fields);
                }
                if ($preview['missing'] !== null) {
                    [$label, $value] = $preview['missing'];
                    $lines[] = utf8entities(sprintf(_("Missing reference: %s"), $label . ' ' . $value));
                }
                if ($canClean && !$eligible) {
                    $lines[] = _("Requires manual review");
                }
                $text = implode('<br/>', $lines);
                $html .= "<td>" . ($eligible ? "<label for='orphan-row-$index'>$text</label>" : $text) . "</td></tr>";
            }
            $html .= "</tbody></table>";
        }
        if ($canClean) {
            $html .= "</form>";
        }
        if ($page > 0) {
            $html .= "<a href='" . utf8entities($detailUrl . '&page=' . ($page - 1)) . "'>" . _("Previous") . "</a> ";
        }
        if ($details['more']) {
            $html .= "<a href='" . utf8entities($detailUrl . '&page=' . ($page + 1)) . "'>" . _("Next") . "</a>";
        }
    }
    echo $html;
    contentEnd();
    pageEnd();
    return;
}

$html .=  "<form id='ids' method='post' action='" . utf8entities($baseurl) . "'>\n";

if ($filter == 'clubs') {
    $html .=  "<p>" . _("Club to keep") . ":\n";
    //$html .=  "<input class='input' size='50' name='newname' value=''/></p>";
    $html .=  "<select class='dropdown' name='newname'>";
    $clubs = ClubList();
    foreach ($clubs as $row) {
        $html .= "<option class='dropdown' value='" . utf8entities($row['club_id']) . "'>" . utf8entities($row['name']) . "</option>";
    }
    $html .=  "</select></p>";
    $html .= "<p><input class='button' type='submit' name='rename' value='" . _("Join selected") . "'/>";
} elseif ($filter == 'profiles') {
    $html .=  "<p>" . _("Merge selected duplicate profiles into the most referred (stats + players) profile with the same name.") . "</p>";
    $html .= "<p><input class='button' type='submit' name='mergeprofiles' value='" . _("Merge selected profiles into the most referred profile") . "'/>";
    $html .= "<input class='button' type='submit' name='deleteorphan' value='" . _("Delete orphan profiles") . "'/>";
} else {
    $html .=  "<p>" . _("New name") . ":\n";
    $html .=  "<input class='input' size='50' name='newname' value=''/></p>";
    $html .= "<p><input class='button' type='submit' name='rename' value='" . _("Rename selected") . "'/>";
}
if ($filter != 'profiles') {
    $html .= "<input class='button' type='submit' name='remove' value='" . _("Delete selected") . "'/>";
}
$html .= "<input class='button' type='reset' value='" . _("Clear") . "'/>";
$html .= "<input class='button' type='button' name='back'  value='" . _("Return") . "' onclick=\"window.location.href='?view=admin/dbadmin'\"/></p>";

$html .= "<table><tr><th><input type='checkbox' onclick='checkAll(\"ids\");'/></th>";
$prevname = "";
$prevseries = "";
$counter = 0;

if ($filter == 'teams') {
    $teams = TeamListAll();
    $html .= "<th>" . _("Team") . "</th><th>" . _("Division") . "</th><th>" . _("Club") . "</th><th>" . _("Event") . "</th></tr>\n";
    while ($team = mysqli_fetch_assoc($teams)) {
        if ($prevname != $team['name'] || $prevseries != $team['seriesname']) {
            $counter++;
            $prevname = $team['name'];
            $prevseries = $team['seriesname'];
        }
        if ($counter % 2) {
            $html .= "<tr class='highlight'>";
        } else {
            $html .= "<tr>";
        }

        $html .= "<td><input type='checkbox' name='ids[]' value='" . utf8entities($team['team_id']) . "'/></td>";
        $html .= "<td><b>" . utf8entities($team['name']) . "</b></td>";
        $html .= "<td>" . utf8entities($team['seriesname']) . "</td>";
        $html .= "<td>" . utf8entities($team['clubname']) . "</td>";
        $html .= "<td>" . utf8entities($team['seasonname']) . "</td>";
        $html .= "</tr>\n";
    }
} elseif ($filter == 'clubs') {
    $clubs = ClubList();
    $html .= "<th>" . _("Name") . "</th><th>" . _("Teams") . "</th></tr>\n";
    foreach ($clubs as $club) {
        if ($prevname != $club['name']) {
            $counter++;
            $prevname = $club['name'];
        }
        if ($counter % 2) {
            $html .= "<tr class='highlight'>";
        } else {
            $html .= "<tr>";
        }

        $html .= "<td><input type='checkbox' name='ids[]' value='" . utf8entities($club['club_id']) . "'/></td>";
        $html .= "<td><b>" . utf8entities($club['name']) . "</b></td>";
        $html .= "<td class='center'>" . ClubNumOfTeams($club['club_id']) . "</td>";
        $html .= "</tr>\n";
    }
} elseif ($filter == 'pools') {
    $pools = PoolListAll();
    $html .= "<th>" . _("Name") . "</th><th>" . _("Division") . "</th><th>" . _("Event") . "</th></tr>\n";
    while ($pool = mysqli_fetch_assoc($pools)) {
        if ($prevname != $pool['name']) {
            $counter++;
            $prevname = $pool['name'];
        }
        if ($counter % 2) {
            $html .= "<tr class='highlight'>";
        } else {
            $html .= "<tr>";
        }

        $html .= "<td><input type='checkbox' name='ids[]' value='" . utf8entities($pool['pool_id']) . "'/></td>";
        $html .= "<td><b>" . utf8entities($pool['name']) . "</b></td>";
        $html .= "<td>" . utf8entities($pool['seriesname']) . "</td>";
        $html .= "<td>" . utf8entities($pool['seasonname']) . "</td>";
        $html .= "</tr>\n";
    }
} elseif ($filter == 'series') {
    $series = Series();
    $html .= "<th>" . _("Name") . "</th><th>" . _("Event") . "</th></tr>\n";
    while ($row = mysqli_fetch_assoc($series)) {
        if ($prevname != $row['name']) {
            $counter++;
            $prevname = $row['name'];
        }
        if ($counter % 2) {
            $html .= "<tr class='highlight'>";
        } else {
            $html .= "<tr>";
        }

        $html .= "<td><input type='checkbox' name='ids[]' value='" . utf8entities($row['series_id']) . "'/></td>";
        $html .= "<td><b>" . utf8entities($row['name']) . "</b></td>";
        $html .= "<td>" . utf8entities($row['seasonname']) . "</td>";
        $html .= "</tr>\n";
    }
} elseif ($filter == 'profiles') {
    $duplicates = DBQuery("
			SELECT pr.profile_id, pr.firstname, pr.lastname,
			       COALESCE(ps.cnt, 0) AS stats_refs,
			       COALESCE(p.cnt, 0) AS player_refs
			FROM uo_player_profile pr
			JOIN (
				SELECT LOWER(firstname) AS fn, LOWER(lastname) AS ln
				FROM uo_player_profile
				WHERE firstname IS NOT NULL AND lastname IS NOT NULL
				GROUP BY fn, ln
				HAVING COUNT(*) > 1
			) dup ON dup.fn = LOWER(pr.firstname) AND dup.ln = LOWER(pr.lastname)
			LEFT JOIN (SELECT profile_id, COUNT(*) AS cnt FROM uo_player_stats GROUP BY profile_id) ps ON ps.profile_id = pr.profile_id
			LEFT JOIN (SELECT profile_id, COUNT(*) AS cnt FROM uo_player GROUP BY profile_id) p ON p.profile_id = pr.profile_id
			ORDER BY pr.firstname, pr.lastname, pr.profile_id
		");

    $groups = [];
    while ($row = mysqli_fetch_assoc($duplicates)) {
        $key = strtolower($row['firstname']) . '|' . strtolower($row['lastname']);
        $row['total_refs'] = (int) $row['stats_refs'] + (int) $row['player_refs'];

        if (!array_key_exists($key, $groups)) {
            $groups[$key] = [
                'keep' => null,
                'rows' => [],
            ];
        }

        if (
            $groups[$key]['keep'] === null
            || $row['total_refs'] > $groups[$key]['keep']['total_refs']
            || ($row['total_refs'] == $groups[$key]['keep']['total_refs'] && $row['stats_refs'] > $groups[$key]['keep']['stats_refs'])
            || ($row['total_refs'] == $groups[$key]['keep']['total_refs'] && $row['stats_refs'] == $groups[$key]['keep']['stats_refs'] && $row['profile_id'] < $groups[$key]['keep']['profile_id'])
        ) {
            $groups[$key]['keep'] = $row;
        }

        $groups[$key]['rows'][] = $row;
    }

    if (empty($groups)) {
        $html .= "<th>" . _("Profile ID") . "</th><th>" . _("Name") . "</th><th>" . _("Stats refs") . "</th><th>" . _("Player refs") . "</th><th>" . _("Total refs") . "</th><th>" . _("Keep") . "</th></tr>\n";
        $html .= "<tr><td colspan='7'>" . _("No duplicate profiles found") . "</td></tr>";
    } else {
        $html .= "<th>" . _("Profile ID") . "</th><th>" . _("Name") . "</th><th>" . _("Stats refs") . "</th><th>" . _("Player refs") . "</th><th>" . _("Total refs") . "</th><th>" . _("Keep") . "</th></tr>\n";
        foreach ($groups as $group) {
            $counter++;
            $keepId = $group['keep']['profile_id'];
            foreach ($group['rows'] as $row) {
                $profileId = (int) $row['profile_id'];
                $profileUrl = "index.php?view=user/playerprofile&profile=" . $profileId;
                $name = trim($row['firstname'] . " " . $row['lastname']);
                if ($name === "") {
                    $name = "-";
                }
                if ($counter % 2) {
                    $html .= "<tr class='highlight'>";
                } else {
                    $html .= "<tr>";
                }
                $html .= "<td><input type='checkbox' name='ids[]' value='" . utf8entities($row['profile_id']) . "'/></td>";
                $html .= "<td><a href='" . utf8entities($profileUrl) . "'>" . utf8entities($profileId) . "</a></td>";
                $html .= "<td><b>" . utf8entities($name) . "</b></td>";
                $html .= "<td>" . utf8entities($row['stats_refs']) . "</td>";
                $html .= "<td>" . utf8entities($row['player_refs']) . "</td>";
                $html .= "<td>" . utf8entities($row['total_refs']) . "</td>";
                if ($row['profile_id'] == $keepId) {
                    $html .= "<td><b>" . _("Keep (most referred)") . "</b></td>";
                } else {
                    $html .= "<td>" . sprintf(_("-> %d"), $keepId) . "</td>";
                }
                $html .= "</tr>\n";
            }
        }
    }
}

$html .= "</table>\n";
$html .= "<div><input type='hidden' id='filter' name='filter' value='$filter'/></div>\n";
$html .= "</form>\n";
echo $html;
contentEnd();
pageEnd();
