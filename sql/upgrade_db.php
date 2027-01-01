<?php

require_once __DIR__ . '/../lib/include_only.guard.php';
denyDirectFileAccess(__FILE__);

include_once $include_prefix . 'lib/common.functions.php';
include_once $include_prefix . 'lib/image.functions.php';
include_once $include_prefix . 'lib/logging.functions.php';
include_once $include_prefix . 'lib/statistical.functions.php';

function upgrade46() {}

function upgrade47()
{
    addColumn('uo_reservation', 'season', 'varchar(10) default NULL');

    $results = runQuery("SELECT DISTINCT pr.id, ser.season
			FROM uo_reservation pr
			LEFT JOIN uo_game pp ON (pp.reservation=pr.id)
			LEFT JOIN uo_pool ps ON (pp.pool=ps.pool_id)
			LEFT JOIN uo_series ser ON (ps.series=ser.series_id)
			LEFT JOIN uo_location pl ON (pr.location=pl.id)");

    while ($row = mysqli_fetch_assoc($results)) {
        runQuery("UPDATE uo_reservation SET season='" . $row['season'] . "'
			WHERE id='" . $row['id'] . "'");
    }

    runQuery('INSERT INTO uo_setting (name, value) VALUES ("GameRSSEnabled", "false")');
}

function upgrade48() {}

function upgrade49()
{
    addColumn('uo_season', 'timezone', 'varchar(50) default NULL');
}

function upgrade50() {}

function upgrade51()
{
    addColumn('uo_urls', 'ordering', "varchar(2) default ''");
}

function upgrade52()
{
    addColumn('uo_pool', 'forfeitscore', 'int(10) DEFAULT NULL');
    addColumn('uo_pool', 'forfeitagainst', 'int(10) DEFAULT NULL');
    addColumn('uo_pooltemplate', 'forfeitscore', 'int(10) DEFAULT NULL');
    addColumn('uo_pooltemplate', 'forfeitagainst', 'int(10) DEFAULT NULL');
}

function upgrade53()
{
    if (!hasTable("uo_sms")) {
        runQuery("CREATE TABLE `uo_sms` (
		`sms_id` INT(10) NOT NULL AUTO_INCREMENT,
		`to1` INT(15) NOT NULL,
		`to2` INT(15) NULL DEFAULT NULL,
		`to3` INT(15) NULL DEFAULT NULL,
		`to4` INT(15) NULL DEFAULT NULL,
		`to5` INT(15) NULL DEFAULT NULL,
		`msg` VARCHAR(400) NULL DEFAULT NULL,
		`created` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
		`click_id` INT(10) NULL DEFAULT NULL,
		`sent` DATETIME NULL DEFAULT NULL,
		`delivered` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`sms_id`)
		)
		COLLATE='latin1_swedish_ci'
		ENGINE=MyISAM
		ROW_FORMAT=DEFAULT
		AUTO_INCREMENT=1000
		");
    }
}
function upgrade54()
{

    if (hasTable("pelik_jasenet") && !hasTable("uo_license")) {
        dropField("pelik_jasenet", "joukkue");
        dropField("pelik_jasenet", "email");
        dropField("pelik_jasenet", "uusi");
        renameTable("pelik_jasenet", "uo_license");
        renameField("uo_license", "sukunimi", "lastname");
        renameField("uo_license", "etunimi", "firstname");
        renameField("uo_license", "jasenmaksu", "membership");
        renameField("uo_license", "ultimate_lisenssi", "license");
        renameField("uo_license", "syntaika", "birthdate");
        renameField("uo_license", "nainen", "women");
        renameField("uo_license", "junnu", "junior");
        renameField("uo_license", "jasennumero", "accreditation_id");
        runQuery("ALTER TABLE uo_license MODIFY accreditation_id varchar(150)");
        runQuery("ALTER TABLE uo_license MODIFY ultimate tinyint(1) DEFAULT NULL");
        runQuery("ALTER TABLE uo_license MODIFY women tinyint(1) DEFAULT NULL");
        runQuery("ALTER TABLE uo_license MODIFY junior tinyint(1) DEFAULT NULL");
        runQuery("ALTER TABLE uo_license MODIFY membership smallint(5) DEFAULT NULL");
        runQuery("ALTER TABLE uo_license MODIFY license smallint(5) DEFAULT NULL");
        addColumn('uo_license', 'external_id', 'int(10) DEFAULT NULL');
        addColumn('uo_license', 'external_type', 'int(10) DEFAULT NULL');
        addColumn('uo_license', 'external_validity', 'int(10) DEFAULT NULL');
    } elseif (!hasTable("uo_license")) {
        runQuery("CREATE TABLE `uo_license` (
		  `lastname` varchar(255) DEFAULT NULL,
		  `firstname` varchar(255) DEFAULT NULL,
		  `membership` smallint(5) DEFAULT NULL,
		  `birthdate` datetime DEFAULT NULL,
		  `accreditation_id` varchar(150) DEFAULT NULL,
		  `ultimate` tinyint(1) DEFAULT NULL,
		  `women` tinyint(1) DEFAULT NULL,
		  `junior` tinyint(1) DEFAULT NULL,
		  `license` smallint(5) DEFAULT NULL,
		  `external_id` int(10) DEFAULT NULL,
		  `external_type` int(10) DEFAULT NULL,
		  `external_validity` int(10) DEFAULT NULL,
		  KEY `etunimi` (`lastname`),
		  KEY `sukunimi` (`firstname`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8;");
    }
}

function upgrade55()
{
    if (!hasColumn('uo_pool', 'follower')) {
        addColumn('uo_pool', 'follower', "int(10) DEFAULT NULL");
    }
}

function upgrade56()
{
    if (!hasColumn('uo_player_profile', 'email')) {
        addColumn('uo_player_profile', 'email', "varchar(100) DEFAULT NULL");

        $results = runQuery("SELECT accreditation_id, email FROM uo_player WHERE email IS NOT NULL");
        while ($row = mysqli_fetch_assoc($results)) {
            $query = sprintf(
                "UPDATE uo_player_profile SET email='%s' WHERE accreditation_id='%s'",
                $row['email'],
                $row['accreditation_id'],
            );
            runQuery($query);
        }
        runQuery("alter table uo_player drop column email");
    }
}

function upgrade57()
{
    if (!hasTable("uo_specialranking")) {
        runQuery("CREATE TABLE `uo_specialranking` (
		  `frompool` int(10) NOT NULL,
		  `fromplacing` int(5) NOT NULL,
		  `torank` int(5) NOT NULL,
		  `scheduling_id` int(10) DEFAULT NULL,
		  PRIMARY KEY (`frompool`,`fromplacing`),
		  KEY `idx_scheduling_id` (`scheduling_id`)
		)
		ENGINE=MyISAM
		CHARSET=utf8
		ROW_FORMAT=DEFAULT");
    }
}

function upgrade58()
{
    if (!hasColumn('uo_player_profile', 'firstname')) {
        addColumn('uo_player_profile', 'firstname', "varchar(40) DEFAULT NULL");

        //name from uo_player
        $results = runQuery("SELECT accreditation_id, firstname FROM uo_player WHERE firstname IS NOT NULL");
        while ($row = mysqli_fetch_assoc($results)) {
            $query = sprintf(
                "UPDATE uo_player_profile SET firstname='%s' WHERE accreditation_id='%s'",
                DBEscapeString(trim($row['firstname'])),
                $row['accreditation_id'],
            );
            runQuery($query);
        }

        //if uo_license has name use the one from there.
        $results = runQuery("SELECT accreditation_id, firstname FROM uo_license WHERE firstname IS NOT NULL");
        while ($row = mysqli_fetch_assoc($results)) {
            $query = sprintf(
                "UPDATE uo_player_profile SET firstname='%s' WHERE accreditation_id='%s'",
                DBEscapeString(trim($row['firstname'])),
                $row['accreditation_id'],
            );
            runQuery($query);
        }
    }
    if (!hasColumn('uo_player_profile', 'lastname')) {
        addColumn('uo_player_profile', 'lastname', "varchar(40) DEFAULT NULL");

        //name from uo_player
        $results = runQuery("SELECT accreditation_id, lastname FROM uo_player WHERE lastname IS NOT NULL");
        while ($row = mysqli_fetch_assoc($results)) {
            $query = sprintf(
                "UPDATE uo_player_profile SET lastname='%s' WHERE accreditation_id='%s'",
                DBEscapeString(trim($row['lastname'])),
                $row['accreditation_id'],
            );
            runQuery($query);
        }

        //if uo_license has name use the one from there.
        $results = runQuery("SELECT accreditation_id, lastname FROM uo_license WHERE lastname IS NOT NULL");
        while ($row = mysqli_fetch_assoc($results)) {
            $query = sprintf(
                "UPDATE uo_player_profile SET lastname='%s' WHERE accreditation_id='%s'",
                DBEscapeString(trim($row['lastname'])),
                $row['accreditation_id'],
            );
            runQuery($query);
        }
    }
    if (!hasColumn('uo_player_profile', 'num')) {
        addColumn('uo_player_profile', 'num', "tinyint(3) DEFAULT NULL");

        //num from uo_player
        $results = runQuery("SELECT accreditation_id, num FROM uo_player WHERE num IS NOT NULL");
        while ($row = mysqli_fetch_assoc($results)) {
            $query = sprintf(
                "UPDATE uo_player_profile SET num='%s' WHERE accreditation_id='%s'",
                trim($row['num']),
                $row['accreditation_id'],
            );
            runQuery($query);
        }
    }
    if (!hasColumn('uo_player_profile', 'profile_id')) {
        addColumn('uo_player_profile', 'profile_id', "int(10) NOT NULL");

        runQuery("UPDATE uo_player_profile SET profile_id=accreditation_id");
        runQuery("ALTER TABLE uo_player_profile DROP PRIMARY KEY");
        runQuery("ALTER TABLE uo_player_profile MODIFY accreditation_id VARCHAR(50)");
        runQuery("ALTER TABLE uo_player_profile AUTO_INCREMENT=100000");
        runQuery("ALTER TABLE uo_player_profile change profile_id profile_id int(10) NOT NULL AUTO_INCREMENT PRIMARY KEY");

        addColumn('uo_player', 'profile_id', "int(10)");
        runQuery("UPDATE uo_player SET profile_id=accreditation_id");

        runQuery("ALTER TABLE uo_player_stats change accreditation_id profile_id int(10) NOT NULL");
        //runQuery("alter table uo_player drop column accreditation_id");
    }
}

function upgrade59()
{
    if (!hasColumn('uo_reservation', 'timeslots')) {
        addColumn('uo_reservation', 'timeslots', "varchar(100) DEFAULT NULL");
    }
    if (!hasColumn('uo_reservation', 'date')) {
        addColumn('uo_reservation', 'date', "datetime DEFAULT NULL");
        $results = runQuery("SELECT * FROM uo_reservation WHERE starttime IS NOT NULL");
        while ($row = mysqli_fetch_assoc($results)) {
            $query = sprintf(
                "UPDATE uo_reservation SET date='%s' WHERE id='%s'",
                ToInternalTimeFormat(ShortDate($row['starttime'])),
                $row['id'],
            );
            runQuery($query);
        }
    }
}

function upgrade60()
{

    $dprofiles = runQuery("SELECT * FROM uo_player_profile WHERE accreditation_id!=profile_id");
    while ($profile = mysqli_fetch_assoc($dprofiles)) {
        runQuery("DELETE FROM uo_player_profile WHERE accreditation_id='" . $profile['accreditation_id'] . "'");
    }

    $licenses = runQuery("SELECT * FROM uo_license");
    while ($license = mysqli_fetch_assoc($licenses)) {

        $hasprofile = runQuery("SELECT * FROM uo_player_profile WHERE accreditation_id='" . $license['accreditation_id'] . "'");

        if (mysqli_num_rows($hasprofile) == 0) {
            $query = sprintf(
                "INSERT INTO uo_player_profile (profile_id,firstname,lastname,birthdate,accreditation_id) VALUES
				('%s','%s','%s','%s','%s')",
                DBEscapeString($license['accreditation_id']),
                DBEscapeString($license['firstname']),
                DBEscapeString($license['lastname']),
                DBEscapeString($license['birthdate']),
                DBEscapeString($license['accreditation_id']),
            );
            $profileId = DBQueryInsert($query);
        }
    }

    $players = runQuery("SELECT * FROM uo_player GROUP BY profile_id");
    while ($player = mysqli_fetch_assoc($players)) {

        $hasprofile = runQuery("SELECT * FROM uo_player_profile WHERE profile_id='" . $player['profile_id'] . "'");

        if (mysqli_num_rows($hasprofile) == 0) {
            $query = sprintf(
                "INSERT INTO uo_player_profile (profile_id,firstname,lastname,num) VALUES
				('%s','%s','%s','%s')",
                DBEscapeString($player['profile_id']),
                DBEscapeString($player['firstname']),
                DBEscapeString($player['lastname']),
                DBEscapeString($player['num']),
            );
            $profileId = DBQueryInsert($query);
        }
    }
}

function upgrade61()
{
    if (!hasColumn('uo_player_profile', 'ffindr_id')) {
        addColumn('uo_player_profile', 'ffindr_id', "int(10) DEFAULT NULL");
    }
    if (!hasColumn('uo_team_profile', 'ffindr_id')) {
        addColumn('uo_team_profile', 'ffindr_id', "int(10) DEFAULT NULL");
    }
}

function upgrade62()
{
    runQuery("ALTER TABLE uo_player_profile MODIFY profile_image VARCHAR(30)");
}

function upgrade63()
{
    if (!hasTable("uo_pageload_counter")) {
        runQuery("CREATE TABLE uo_pageload_counter(
  		id int(11) NOT NULL auto_increment,
  		PRIMARY KEY(id),
  		page varchar(100) NOT NULL,
  		loads int(11))");
    }
    if (!hasTable("uo_visitor_counter")) {
        runQuery("CREATE TABLE uo_visitor_counter(
  		id int(11) NOT NULL auto_increment,
  		ip varchar(15) NOT NULL default '',
  		visits int(11),
  		PRIMARY KEY (id))");
    }
}

function upgrade64()
{
    if (!hasRow("uo_setting", "name", "PageTitle")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("PageTitle", "Ultiorganizer - ")');
    }
}

function upgrade65()
{
    if (!hasRow("uo_setting", "name", "DefaultTimezone")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("DefaultTimezone", "Europe/Helsinki")');
    }
    if (!hasRow("uo_setting", "name", "DefaultLocale")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("DefaultLocale", "en_GB.utf8")');
    }
}


function upgrade66()
{
    if (!hasTable("uo_defense")) {
        runQuery("CREATE TABLE `uo_defense` (
	`game` int(10) NOT NULL,
	`num` smallint(5) NOT NULL,
	`author` int(10) DEFAULT NULL,
	`time` smallint(5) DEFAULT NULL,
	`iscallahan` tinyint(1) NOT NULL,
	`iscaught` tinyint(1) NOT NULL,
	`ishomedefense` tinyint(1) NOT NULL,
	PRIMARY KEY (`game`,`num`),
	INDEX `idx_game` (`game`),
	INDEX `idx_player` (`author`)
	) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE utf8_general_ci");
    }
    if (!hasColumn('uo_player_stats', 'defenses')) {
        addColumn('uo_player_stats', 'defenses', "int(5) DEFAULT 0");
    }
    if (!hasColumn('uo_season_stats', 'defenses_total')) {
        addColumn('uo_season_stats', 'defenses_total', "int(5) DEFAULT 0");
    }
    if (!hasColumn('uo_series_stats', 'defenses_total')) {
        addColumn('uo_series_stats', 'defenses_total', "int(5) DEFAULT 0");
    }
    if (!hasColumn('uo_team_stats', 'defenses_total')) {
        addColumn('uo_team_stats', 'defenses_total', "int(5) DEFAULT 0");
    }
    if (!hasColumn('uo_game', 'homedefenses')) {
        addColumn('uo_game', 'homedefenses', "smallint(5) DEFAULT 0");
    }
    if (!hasColumn('uo_game', 'defenses_total')) {
        addColumn('uo_game', 'visitordefenses', "smallint(5) DEFAULT 0");
    }
}

function upgrade67()
{
    if (!hasColumn("uo_series", "color")) {
        addColumn('uo_series', 'color', "varchar(6) DEFAULT NULL");
    }
    if (!hasColumn("uo_series", "pool_template")) {
        addColumn('uo_series', 'pool_template', "int(10) DEFAULT NULL");
    }

    if (!hasRow("uo_setting", "name", "ShowDefenseStats")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("ShowDefenseStats", "false")');
    }
}

function upgrade68()
{
    if (!hasTable("uo_spirit")) {
        runQuery("CREATE TABLE `uo_spirit` (
			`game_id` INT(10) NOT NULL,
			`team_id` INT(10) NOT NULL,
			`cat1` TINYINT(2) NOT NULL DEFAULT 0,
			`cat2` TINYINT(2) NOT NULL DEFAULT 0,
			`cat3` TINYINT(2) NOT NULL DEFAULT 0,
			`cat4` TINYINT(2) NOT NULL DEFAULT 0,
			`cat5` TINYINT(2) NOT NULL DEFAULT 0,
			PRIMARY KEY (game_id,team_id)
			)
			ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
			");
    }
}

function upgrade69()
{
    if (!hasColumn("uo_pool", "drawsallowed")) {
        addColumn("uo_pool", "drawsallowed", "smallint(5) DEFAULT 0");
    }
    if (!hasColumn("uo_pooltemplate", "drawsallowed")) {
        addColumn("uo_pooltemplate", "drawsallowed", "smallint(5) DEFAULT 0");
    }
    if (!hasColumn("uo_game", "hasstarted")) {
        runQuery("UPDATE uo_game SET time=NULL WHERE time < '0000-01-01 00:00:00';");
        addColumn("uo_game", "hasstarted", "tinyint(1) DEFAULT 0");
        runQuery("UPDATE uo_game SET hasstarted='1' WHERE isongoing>0 OR homescore>0 OR visitorscore>0");
    }
}

function upgrade70()
{
    if (!hasTable("uo_movingtime")) {
        runQuery("CREATE TABLE `uo_movingtime` (
		`season` varchar(10) NOT NULL,
	    `fromlocation` int(10) NOT NULL,
    `fromfield` varchar(50) NOT NULL,
		`tolocation` int(10) NOT NULL,
	    `tofield` varchar(50) NOT NULL,
	    `time` int(10) DEFAULT 0,
		PRIMARY KEY (`season`,`fromlocation`,`fromfield`,`tolocation`,`tofield`),
		INDEX `idx_season` (`season`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
}

function upgrade71()
{
    if (!hasTable("uo_location_info")) {
        runQuery(
            "CREATE TABLE `uo_location_info` (
		`location_id` INT(10) NOT NULL,
	    `locale` varchar(20) NOT NULL,
	    `info` varchar(255) DEFAULT NULL,
		PRIMARY KEY (`location_id`,`locale`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci",
        );
    }

    $results = runQuery("SELECT * FROM uo_location");
    while ($row = mysqli_fetch_assoc($results)) {
        foreach ($row as $key => $value) {
            if (substr($key, 0, 5) === "info_") {
                if (!empty($value)) {
                    $locale = substr($key, 5);
                    runQuery(
                        sprintf(
                            'INSERT INTO `uo_location_info` (`location_id`, `locale`, `info`)
            VALUES ("%d", "%s", "%s")',
                            $row['id'],
                            DBEscapeString($locale),
                            DBEscapeString($value),
                        ),
                    );
                }
            }
        }
    }
}

function upgrade72()
{
    renameField('uo_team_stats', 'loses', 'losses');
}

function upgrade73()
{
    addColumn("uo_pool", "playoff_template", "varchar(30) default NULL");
}

function upgrade74()
{
    if (!hasTable("uo_comment")) {
        runQuery(
            "CREATE TABLE `uo_comment` (
	    `type` tinyint(3) NOT NULL,
	    `id` varchar(10) NOT NULL,
	    `comment` text NOT NULL,
		PRIMARY KEY (`type`,`id`),
	    INDEX `idx_id` (`id`)
	    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci",
        );
    }

    if (hasTable("uo_spirit") && hasColumn("uo_spirit", "comments")) {
        runQuery("INSERT INTO uo_comment (`type`, `id`, `comment`)
			SELECT
				CASE
					WHEN st.team_id = g.hometeam THEN 5
					WHEN st.team_id = g.visitorteam THEN 6
					ELSE NULL
				END AS type,
				CAST(st.game_id AS CHAR(10)) AS id,
				st.comments AS comment
			FROM uo_spirit st
			JOIN uo_game g ON g.game_id = st.game_id
			WHERE (st.team_id = g.hometeam OR st.team_id = g.visitorteam)
				AND st.comments IS NOT NULL
				AND LENGTH(TRIM(st.comments)) > 0
			ON DUPLICATE KEY UPDATE comment=VALUES(comment)");
    }
}

function upgrade75()
{
    if (!hasTable("uo_spirit_category")) {
        runQuery("CREATE TABLE `uo_spirit_category` (
	        `category_id` INT(10) NOT NULL AUTO_INCREMENT,
        `mode` INT(10) NOT NULL,
        `group` INT(5) NOT NULL DEFAULT 1,
        `index` INT(5) NOT NULL,
	        `min` INT(5) NOT NULL DEFAULT 0,
	        `max` INT(5) NOT NULL DEFAULT 4,
	        `factor` INT(5) NOT NULL DEFAULT 1,
	        `text` text NOT NULL,
	        PRIMARY KEY (`category_id`)
	        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci AUTO_INCREMENT=1000");

        // the gettext strings have no function here, but are needed so gettext replaces things like _($category) later ...
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1001", 0, "One simple score")');
        _("One simple score");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `min`, `max`, `text`) VALUES ("1001", 1, 0, 20, "Spirit score")',
        );
        _("Spirit score");

        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1002", 0, "WFDF (four categories plus comparison)")',
        );
        _("WFDF (four categories plus comparison)");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1002", 1, "Rules Knowledge and Use")');
        _("Rules Knowledge and Use");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1002", 2, "Fouls and Body Contact")');
        _("Fouls and Body Contact");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1002", 3, "Fair-Mindedness")');
        _("Fair-Mindedness");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1002", 4, "Positive Attitude and Self-Control")',
        );
        _("Positive Attitude and Self-Control");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1002", 5, "Our Spirit compared to theirs")',
        );
        _("Our Spirit compared to theirs");

        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1003", 0, "WFDF (five categories)")');
        _("WFDF (five categories)");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1003", 1, "Rules Knowledge and Use")');
        _("Rules Knowledge and Use");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1003", 2, "Fouls and Body Contact")');
        _("Fouls and Body Contact");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1003", 3, "Fair-Mindedness")');
        _("Fair-Mindedness");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1003", 4, "Positive Attitude and Self-Control")',
        );
        _("Positive Attitude and Self-Control");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1003", 5, "Communication")');
        _("Communication");

        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1004", 0, "WFDF (five categories, theirs and ours)")',
        );
        _("WFDF (five categories, theirs and ours)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1004", 1, "Rules Knowledge and Use (theirs)")',
        );
        _("Rules Knowledge and Use (theirs)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `group`, `index`, `factor`, `text`) VALUES ("1004", 1, 2, 0, "Rules Knowledge and Use (ours)")',
        );
        _("Rules Knowledge and Use (ours)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1004", 3, "Fouls and Body Contact (theirs)")',
        );
        _("Fouls and Body Contact (theirs)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `group`, `index`, `factor`, `text`) VALUES ("1004", 1, 4, 0, "Fouls and Body Contact (ours)")',
        );
        _("Fouls and Body Contact (ours)");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1004", 5, "Fair-Mindedness (theirs)")');
        _("Fair-Mindedness (theirs)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `group`, `index`, `factor`, `text`) VALUES ("1004", 1, 6, 0, "Fair-Mindedness (ours)")',
        );
        _("Fair-Mindedness (ours)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1004", 7, "Positive Attitude and Self-Control (theirs)")',
        );
        _("Positive Attitude and Self-Control (theirs)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `group`, `index`, `factor`, `text`) VALUES ("1004", 1, 8, 0, "Positive Attitude and Self-Control (ours)")',
        );
        _("Positive Attitude and Self-Control (ours)");
        runQuery('INSERT INTO uo_spirit_category (`mode`, `index`, `text`) VALUES ("1004", 9, "Communication (theirs)")');
        _("Communication (theirs)");
        runQuery(
            'INSERT INTO uo_spirit_category (`mode`, `group`, `index`, `factor`, `text`) VALUES ("1004", 1, 10, 0, "Communication (ours)")',
        );
        _("Communication (ours)");

        runQuery("CREATE TABLE `uo_spirit_score` (
	        `game_id` INT(10) NOT NULL,
	        `team_id` INT(10) NOT NULL,
			`category_id` INT(10) NOT NULL,
	        `value` INT (3) DEFAULT NULL,
	        PRIMARY KEY (`game_id`, `team_id`, `category_id`)
	        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci AUTO_INCREMENT=1000");

        addColumn('uo_season', 'spiritmode', 'INT(10) DEFAULT NULL');
        if (CUSTOMIZATIONS == "slkl") {
            runQuery("UPDATE uo_season SET `spiritmode` = 1003 WHERE `spiritpoints`=1");
            $categoriesResult = runQuery("SELECT * FROM `uo_spirit_category` WHERE mode=1003");
        } else {
            // set all to 1001
            runQuery("UPDATE uo_season SET `spiritmode` = 1001 WHERE `spiritpoints`=1");

            // update WFDF scores. Assume: WFDF (five categories)
            $categoriesResult = runQuery("SELECT * FROM `uo_spirit_category` WHERE mode=1003");
        }

        $categories = [];
        while ($cat = mysqli_fetch_assoc($categoriesResult)) {
            $categories[$cat['index']] = $cat['category_id'];
        }

        $lastSeason = null;

        $poolJoin = upgradeGamePoolSeasonJoinSql('g', 'p');

        $query =
            "SELECT st.*, sn.season_id
       FROM uo_spirit st
       LEFT JOIN uo_game g on (g.game_id = st.game_id)
       " . $poolJoin . "
       LEFT JOIN uo_series ss on (p.series = ss.series_id)
       LEFT JOIN uo_season sn on (ss.season = sn.season_id)";
        $results = runQuery($query);

        while ($row = mysqli_fetch_assoc($results)) {
            for ($i = 1; $i <= 5; ++$i) {
                runQuery(
                    sprintf(
                        "INSERT INTO `uo_spirit_score` (`game_id`, `team_id`, `category_id`, `value`)
               VALUES (%d, %d, %d, %d)",
                        $row['game_id'],
                        $row['team_id'],
                        $categories[$i],
                        $row['cat' . $i],
                    ),
                );
            }
            if ($lastSeason != $row['season_id']) {
                $lastSeason = $row['season_id'];
                runQuery(sprintf(
                    "UPDATE uo_season SET `spiritmode` = 1003 WHERE `spiritpoints`=1 AND season_id='%s'",
                    DBEscapeString($lastSeason),
                ));
            }
        }

        // update remaining, simple scores
        $categoriesResult = runQuery("SELECT * FROM `uo_spirit_category` WHERE mode=1001");
        $categories = [];
        while ($cat = mysqli_fetch_assoc($categoriesResult)) {
            $categories[$cat['index']] = $cat['category_id'];
        }

        $query =
            "SELECT g.game_id, g.hometeam, g.visitorteam, g.homesotg, g.visitorsotg
    FROM uo_game g
    " . $poolJoin . "
    LEFT JOIN uo_series ss on (p.series = ss.series_id)
    LEFT JOIN uo_season sn on (ss.season = sn.season_id)
    WHERE
    (g.homesotg IS NOT NULL OR g.visitorsotg IS NOT NULL)
    AND sn.spiritmode = 1001";
        $results = runQuery($query);
        while ($row = mysqli_fetch_assoc($results)) {
            runQuery(sprintf(
                "INSERT INTO `uo_spirit_score` (game_id, team_id, category_id, value)
             VALUES (%d, %d, %d, %d)",
                $row['game_id'],
                $row['hometeam'],
                $categories[1],
                $row['homesotg'],
            ));
        }

        /*
     // undo:
     DROP TABLE uo_spirit_category;
     DROP TABLE uo_spirit_score;
     ALTER TABLE uo_season DROP spiritmode;
     DELETE FROM uo_database WHERE version=76;
    */

        // clean up
        runQuery("UPDATE uo_game SET time=NULL WHERE time < '0000-01-01 00:00:00';");
    }
}

function upgrade76()
{
    global $locales;
    if (!hasTable("uo_translation")) {
        runQuery("CREATE TABLE `uo_translation` (
	      `translation_key` varchar(50) NOT NULL,
	      `locale` varchar(15) NOT NULL,
	      `translation` varchar(100) NOT NULL,
	      PRIMARY KEY (`translation_key`, `locale`)
	      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci");

        // Ensure we have locales even if config did not set them (e.g., during CLI upgrades).
        if (!is_array($locales) || empty($locales)) {
            $locales = [];
            $cols = runQuery("SHOW COLUMNS FROM uo_dbtranslations");
            while ($col = mysqli_fetch_assoc($cols)) {
                if ($col['Field'] === 'translation_key') {
                    continue;
                }
                // Use column name as both key and label if nothing better is available.
                $locales[$col['Field']] = $col['Field'];
            }
        }

        foreach ($locales as $localestr => $localename) {
            $loc = DBEscapeString(str_replace(".", "_", $localestr));
            runQuery(sprintf(
                "INSERT INTO uo_translation 
          (SELECT translation_key, '%s' AS locale, `%s` AS translation 
           FROM uo_dbtranslations
           WHERE `%s` IS NOT NULL)",
                $loc,
                $loc,
                $loc,
            ));
        }
        runQuery("DROP TABLE uo_dbtranslations");
    }
}

function upgrade77()
{
    runQuery("ALTER TABLE uo_users MODIFY password varchar(255) DEFAULT NULL");
    runQuery("ALTER TABLE uo_registerrequest MODIFY password varchar(255) DEFAULT NULL");
}

function upgrade78()
{
    addIndex("uo_game_pool", "idx_pool_timetable_game", "(pool, timetable, game)");
    addIndex("uo_goal", "idx_goal_game_scorer", "(game, scorer)");
    addIndex("uo_goal", "idx_goal_game_assist", "(game, assist)");
    addIndex("uo_goal", "idx_goal_game_callahan_scorer", "(game, iscallahan, scorer)");
    addIndex("uo_game", "idx_game_valid_time", "(valid, time)");
    addIndex("uo_game", "idx_game_valid_pool_time", "(valid, pool, time)");
    addIndex("uo_game", "idx_game_valid_hometeam_time", "(valid, hometeam, time)");
    addIndex("uo_game", "idx_game_valid_visitorteam_time", "(valid, visitorteam, time)");
    addIndex("uo_reservation", "idx_reservation_group_time_loc_field", "(reservationgroup, starttime, location, fieldname)");
    addIndex("uo_pool", "idx_pool_series_ordering", "(series, ordering)");
    addIndex("uo_series", "idx_series_season_ordering", "(season, ordering)");
}

function upgrade79()
{
    $created = false;
    if (!hasTable("uo_team_spirit_stats")) {
        runQuery("CREATE TABLE `uo_team_spirit_stats` (
      `team_id` int(10) NOT NULL,
      `season` varchar(10) DEFAULT NULL,
      `series` int(10) DEFAULT NULL,
      `category_id` int(10) NOT NULL,
      `games` int(5) DEFAULT 0,
      `average` decimal(6,2) DEFAULT 0,
      PRIMARY KEY (`team_id`,`category_id`),
      KEY `fk_team_spirit_stats_team` (`team_id`),
      KEY `fk_team_spirit_stats_category` (`category_id`),
      KEY `fk_team_spirit_stats_series` (`series`),
      KEY `fk_team_spirit_stats_season` (`season`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $created = true;
    }

    if ($created || hasTable("uo_team_spirit_stats")) {
        $seasons = runQuery(
            "SELECT se.season_id, se.spiritmode
				FROM uo_season se
				INNER JOIN uo_season_stats ss ON (ss.season = se.season_id)
				WHERE se.spiritmode IS NOT NULL AND se.spiritmode > 0",
        );
        while ($row = mysqli_fetch_assoc($seasons)) {
            $season_safe = DBEscapeString($row['season_id']);
            $mode = (int) $row['spiritmode'];
            $query = sprintf(
                "INSERT INTO uo_team_spirit_stats (team_id, season, series, category_id, games, average)
				SELECT ssc.team_id, '%s', ser.series_id, ssc.category_id,
					COUNT(*) AS games, AVG(ssc.value) AS average
				FROM uo_spirit_score ssc
				LEFT JOIN uo_spirit_category sct ON (sct.category_id = ssc.category_id)
				LEFT JOIN uo_game g ON (g.game_id = ssc.game_id)
				LEFT JOIN uo_game_pool gp ON (gp.game = g.game_id)
				LEFT JOIN uo_pool p ON (p.pool_id = gp.pool)
				LEFT JOIN uo_series ser ON (ser.series_id = p.series)
				WHERE ser.season='%s'
					AND sct.mode=%d
					AND gp.timetable=1
					AND g.isongoing=0
					AND g.hasstarted>0
				GROUP BY ssc.team_id, ssc.category_id, ser.series_id
				ON DUPLICATE KEY UPDATE
					season=VALUES(season),
					series=VALUES(series),
					games=VALUES(games),
					average=VALUES(average)",
                $season_safe,
                $season_safe,
                $mode,
            );
            runQuery($query);
        }
    }
}

function upgrade80()
{
    if (!hasColumn('uo_season', 'use_season_points')) {
        runQuery("ALTER TABLE uo_season ADD use_season_points tinyint(1) DEFAULT 0");
    }

    if (!hasTable("uo_season_round")) {
        runQuery("CREATE TABLE `uo_season_round` (
			`round_id` int(10) NOT NULL AUTO_INCREMENT,
			`season` varchar(10) NOT NULL,
			`series` int(10) NOT NULL,
			`round_no` int(10) NOT NULL,
			`name` varchar(100) NOT NULL,
			PRIMARY KEY (`round_id`),
			UNIQUE KEY `uq_season_round_season_series_no` (`season`,`series`,`round_no`),
			KEY `idx_season_round_season` (`season`),
			KEY `idx_season_round_series` (`series`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    if (!hasTable("uo_season_points")) {
        runQuery("CREATE TABLE `uo_season_points` (
			`round_id` int(10) NOT NULL,
			`team_id` int(10) NOT NULL,
			`points` int(10) NOT NULL DEFAULT 0,
			PRIMARY KEY (`round_id`,`team_id`),
			KEY `idx_season_points_team` (`team_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

}

function upgrade81()
{
    if (!hasTable("uo_api_token")) {
        runQuery("CREATE TABLE `uo_api_token` (
			`token_id` int(10) NOT NULL AUTO_INCREMENT,
			`token_hash` char(64) NOT NULL,
			`token_value` varchar(100) DEFAULT NULL,
			`label` varchar(100) DEFAULT NULL,
			`scope_type` varchar(20) NOT NULL,
			`scope_id` varchar(50) DEFAULT NULL,
			`revoked` tinyint(1) NOT NULL DEFAULT 0,
			`created_at` timestamp NOT NULL DEFAULT current_timestamp(),
			`last_used` timestamp NULL DEFAULT NULL,
			PRIMARY KEY (`token_id`),
			UNIQUE KEY `uq_api_token_hash` (`token_hash`),
			KEY `idx_api_token_scope` (`scope_type`,`scope_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    if (!hasTable("uo_api_rate_limit")) {
        runQuery("CREATE TABLE `uo_api_rate_limit` (
			`rate_key` varchar(128) NOT NULL,
			`window_start` int(10) NOT NULL,
			`request_count` int(10) NOT NULL,
			`updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
			PRIMARY KEY (`rate_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    if (!hasColumn('uo_season', 'api_public')) {
        addColumn('uo_season', 'api_public', "tinyint(1) DEFAULT 0");
        runQuery("UPDATE uo_season SET api_public=1");
    }
}

function upgrade82()
{
    runQuery("INSERT INTO uo_country (country_id, name, abbreviation, flagfile, valid) VALUES
		(1039, 'People\\'s Republic of China', 'CHN', 'China.png', 1),
		(1051, 'Czechia', 'CZE', 'Czech_Republic.png', 1),
		(1082, 'Hong Kong, China', 'HKG', 'Hong_Kong.png', 1),
		(1102, 'Republic of Korea', 'KOR', 'South_Korea.png', 1),
		(1111, 'Lebanon', 'LBN', 'Lebanon.png', 1),
		(1158, 'Russian Federation', 'RUS', 'Russian_Federation.png', 1),
		(1163, 'Singapore', 'SGP', 'Singapore.png', 1),
		(1187, 'Chinese Taipei', 'TPE', 'Chinese_Taipei.png', 1),
		(1190, 'Türkiye', 'TUR', 'Turkey.png', 1),
		(1192, 'United Arab Emirates', 'UAE', 'UAE.png', 1),
		(1196, 'United States of America', 'USA', 'United_States_of_America.png', 1),
		(1205, 'World', 'WRD', 'wfdf.png', 1)
		ON DUPLICATE KEY UPDATE
			name = VALUES(name),
			abbreviation = VALUES(abbreviation),
			flagfile = VALUES(flagfile),
			valid = VALUES(valid)");
}

// Catch up with Bruno's fork
function upgrade83()
{
    // When reaching here we should been already run:
    // upgrade74() copy comments from uo_spirit to uo_comment
    // upgrade75() convert uo_spirit to uo_spirit_score
    // upgrade75() copy homesotg and visitorsotg to uo_spirit_score
    // upgrade75() introduce spiritmode into uo_season
    if (hasTable("uo_spirit")) {
        runQuery('DROP TABLE uo_spirit');
    }
    if (hasColumn("uo_game", "homesotg")) {
        dropField("uo_game", "homesotg");
    }
    if (hasColumn("uo_game", "visitorsotg")) {
        dropField("uo_game", "visitorsotg");
    }
    if (hasColumn("uo_season", "spiritpoints")) {
        dropField("uo_season", "spiritpoints");
    }

    if (!hasRow("uo_setting", "name", "ShowSpiritComments")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("ShowSpiritComments", "false")');
    }

    if (!hasRow("uo_setting", "name", "ReadOnlyServer")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("ReadOnlyServer", "false")');
    }

    if (!hasColumn("uo_game", "islive")) {
        addColumn("uo_game", "islive", "TINYINT(1) DEFAULT 0");
    }

    if (!hasColumn("uo_game", "liveurl")) {
        addColumn("uo_game", "liveurl", "VARCHAR(512) DEFAULT NULL");
    }

    if (!hasColumn("uo_game", "timer_start")) {
        addColumn("uo_game", "timer_start", "BIGINT DEFAULT NULL");
    }

    if (!hasColumn("uo_game", "timer_pause_start")) {
        addColumn("uo_game", "timer_pause_start", "BIGINT DEFAULT NULL");
    }

    if (!hasColumn("uo_game", "timer_paused_duration")) {
        addColumn("uo_game", "timer_paused_duration", "BIGINT NOT NULL DEFAULT 0");
    }

    if (!hasColumn("uo_goal", "timestamp")) {
        addColumn("uo_goal", "timestamp", "DATETIME DEFAULT current_timestamp()");
    }

    if (!hasColumn("uo_player", "reg_id")) {
        addColumn("uo_player", "reg_id", "INT UNSIGNED DEFAULT NULL");
    }

    if (!hasColumn("uo_team", "reg_id")) {
        addColumn("uo_team", "reg_id", "INT UNSIGNED DEFAULT NULL");
    }

    if (!hasColumn("uo_season", "reg_id")) {
        addColumn("uo_season", "reg_id", "INT UNSIGNED DEFAULT NULL");
    }

    if (!hasColumn("uo_team", "sotg_token")) {
        addColumn("uo_team", "sotg_token", "VARCHAR(64) DEFAULT NULL");
    }
}

function upgrade84()
{
    // Databases from parallel fork histories may have recorded upgrade83
    // without applying the upstream catch-up changes.
    upgrade83();

    // Canonical upstream changes introduced in old upgrade69-73.
    // Might be missing from Bruno's fork used by many
    $missingCanonical =
        !hasColumn("uo_pool", "drawsallowed") ||
        !hasColumn("uo_pooltemplate", "drawsallowed") ||
        !hasTable("uo_movingtime") ||
        !hasTable("uo_location_info") ||
        hasColumn("uo_team_stats", "loses") ||
        !hasColumn("uo_pool", "playoff_template");

    if (!$missingCanonical) {
        return;
    }

    if (!hasColumn("uo_pool", "drawsallowed")) {
        addColumn("uo_pool", "drawsallowed", "smallint(5) DEFAULT 0");
    }
    if (!hasColumn("uo_pooltemplate", "drawsallowed")) {
        addColumn("uo_pooltemplate", "drawsallowed", "smallint(5) DEFAULT 0");
    }
    if (!hasColumn("uo_game", "hasstarted")) {
        runQuery("UPDATE uo_game SET time=NULL WHERE time < '0000-01-01 00:00:00';");
        addColumn("uo_game", "hasstarted", "tinyint(1) DEFAULT 0");
        runQuery("UPDATE uo_game SET hasstarted='1' WHERE isongoing>0 OR homescore>0 OR visitorscore>0");
    }

    if (!hasTable("uo_movingtime")) {
        runQuery("CREATE TABLE `uo_movingtime` (
			`season` varchar(10) NOT NULL,
			`fromlocation` int(10) NOT NULL,
			`fromfield` varchar(50) NOT NULL,
			`tolocation` int(10) NOT NULL,
			`tofield` varchar(50) NOT NULL,
			`time` int(10) DEFAULT 0,
			PRIMARY KEY (`season`,`fromlocation`,`fromfield`,`tolocation`,`tofield`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    if (!hasTable("uo_location_info")) {
        runQuery(
            "CREATE TABLE `uo_location_info` (
				`location_id` int(10) NOT NULL,
				`locale` varchar(20) NOT NULL,
				`info` varchar(255) DEFAULT NULL,
				PRIMARY KEY (`location_id`,`locale`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        );
    }

    $results = runQuery("SELECT * FROM uo_location");
    while ($row = mysqli_fetch_assoc($results)) {
        foreach ($row as $key => $value) {
            if (substr($key, 0, 5) === "info_" && !empty($value)) {
                $locale = substr($key, 5);
                runQuery(
                    sprintf(
                        "INSERT IGNORE INTO `uo_location_info` (`location_id`, `locale`, `info`)
						 VALUES (%d, '%s', '%s')",
                        (int) $row['id'],
                        DBEscapeString($locale),
                        DBEscapeString($value),
                    ),
                );
            }
        }
    }

    if (hasColumn("uo_team_stats", "loses")) {
        renameField("uo_team_stats", "loses", "losses");
    }

    if (!hasColumn("uo_pool", "playoff_template")) {
        addColumn("uo_pool", "playoff_template", "varchar(30) default NULL");
    }
}

function upgrade85()
{
    // Databases from parallel fork histories may have recorded upgrade84
    // without applying the upstream catch-up changes.
    upgrade84();

    if (!hasRow("uo_setting", "name", "DisableVisitorLogging")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("DisableVisitorLogging", "false")');
    }
    if (!hasColumn("uo_season", "hide_time_on_scoresheet")) {
        addColumn("uo_season", "hide_time_on_scoresheet", "tinyint(1) DEFAULT 0");
    }
    if (!hasColumn("uo_season", "event_readonly")) {
        addColumn("uo_season", "event_readonly", "tinyint(1) DEFAULT 0");
    }

    if (!hasTable("uo_passwordresetrequest")) {
        runQuery("CREATE TABLE `uo_passwordresetrequest` (
			`userid` varchar(50) NOT NULL,
			`token` varchar(100) DEFAULT NULL,
			`requested` timestamp NOT NULL DEFAULT current_timestamp(),
			PRIMARY KEY (`userid`),
			UNIQUE KEY `uq_passwordresetrequest_token` (`token`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

function upgrade86()
{
    if (!hasColumn("uo_season", "showspiritcomments")) {
        addColumn("uo_season", "showspiritcomments", "tinyint(1) DEFAULT 0");
    }
    if (!hasColumn("uo_season", "showspiritpointsonlyoncomplete")) {
        addColumn("uo_season", "showspiritpointsonlyoncomplete", "tinyint(1) DEFAULT 1");
    }
    if (!hasColumn("uo_season", "lockteamspiritonsubmit")) {
        addColumn("uo_season", "lockteamspiritonsubmit", "tinyint(1) DEFAULT 1");
    }
    if (!hasColumn("uo_game", "show_spirit")) {
        addColumn("uo_game", "show_spirit", "tinyint(1) DEFAULT 0");
    }

    $legacySetting = DBQueryToValue("SELECT value FROM uo_setting WHERE name='ShowSpiritComments'");
    $showSpiritComments = ($legacySetting === "true") ? 1 : 0;
    runQuery(sprintf("UPDATE uo_season SET showspiritcomments=%d", $showSpiritComments));

    if (hasRow("uo_setting", "name", "ShowSpiritComments")) {
        runQuery("DELETE FROM uo_setting WHERE name='ShowSpiritComments'");
    }

    runQuery("UPDATE uo_spirit_category SET text='Four categories plus comparison' WHERE mode=1002 AND `index`=0");
    runQuery("UPDATE uo_spirit_category SET text='Five categories, theirs and ours' WHERE mode=1004 AND `index`=0");
    runQuery("UPDATE uo_spirit_category SET text='WFDF official (five categories)' WHERE mode=1003 AND `index`=0");

    // Keep gettext aware of the renamed mode labels stored in the database.
    _("Four categories plus comparison");
    _("Five categories, theirs and ours");
    _("WFDF official (five categories)");

    runQuery(
        "UPDATE uo_game g
		" . upgradeGamePoolSeasonJoinSql('g', 'p') . "
		LEFT JOIN uo_series s ON (s.series_id = p.series)
		LEFT JOIN uo_season se ON (se.season_id = s.season)
		SET g.show_spirit =
			CASE
				WHEN COALESCE(se.spiritmode, 0) > 0 AND COALESCE(se.showspiritpoints, 0) = 1 THEN 1
				ELSE 0
			END",
    );
    if (!hasTable("uo_spirit_timeout")) {
        runQuery("CREATE TABLE `uo_spirit_timeout` (
			`spirit_timeout_id` int(10) NOT NULL AUTO_INCREMENT,
			`game` int(10) DEFAULT NULL,
			`num` smallint(5) DEFAULT NULL,
			`time` int(10) DEFAULT NULL,
			`ishome` tinyint(1) NOT NULL,
			PRIMARY KEY (`spirit_timeout_id`),
			KEY `idx_game` (`game`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    if (!hasColumn("uo_season", "hometeammode")) {
        addColumn("uo_season", "hometeammode", "tinyint(1) DEFAULT 0");
    }
}

function upgrade87()
{
    if (!hasColumn("uo_played", "spirit_captain")) {
        addColumn("uo_played", "spirit_captain", "tinyint(1) NOT NULL DEFAULT 0");
    }

    runQuery("ALTER TABLE uo_reservation MODIFY location int(10) DEFAULT NULL");
    runQuery("UPDATE uo_reservation r LEFT JOIN uo_location l ON l.id = r.location
		SET r.location = NULL
		WHERE r.location IS NOT NULL AND (r.location = 0 OR l.id IS NULL)");
}

function upgrade88()
{
    if (!hasColumn("uo_game", "forfeit")) {
        addColumn("uo_game", "forfeit", "tinyint(1) NOT NULL DEFAULT 0");
    }
}

function upgrade89()
{
    dropForeignKey('uo_urls', 'uo_urls_FK');
}

function upgrade90()
{
    if (!hasColumn("uo_season", "maintenance_mode")) {
        addColumn("uo_season", "maintenance_mode", "tinyint(1) DEFAULT 0");
    }
    if (!hasRow("uo_setting", "name", "SoftMaintenanceMode")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("SoftMaintenanceMode", "false")');
    }
}

function upgrade91()
{
    if (!hasRow("uo_setting", "name", "PersistentCacheEnabled")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("PersistentCacheEnabled", "true")');
    }
    if (!hasRow("uo_setting", "name", "PersistentCacheTtlSeconds")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("PersistentCacheTtlSeconds", "5")');
    }
}

/**
 * Drop uo_game.pool in favor of uo_game_pool as the single source of truth.
 *
 * Backfills any missing timetable=1 rows from the legacy column, then removes
 * the column, its indexes, and the foreign key. Pre-existing divergence
 * (uo_game.pool changed without a matching uo_game_pool update) is patched
 * silently; the operator can inspect server error log for the counts.
 */
function upgrade92()
{
    if (!hasColumn('uo_game', 'pool')) {
        return;
    }

    $missingOwner = DBQueryToValue(
        "SELECT COUNT(*) FROM uo_game g
            LEFT JOIN uo_game_pool gp ON (gp.game = g.game_id AND gp.timetable = 1)
            WHERE g.pool IS NOT NULL AND gp.game IS NULL",
    );
    $divergent = DBQueryToValue(
        "SELECT COUNT(*) FROM uo_game g
            INNER JOIN uo_game_pool gp ON (gp.game = g.game_id AND gp.timetable = 1)
            WHERE g.pool IS NOT NULL AND gp.pool != g.pool",
    );
    $orphans = DBQueryToValue(
        "SELECT COUNT(*) FROM uo_game g
            LEFT JOIN uo_game_pool gp ON (gp.game = g.game_id AND gp.timetable = 1)
            WHERE g.pool IS NULL AND gp.game IS NULL",
    );
    $duplicateOwners = DBQueryToValue(
        "SELECT COUNT(*) FROM (
            SELECT game FROM uo_game_pool WHERE timetable = 1 GROUP BY game HAVING COUNT(*) > 1
        ) t",
    );
    error_log(sprintf(
        "upgrade92: backfilling uo_game_pool from uo_game.pool: missing_owner=%d divergent=%d orphans=%d duplicate_owners=%d",
        (int) $missingOwner,
        (int) $divergent,
        (int) $orphans,
        (int) $duplicateOwners,
    ));

    // Dedup timetable=1 rows first: keep the row whose pool matches uo_game.pool
    // if any, else the lowest pool_id, so the divergent UPDATE below cannot hit
    // a PK collision and the application's "exactly one owner row per game"
    // invariant is enforced before we drop the column.
    runQuery(
        "DELETE gp FROM uo_game_pool gp
            LEFT JOIN uo_game g ON g.game_id = gp.game
            INNER JOIN (
                SELECT game,
                    MIN(CASE WHEN g2.pool = gp2.pool THEN gp2.pool END) AS preferred_pool,
                    MIN(gp2.pool) AS fallback_pool
                FROM uo_game_pool gp2
                INNER JOIN uo_game g2 ON g2.game_id = gp2.game
                WHERE gp2.timetable = 1
                GROUP BY game
                HAVING COUNT(*) > 1
            ) dups ON dups.game = gp.game
            WHERE gp.timetable = 1
              AND gp.pool != COALESCE(dups.preferred_pool, dups.fallback_pool)",
    );

    // Realign owner rows so uo_game.pool wins (it captures the most recent
    // SetGame() intent, which historically only updated the column). Use a
    // delete + insert pattern rather than UPDATE so we never collide on the
    // (game, pool) primary key when a carryover row already exists at the
    // target pool.

    // 1. Drop divergent owner rows.
    runQuery(
        "DELETE gp FROM uo_game_pool gp
            INNER JOIN uo_game g ON g.game_id = gp.game
            WHERE gp.timetable = 1 AND g.pool IS NOT NULL AND gp.pool != g.pool",
    );
    // 2. Drop any carryover row sitting at the target pool; it would conflict
    //    with the owner row we're about to insert and is semantically redundant
    //    (a game cannot be both owner and carryover in the same pool).
    runQuery(
        "DELETE gp FROM uo_game_pool gp
            INNER JOIN uo_game g ON g.game_id = gp.game
            WHERE gp.timetable = 0 AND g.pool IS NOT NULL AND gp.pool = g.pool",
    );
    // 3. Insert the owner row. INSERT IGNORE makes step 3 a no-op when an
    //    already-matching owner row survived from step 1.
    runQuery(
        "INSERT IGNORE INTO uo_game_pool (game, pool, timetable)
            SELECT game_id, pool, 1 FROM uo_game WHERE pool IS NOT NULL",
    );

    // Drop any foreign key that references uo_game.pool, regardless of constraint name.
    // Older installs (pre-InnoDB conversion) use auto-generated names like uo_game_FK_3;
    // newer installs use the canonical fk_game_pool.
    $fkResult = runQuery(sprintf(
        "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE CONSTRAINT_SCHEMA = '%s' AND TABLE_NAME = 'uo_game' AND COLUMN_NAME = 'pool'
            AND REFERENCED_TABLE_NAME IS NOT NULL",
        DBEscapeString(DB_DATABASE),
    ));
    if ($fkResult) {
        while ($row = mysqli_fetch_assoc($fkResult)) {
            dropForeignKey('uo_game', $row['CONSTRAINT_NAME']);
        }
    }

    if (hasIndex('uo_game', 'idx_pool')) {
        runQuery("ALTER TABLE `uo_game` DROP INDEX `idx_pool`");
    }
    if (hasIndex('uo_game', 'idx_game_valid_pool_time')) {
        runQuery("ALTER TABLE `uo_game` DROP INDEX `idx_game_valid_pool_time`");
    }

    runQuery("ALTER TABLE `uo_game` DROP COLUMN `pool`");
}

function upgrade93()
{
    if (!hasTable("uo_team_final_standing")) {
        runQuery("CREATE TABLE `uo_team_final_standing` (
            `season` varchar(10) NOT NULL,
            `series` int(10) NOT NULL,
            `team_id` int(10) NOT NULL,
            `standing` int(5) DEFAULT NULL,
            `disqualified` tinyint(1) NOT NULL DEFAULT 0,
            `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
            PRIMARY KEY (`team_id`),
            KEY `idx_team_final_standing_series_standing` (`series`,`standing`),
            KEY `idx_team_final_standing_series_disqualified` (`series`,`disqualified`),
            KEY `idx_team_final_standing_season` (`season`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    runQuery("INSERT IGNORE INTO uo_team_final_standing (season, series, team_id, standing, disqualified)
        SELECT ts.season, ts.series, ts.team_id, ts.standing, 0
        FROM uo_team_stats ts
        LEFT JOIN uo_team t ON (t.team_id=ts.team_id)
        LEFT JOIN uo_series ser ON (ser.series_id=ts.series)
        LEFT JOIN uo_season_stats ss ON (ss.season=ts.season)
        WHERE ts.season IS NOT NULL
            AND ts.series IS NOT NULL
            AND ts.standing IS NOT NULL
            AND ts.standing > 0
            AND t.series=ts.series
            AND ser.season=ts.season
            AND ss.season IS NOT NULL");
}

function upgrade94()
{
    if (!hasColumn("uo_season", "public_event")) {
        addColumn("uo_season", "public_event", "tinyint(1) NOT NULL DEFAULT 0");
        // Existing events stay visible on public pages; their existing
        // api_public setting is preserved, so external visibility is
        // unchanged. New events default to private (public_event=0).
        runQuery("UPDATE uo_season SET public_event=1");
    }
}

function upgrade95()
{
    if (!hasTable("uo_timekeeper_template")) {
        runQuery("CREATE TABLE `uo_timekeeper_template` (
            `template_id` int(10) NOT NULL AUTO_INCREMENT,
            `name` varchar(50) NOT NULL,
            `is_default` tinyint(1) NOT NULL DEFAULT 0,
            `is_system` tinyint(1) NOT NULL DEFAULT 0,
            `half_time_cap` int(10) NOT NULL DEFAULT 55,
            `time_cap` int(10) NOT NULL DEFAULT 100,
            PRIMARY KEY (`template_id`),
            KEY `idx_timekeeper_template_default` (`is_default`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    if (!hasColumn('uo_timekeeper_template', 'half_time_cap')) {
        runQuery("ALTER TABLE `uo_timekeeper_template` ADD COLUMN `half_time_cap` int(10) NOT NULL DEFAULT 55");
    }
    if (!hasColumn('uo_timekeeper_template', 'time_cap')) {
        runQuery("ALTER TABLE `uo_timekeeper_template` ADD COLUMN `time_cap` int(10) NOT NULL DEFAULT 100");
    }

    if (!hasTable("uo_timekeeper_template_signal")) {
        runQuery("CREATE TABLE `uo_timekeeper_template_signal` (
            `signal_id` int(10) NOT NULL AUTO_INCREMENT,
            `template_id` int(10) NOT NULL,
            `action_key` varchar(40) NOT NULL,
            `signal_time` int(10) NOT NULL DEFAULT 0,
            `signal_text` varchar(100) NOT NULL,
            PRIMARY KEY (`signal_id`),
            KEY `idx_timekeeper_template_signal_template` (`template_id`),
            KEY `idx_timekeeper_template_signal_action` (`template_id`, `action_key`, `signal_time`),
            CONSTRAINT `fk_timekeeper_template_signal_template` FOREIGN KEY (`template_id`) REFERENCES `uo_timekeeper_template` (`template_id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    if (hasColumn('uo_timekeeper_template_signal', 'signal_key')) {
        runQuery("ALTER TABLE `uo_timekeeper_template_signal` DROP COLUMN `signal_key`");
    }

    runQuery("INSERT INTO uo_timekeeper_template
        (name, is_default, is_system)
        SELECT 'WFDF', 1, 1
        FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM uo_timekeeper_template)");
    runQuery("INSERT INTO uo_timekeeper_template_signal (template_id, action_key, signal_time, signal_text)
        SELECT t.template_id, seed.action_key, seed.signal_time, seed.signal_text
        FROM uo_timekeeper_template t
        JOIN (
            SELECT 'betweenpoints' AS action_key, 45 AS signal_time, 'Offence warning' AS signal_text
            UNION ALL SELECT 'betweenpoints', 60, 'Defence warning'
            UNION ALL SELECT 'betweenpoints', 75, 'Play'
            UNION ALL SELECT 'timeout', 45, 'Offence warning'
            UNION ALL SELECT 'timeout', 60, 'Offence warning'
            UNION ALL SELECT 'timeout', 75, 'Defence warning'
            UNION ALL SELECT 'timeout', 90, 'Play'
            UNION ALL SELECT 'timeoutbeforepull', 75, 'Timeout over'
            UNION ALL SELECT 'halftime', 390, 'Halftime ending'
            UNION ALL SELECT 'halftime', 420, 'Halftime over'
            UNION ALL SELECT 'halfstart', 0, 'Approaching start'
            UNION ALL SELECT 'halfstart', 60, 'Start of play'
            UNION ALL SELECT 'dispute', 45, 'Resolve call or discussion'
            UNION ALL SELECT 'dispute', 60, 'Play must restart'
            UNION ALL SELECT 'discretrieval', 20, 'Play'
        ) seed
        WHERE t.name='WFDF'
        AND NOT EXISTS (SELECT 1 FROM uo_timekeeper_template_signal s WHERE s.template_id=t.template_id)");
    runQuery("INSERT IGNORE INTO uo_translation (translation_key, locale, translation)
        SELECT DISTINCT signal_text, 'en_GB_utf8', signal_text
        FROM uo_timekeeper_template_signal
        WHERE signal_text <> ''
        AND CHAR_LENGTH(signal_text) <= 50");
}

function upgrade96()
{
    if (!hasColumn('uo_season', 'showgamecomments')) {
        addColumn('uo_season', 'showgamecomments', "tinyint(1) NOT NULL DEFAULT 0");
    }
    if (!hasColumn('uo_season', 'showspiritcommentstoteams')) {
        addColumn('uo_season', 'showspiritcommentstoteams', "tinyint(1) NOT NULL DEFAULT 0");
    }
}

function upgrade97()
{
    if (!hasColumn('uo_season', 'require_accreditation')) {
        addColumn('uo_season', 'require_accreditation', "tinyint(1) NOT NULL DEFAULT 0");
    }
}

function upgrade98()
{
    // Visitor logging looks rows up by ip, which had no index at all. Existing
    // installations can hold duplicate addresses because the previous
    // update-then-insert sequence was not atomic, so collapse them into the
    // oldest row before the unique index is added.
    if (!hasIndex('uo_visitor_counter', 'idx_visitor_counter_ip')) {
        // The merge and the delete are separate statements, so the same
        // statement that gives the kept row the group total also empties the
        // rows it is about to replace. Re-running after an interrupted upgrade,
        // or after the index creation failed on an address inserted meanwhile,
        // then recomputes the same total instead of adding the survivors again.
        runQuery(
            "UPDATE uo_visitor_counter c
			INNER JOIN (SELECT MIN(id) AS keep_id, ip, SUM(COALESCE(visits, 0)) AS total
				FROM uo_visitor_counter GROUP BY ip HAVING COUNT(*) > 1) d
				ON (c.ip = d.ip)
			SET c.visits = CASE WHEN c.id = d.keep_id THEN d.total ELSE 0 END",
        );
        runQuery(
            "DELETE c FROM uo_visitor_counter c
			INNER JOIN (SELECT MIN(id) AS keep_id, ip
				FROM uo_visitor_counter GROUP BY ip HAVING COUNT(*) > 1) d
				ON (c.ip = d.ip AND c.id <> d.keep_id)",
        );
        addUniqueIndex('uo_visitor_counter', 'idx_visitor_counter_ip', '(`ip`)');
    }

    // uo_event_log had no secondary indexes, so every filtered or newest-first
    // read scanned and sorted the whole append-only log.
    addIndex('uo_event_log', 'idx_event_log_category_user_time', '(`category`, `user_id`, `time`)');
    addIndex(
        'uo_event_log',
        'idx_event_log_comment_meta',
        '(`category`, `source`, `type`, `id1`, `id2`, `time`)',
    );
    addIndex('uo_event_log', 'idx_event_log_id1_source_time', '(`id1`, `source`, `time`)');
}

function upgrade99()
{
    if (!hasColumn('uo_season', 'banner_image')) {
        addColumn('uo_season', 'banner_image', "varchar(255) DEFAULT NULL");
    }
}

function upgrade100()
{
    DBQuery("CREATE TABLE IF NOT EXISTS `uo_scoresheet_history` (
	  `history_id` int(10) NOT NULL AUTO_INCREMENT,
	  `game` int(10) NOT NULL,
	  `time` datetime NOT NULL DEFAULT current_timestamp(),
	  `user_id` varchar(50) NOT NULL,
	  `ip` varchar(45) DEFAULT NULL,
	  `source` varchar(20) DEFAULT NULL,
	  `target` varchar(20) NOT NULL,
	  `action` varchar(10) NOT NULL,
	  `detail` text DEFAULT NULL,
	  `has_snapshot` tinyint(1) NOT NULL DEFAULT 0,
	  `snapshot` mediumtext DEFAULT NULL,
	  PRIMARY KEY (`history_id`),
	  KEY `idx_scoresheet_history_game_time` (`game`,`time`),
	  KEY `idx_scoresheet_history_restorable` (`game`,`has_snapshot`,`time`),
	  KEY `idx_scoresheet_history_user_time` (`user_id`,`time`),
	  CONSTRAINT `fk_scoresheet_history_game` FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!hasRow("uo_setting", "name", "DisableScoresheetHistory")) {
        runQuery('INSERT INTO uo_setting (name, value) VALUES ("DisableScoresheetHistory", "false")');
    }
}

function upgrade101()
{
    // Archived team stats counted games as wins + losses, which drops draws.
    // Existing rows keep that count; archiving an event again stores the real one.
    if (!hasColumn('uo_team_stats', 'games')) {
        addColumn('uo_team_stats', 'games', "int(5) NOT NULL DEFAULT 0");
        runQuery("UPDATE uo_team_stats SET games = COALESCE(wins, 0) + COALESCE(losses, 0)");
    }
}

function upgrade102()
{
    // Scorekeeping links: a token opens Scorekeeper for one game or for every
    // game in one reservation. Rotating a token deletes its row, which also
    // revokes the grants it gave. The grant's userid has no foreign key, like
    // uo_userproperties: uo_users is still utf8mb3 on older installations,
    // and a utf8mb4 column cannot reference it.
    DBQuery("CREATE TABLE IF NOT EXISTS `uo_scorekeeper_token` (
	  `token_id` int(10) NOT NULL AUTO_INCREMENT,
	  `token` char(32) NOT NULL,
	  `game` int(10) DEFAULT NULL,
	  `reservation` int(10) DEFAULT NULL,
	  `created` datetime NOT NULL DEFAULT current_timestamp(),
	  PRIMARY KEY (`token_id`),
	  UNIQUE KEY `uq_scorekeeper_token` (`token`),
	  UNIQUE KEY `uq_scorekeeper_token_game` (`game`),
	  UNIQUE KEY `uq_scorekeeper_token_reservation` (`reservation`),
	  CONSTRAINT `fk_scorekeeper_token_game` FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE,
	  CONSTRAINT `fk_scorekeeper_token_reservation` FOREIGN KEY (`reservation`) REFERENCES `uo_reservation` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    DBQuery("CREATE TABLE IF NOT EXISTS `uo_scorekeeper_grant` (
	  `grant_id` int(10) NOT NULL AUTO_INCREMENT,
	  `token_id` int(10) NOT NULL,
	  `userid` varchar(50) NOT NULL,
	  `created` datetime NOT NULL DEFAULT current_timestamp(),
	  PRIMARY KEY (`grant_id`),
	  UNIQUE KEY `uq_scorekeeper_grant` (`token_id`,`userid`),
	  KEY `idx_scorekeeper_grant_user` (`userid`),
	  CONSTRAINT `fk_scorekeeper_grant_token` FOREIGN KEY (`token_id`) REFERENCES `uo_scorekeeper_token` (`token_id`) ON DELETE CASCADE ON UPDATE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!hasColumn('uo_season', 'anonymous_scorekeeping')) {
        addColumn('uo_season', 'anonymous_scorekeeping', "tinyint(1) NOT NULL DEFAULT 0");
    }
    // The token an anonymous Scorekeeper session wrote through. No foreign
    // key: the id must outlive a rotated token to keep telling links apart.
    if (!hasColumn('uo_scoresheet_history', 'scorekeeper_token')) {
        addColumn('uo_scoresheet_history', 'scorekeeper_token', "int(10) DEFAULT NULL");
    }
    // The scorekeeping links page counts the anonymous changes per token.
    addIndex(
        'uo_scoresheet_history',
        'idx_scoresheet_history_token_user',
        '(`scorekeeper_token`, `user_id`, `has_snapshot`)',
    );
}

function upgrade103()
{
    // LogPageLoad() updates the counter by page. Without an index that scans
    // and locks the whole table, so concurrent page loads queue behind each
    // other until lock waits time out. Fold duplicate rows first.
    if (!hasIndex('uo_pageload_counter', 'uq_pageload_counter_page')) {
        DBQuery("UPDATE uo_pageload_counter c
            JOIN (SELECT MIN(id) AS keep_id, SUM(COALESCE(loads, 0)) AS total
                  FROM uo_pageload_counter GROUP BY page HAVING COUNT(*) > 1) d ON c.id = d.keep_id
            SET c.loads = d.total");
        DBQuery("DELETE c FROM uo_pageload_counter c
            JOIN (SELECT MIN(id) AS keep_id, page FROM uo_pageload_counter GROUP BY page) d
              ON c.page = d.page AND c.id <> d.keep_id");
        addUniqueIndex('uo_pageload_counter', 'uq_pageload_counter_page', '(`page`)');
    }
}

function upgrade104()
{
    // The app API token a scorekeeping app wrote through. No foreign key,
    // like scorekeeper_token: the id must outlive a deleted token.
    if (!hasColumn('uo_scoresheet_history', 'api_token')) {
        addColumn('uo_scoresheet_history', 'api_token', "int(10) DEFAULT NULL");
    }

    // Stored responses that make API retries idempotent. Holds only token
    // ids, hashes and small JSON, and goes with the game.
    DBQuery("CREATE TABLE IF NOT EXISTS `uo_api_receipt` (
	  `id` int(10) NOT NULL AUTO_INCREMENT,
	  `api_token` int(10) NOT NULL,
	  `scorekeeper_token` int(10) NOT NULL,
	  `game` int(10) NOT NULL,
	  `idempotency_key` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	  `method` varchar(10) NOT NULL,
	  `path` varchar(255) NOT NULL,
	  `request_hash` char(64) NOT NULL,
	  `status` smallint(5) NOT NULL,
	  `response` text DEFAULT NULL,
	  `created` datetime NOT NULL DEFAULT current_timestamp(),
	  PRIMARY KEY (`id`),
	  UNIQUE KEY `uq_api_receipt_key` (`api_token`,`scorekeeper_token`,`game`,`idempotency_key`),
	  KEY `idx_api_receipt_game` (`game`),
	  CONSTRAINT `fk_api_receipt_game` FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function upgrade105()
{
    // The client that made a scorekeeping API write.
    if (!hasColumn('uo_api_receipt', 'user_agent')) {
        addColumn('uo_api_receipt', 'user_agent', "varchar(255) DEFAULT NULL AFTER `response`");
    }
}

function upgrade106()
{
    // Who may use the scorekeeping app in an event: 0 off, 1 event admins,
    // 2 all logged-in users.
    if (!hasColumn('uo_season', 'scorekeeping_app')) {
        addColumn('uo_season', 'scorekeeping_app', "tinyint(1) NOT NULL DEFAULT 0 AFTER `anonymous_scorekeeping`");
    }
}

function upgrade107()
{
    if (!hasColumn('uo_pooltemplate', 'players_per_side')) {
        addColumn('uo_pooltemplate', 'players_per_side', 'tinyint unsigned NOT NULL DEFAULT 0');
    }
    if (!hasColumn('uo_pooltemplate', 'mixed_ratio_rule')) {
        addColumn('uo_pooltemplate', 'mixed_ratio_rule', 'tinyint unsigned NOT NULL DEFAULT 0');
    }
    if (!hasColumn('uo_pooltemplate', 'majority_pull')) {
        addColumn('uo_pooltemplate', 'majority_pull', 'tinyint(1) NOT NULL DEFAULT 0');
    }
    if (!hasColumn('uo_pool', 'players_per_side')) {
        addColumn('uo_pool', 'players_per_side', 'tinyint unsigned NOT NULL DEFAULT 0');
    }
    if (!hasColumn('uo_pool', 'mixed_ratio_rule')) {
        addColumn('uo_pool', 'mixed_ratio_rule', 'tinyint unsigned NOT NULL DEFAULT 0');
    }
    if (!hasColumn('uo_pool', 'majority_pull')) {
        addColumn('uo_pool', 'majority_pull', 'tinyint(1) NOT NULL DEFAULT 0');
    }
    if (!hasColumn('uo_game', 'mixed_ratio_players')) {
        addColumn('uo_game', 'mixed_ratio_players', 'tinyint unsigned DEFAULT NULL');
    }
    if (!hasColumn('uo_game', 'mixed_ratio_pull')) {
        addColumn('uo_game', 'mixed_ratio_pull', 'tinyint(1) NOT NULL DEFAULT 0');
    }
    if (!hasColumn('uo_game', 'mixed_ratio_opening')) {
        addColumn('uo_game', 'mixed_ratio_opening', 'char(1) DEFAULT NULL');
    }
}

function upgrade108()
{
    runQuery("CREATE TABLE IF NOT EXISTS `uo_scoring_pair_stats` (
  `assist` int(10) NOT NULL,
  `scorer` int(10) NOT NULL,
  `connections` int(10) unsigned NOT NULL,
  `last_time` datetime DEFAULT NULL,
  `last_game` int(10) NOT NULL,
  PRIMARY KEY (`assist`,`scorer`),
  KEY `idx_pair_scorer` (`scorer`),
  CONSTRAINT `fk_pair_assist` FOREIGN KEY (`assist`) REFERENCES `uo_player_stats` (`player_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pair_scorer` FOREIGN KEY (`scorer`) REFERENCES `uo_player_stats` (`player_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Keep archived counts on retries, even if the live scoresheet has changed.
    runQuery(
        "INSERT INTO uo_scoring_pair_stats (assist, scorer, connections, last_time, last_game) "
        . ScoringPairSnapshotSql() . " ON DUPLICATE KEY UPDATE connections=uo_scoring_pair_stats.connections",
    );
}

function upgrade109()
{
    // Installations missing these foreign keys can have rows that would block
    // the ALTER TABLE statements below. Remove rows with missing required
    // parents before restoring the constraints.
    runQuery("DELETE st FROM uo_spirit_timeout st LEFT JOIN uo_game g ON g.game_id=st.game
        WHERE st.game IS NOT NULL AND g.game_id IS NULL");
    runQuery("DELETE fs FROM uo_team_final_standing fs
        LEFT JOIN uo_team t ON t.team_id=fs.team_id
        LEFT JOIN uo_series d ON d.series_id=fs.series
        LEFT JOIN uo_season s ON s.season_id=fs.season
        WHERE t.team_id IS NULL OR d.series_id IS NULL OR s.season_id IS NULL");
    runQuery("DELETE ss FROM uo_team_spirit_stats ss
        LEFT JOIN uo_team t ON t.team_id=ss.team_id
        LEFT JOIN uo_spirit_category c ON c.category_id=ss.category_id
        WHERE t.team_id IS NULL OR c.category_id IS NULL");

    // Keep team spirit statistics when only the optional event or division is missing.
    runQuery("UPDATE uo_team_spirit_stats ss LEFT JOIN uo_season s ON s.season_id=ss.season
        SET ss.season=NULL WHERE ss.season IS NOT NULL AND s.season_id IS NULL");
    runQuery("UPDATE uo_team_spirit_stats ss LEFT JOIN uo_series d ON d.series_id=ss.series
        SET ss.series=NULL WHERE ss.series IS NOT NULL AND d.series_id IS NULL");

    addForeignKey('uo_spirit_timeout', 'fk_spirit_timeout_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_final_standing', 'fk_team_final_standing_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_final_standing', 'fk_team_final_standing_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_final_standing', 'fk_team_final_standing_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_category', "FOREIGN KEY (`category_id`) REFERENCES `uo_spirit_category` (`category_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE SET NULL ON UPDATE CASCADE");
}

function upgradeGamePoolSeasonJoinSql($gameAlias, $poolAlias)
{
    if (hasColumn('uo_game', 'pool')) {
        return sprintf('LEFT JOIN uo_pool %s ON (%s.pool = %s.pool_id)', $poolAlias, $gameAlias, $poolAlias);
    }

    return sprintf(
        'LEFT JOIN uo_game_pool gp_%1$s ON (gp_%1$s.game = %2$s.game_id AND gp_%1$s.timetable = 1)
       LEFT JOIN uo_pool %3$s ON (gp_%1$s.pool = %3$s.pool_id)',
        $poolAlias,
        $gameAlias,
        $poolAlias,
    );
}

function upgradeEngineToInnoDb()
{
    $charset = 'utf8mb4';
    $collation = 'utf8mb4_unicode_ci';

    // Clean nullable references and ensure no orphans before conversion.
    cleanupNullableOrphans();
    $errors = findOrphanErrors();
    if (count($errors)) {
        $instructions = "Cannot add foreign keys:\n" . implode("\n", $errors) . "\n";
        throw new Exception($instructions);
    }
    $blockingFkCommands = getCharsetBlockingForeignKeyDropCommands();
    if (count($blockingFkCommands)) {
        $instructions = "Pre-check found foreign keys that can block charset conversion.\n";
        $instructions .= "Run all commands below once, then rerun conversion:\n";
        $instructions .= implode("\n", $blockingFkCommands) . "\n";
        throw new Exception($instructions);
    }

    try {
        runQuery(sprintf(
            "ALTER DATABASE `%s` CHARACTER SET %s COLLATE %s",
            DB_DATABASE,
            $charset,
            $collation,
        ));
    } catch (mysqli_sql_exception $e) {
        throw new Exception(buildConversionFailureInstructions('database', $e->getMessage()), 0, $e);
    }

    $tables = runQuery(sprintf("SHOW TABLES FROM `%s`", DB_DATABASE));
    while ($row = mysqli_fetch_row($tables)) {
        $table = $row[0];
        try {
            runQuery(sprintf(
                "ALTER TABLE `%s` CONVERT TO CHARACTER SET %s COLLATE %s, ENGINE=InnoDB",
                $table,
                $charset,
                $collation,
            ));
        } catch (mysqli_sql_exception $e) {
            throw new Exception(buildConversionFailureInstructions($table, $e->getMessage()), 0, $e);
        }
    }

    // Add foreign keys now that all tables use InnoDB.
    addInnoDbForeignKeys();
}

function buildConversionFailureInstructions($target, $dbError)
{
    $message = "Conversion failed while updating `" . $target . "`\n";
    $message .= "Error: " . $dbError . "\n";
    $message .= "This usually means an existing foreign key blocks charset/engine conversion.\n";

    $constraint = extractConstraintNameFromError($dbError);
    if ($constraint !== null) {
        $details = getForeignKeyDetails($constraint);
        if ($details !== null) {
            $message .= sprintf(
                "Blocking FK `%s` is on `%s` (%s) referencing `%s` (%s).\n",
                $constraint,
                $details['table'],
                implode(', ', $details['columns']),
                $details['ref_table'],
                implode(', ', $details['ref_columns']),
            );
            $message .= "If this is a legacy/custom FK, run:\n";
            $message .= sprintf("Command: ALTER TABLE `%s` DROP FOREIGN KEY `%s`;\n", $details['table'], $constraint);
            $message .= "Then rerun the upgrade.\n";
            return $message;
        }

        $message .= "Find the FK metadata with:\n";
        $message .= "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME\n";
        $message .= "FROM information_schema.KEY_COLUMN_USAGE\n";
        $message .= sprintf("WHERE CONSTRAINT_SCHEMA='%s' AND CONSTRAINT_NAME='%s';\n", DB_DATABASE, DBEscapeString($constraint));
    }

    return $message;
}

function extractConstraintNameFromError($dbError)
{
    if (!preg_match("/constraint '([^']+)'/i", $dbError, $matches)) {
        return null;
    }
    $fullName = $matches[1];
    $parts = explode('/', $fullName);
    return end($parts);
}

function getForeignKeyDetails($constraint)
{
    $query = sprintf(
        "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
		 FROM information_schema.KEY_COLUMN_USAGE
		 WHERE CONSTRAINT_SCHEMA='%s'
		   AND CONSTRAINT_NAME='%s'
		   AND REFERENCED_TABLE_NAME IS NOT NULL
		 ORDER BY ORDINAL_POSITION",
        DBEscapeString(DB_DATABASE),
        DBEscapeString($constraint),
    );

    $result = runQuery($query);
    if (!$result) {
        return null;
    }

    $columns = [];
    $refColumns = [];
    $table = null;
    $refTable = null;
    while ($row = mysqli_fetch_assoc($result)) {
        $table = $row['TABLE_NAME'];
        $refTable = $row['REFERENCED_TABLE_NAME'];
        $columns[] = $row['COLUMN_NAME'];
        $refColumns[] = $row['REFERENCED_COLUMN_NAME'];
    }

    if ($table === null || $refTable === null) {
        return null;
    }

    return [
        'table' => $table,
        'columns' => $columns,
        'ref_table' => $refTable,
        'ref_columns' => $refColumns,
    ];
}

function getCharsetBlockingForeignKeyDropCommands()
{
    $query = sprintf(
        "SELECT DISTINCT
			kcu.TABLE_NAME AS child_table,
			kcu.CONSTRAINT_NAME AS constraint_name
		FROM information_schema.KEY_COLUMN_USAGE kcu
		JOIN information_schema.COLUMNS child_col
			ON child_col.TABLE_SCHEMA = kcu.TABLE_SCHEMA
			AND child_col.TABLE_NAME = kcu.TABLE_NAME
			AND child_col.COLUMN_NAME = kcu.COLUMN_NAME
		JOIN information_schema.COLUMNS parent_col
			ON parent_col.TABLE_SCHEMA = kcu.REFERENCED_TABLE_SCHEMA
			AND parent_col.TABLE_NAME = kcu.REFERENCED_TABLE_NAME
			AND parent_col.COLUMN_NAME = kcu.REFERENCED_COLUMN_NAME
		WHERE kcu.TABLE_SCHEMA = '%s'
			AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
			AND (
				child_col.CHARACTER_SET_NAME IS NOT NULL
				OR parent_col.CHARACTER_SET_NAME IS NOT NULL
			)
		ORDER BY kcu.TABLE_NAME, kcu.CONSTRAINT_NAME",
        DBEscapeString(DB_DATABASE),
    );
    $result = runQuery($query);
    if (!$result) {
        return [];
    }

    $commands = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $commands[] = sprintf(
            "ALTER TABLE `%s` DROP FOREIGN KEY `%s`;",
            $row['child_table'],
            $row['constraint_name'],
        );
    }
    return $commands;
}


function runQuery($query)
{
    global $mysqlconnectionref;
    $result = mysqli_query($mysqlconnectionref, $query);
    if (!$result) {
        DBAbort('runQuery failed', $query, mysqli_error($mysqlconnectionref));
    }
    return $result;
}

function addColumn($table, $column, $type)
{
    if (hasColumn($table, $column)) {
        runQuery("alter table " . $table . " drop column " . $column);
    }
    runQuery("alter table " . $table . " add " . $column . " " . $type);
}
function hasColumn($table, $column)
{
    global $mysqlconnectionref;
    $tableQuery = sprintf("SHOW COLUMNS FROM `%s` LIKE '%s'", $table, DBEscapeString($column));
    $result = mysqli_query($mysqlconnectionref, $tableQuery);
    if (!$result) {
        return false;
    }
    return mysqli_num_rows($result) > 0;
}

function hasIndex($table, $index)
{
    global $mysqlconnectionref;
    $indexQuery = sprintf("SHOW INDEX FROM `%s` WHERE Key_name = '%s'", $table, DBEscapeString($index));
    $result = mysqli_query($mysqlconnectionref, $indexQuery);
    if (!$result) {
        return false;
    }
    return mysqli_num_rows($result) > 0;
}

function addIndex($table, $index, $definition)
{
    if (hasIndex($table, $index)) {
        return;
    }
    runQuery(sprintf("ALTER TABLE `%s` ADD INDEX `%s` %s", $table, $index, $definition));
}

/**
 * Add a unique index if it does not already exist.
 *
 * The caller is responsible for removing duplicate values first.
 */
function addUniqueIndex($table, $index, $definition)
{
    if (hasIndex($table, $index)) {
        return;
    }
    runQuery(sprintf("ALTER TABLE `%s` ADD UNIQUE INDEX `%s` %s", $table, $index, $definition));
}

/**
 * Add a foreign key if it does not already exist.
 */
function addForeignKey($table, $constraint, $definition)
{
    $existsQuery = sprintf(
        "SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = '%s' AND TABLE_NAME = '%s' AND CONSTRAINT_NAME = '%s' AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
        DBEscapeString(DB_DATABASE),
        DBEscapeString($table),
        DBEscapeString($constraint),
    );
    $exists = runQuery($existsQuery);
    if ($exists && mysqli_num_rows($exists) > 0) {
        return;
    }

    runQuery(sprintf("ALTER TABLE `%s` ADD CONSTRAINT `%s` %s", $table, $constraint, $definition));
}

/**
 * Drop a foreign key if it exists.
 */
function dropForeignKey($table, $constraint)
{
    $existsQuery = sprintf(
        "SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = '%s' AND TABLE_NAME = '%s' AND CONSTRAINT_NAME = '%s' AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
        DBEscapeString(DB_DATABASE),
        DBEscapeString($table),
        DBEscapeString($constraint),
    );
    $exists = runQuery($existsQuery);
    if (!$exists || mysqli_num_rows($exists) == 0) {
        return;
    }

    runQuery(sprintf("ALTER TABLE `%s` DROP FOREIGN KEY `%s`", $table, $constraint));
}

/**
 * Null out nullable references that point to missing parents.
 */
function cleanupNullableOrphans()
{
    $cleanup = [
        "UPDATE uo_club c LEFT JOIN uo_country k ON k.country_id = c.country SET c.country = NULL WHERE c.country IS NOT NULL AND (c.country = 0 OR k.country_id IS NULL)",
        "UPDATE uo_team t LEFT JOIN uo_club c ON c.club_id = t.club SET t.club = NULL WHERE t.club IS NOT NULL AND (t.club = 0 OR c.club_id IS NULL)",
        "UPDATE uo_team t LEFT JOIN uo_country c ON c.country_id = t.country SET t.country = NULL WHERE t.country IS NOT NULL AND (t.country = 0 OR c.country_id IS NULL)",
        "UPDATE uo_team t LEFT JOIN uo_pool p ON p.pool_id = t.pool SET t.pool = NULL WHERE t.pool IS NOT NULL AND (t.pool = 0 OR p.pool_id IS NULL)",
        "UPDATE uo_team t LEFT JOIN uo_series s ON s.series_id = t.series SET t.series = NULL WHERE t.series IS NOT NULL AND (t.series = 0 OR s.series_id IS NULL)",
        "UPDATE uo_player p LEFT JOIN uo_team t ON t.team_id = p.team SET p.team = NULL WHERE p.team IS NOT NULL AND (p.team = 0 OR t.team_id IS NULL)",
        "UPDATE uo_player p LEFT JOIN uo_player_profile pr ON pr.profile_id = p.profile_id SET p.profile_id = NULL WHERE p.profile_id IS NOT NULL AND (p.profile_id = 0 OR pr.profile_id IS NULL)",
        "UPDATE uo_game g LEFT JOIN uo_team t ON t.team_id = g.hometeam SET g.hometeam = NULL WHERE g.hometeam IS NOT NULL AND (g.hometeam = 0 OR t.team_id IS NULL)",
        "UPDATE uo_game g LEFT JOIN uo_team t ON t.team_id = g.visitorteam SET g.visitorteam = NULL WHERE g.visitorteam IS NOT NULL AND (g.visitorteam = 0 OR t.team_id IS NULL)",
        "UPDATE uo_game g LEFT JOIN uo_reservation r ON r.id = g.reservation SET g.reservation = NULL WHERE g.reservation IS NOT NULL AND (g.reservation = 0 OR r.id IS NULL)",
        "UPDATE uo_reservation r LEFT JOIN uo_location l ON l.id = r.location SET r.location = NULL WHERE r.location IS NOT NULL AND (r.location = 0 OR l.id IS NULL)",
        "UPDATE uo_goal go LEFT JOIN uo_player p ON p.player_id = go.assist SET go.assist = NULL WHERE go.assist IS NOT NULL AND (go.assist = 0 OR p.player_id IS NULL)",
        "UPDATE uo_goal go LEFT JOIN uo_player p ON p.player_id = go.scorer SET go.scorer = NULL WHERE go.scorer IS NOT NULL AND (go.scorer = 0 OR p.player_id IS NULL)",
        "UPDATE uo_moveteams m LEFT JOIN uo_scheduling_name s ON s.scheduling_id = m.scheduling_id SET m.scheduling_id = NULL WHERE m.scheduling_id IS NOT NULL AND (m.scheduling_id = 0 OR s.scheduling_id IS NULL)",
        "UPDATE uo_series s LEFT JOIN uo_pooltemplate pt ON pt.template_id = s.pool_template SET s.pool_template = NULL WHERE s.pool_template IS NOT NULL AND (s.pool_template = 0 OR pt.template_id IS NULL)",
        "UPDATE uo_defense d LEFT JOIN uo_player p ON p.player_id = d.author SET d.author = NULL WHERE d.author IS NOT NULL AND (d.author = 0 OR p.player_id IS NULL)",
    ];
    foreach ($cleanup as $q) {
        runQuery($q);
    }

    if (hasTable('uo_team_final_standing')) {
        runQuery("DELETE fs FROM uo_team_final_standing fs
            LEFT JOIN uo_season se ON se.season_id = fs.season
            LEFT JOIN uo_series s ON s.series_id = fs.series
            LEFT JOIN uo_team t ON t.team_id = fs.team_id
            WHERE se.season_id IS NULL OR s.series_id IS NULL OR t.team_id IS NULL");
    }
}

/**
 * Return a list of orphan error strings blocking FK creation.
 */
function findOrphanErrors()
{
    $errors = [];
    $orphanChecks = [
        "uo_club.country" => "SELECT 1 FROM uo_club c LEFT JOIN uo_country k ON k.country_id = c.country WHERE c.country IS NOT NULL AND k.country_id IS NULL LIMIT 1",
        "uo_team.club" => "SELECT 1 FROM uo_team t LEFT JOIN uo_club c ON c.club_id = t.club WHERE t.club IS NOT NULL AND c.club_id IS NULL LIMIT 1",
        "uo_team.country" => "SELECT 1 FROM uo_team t LEFT JOIN uo_country c ON c.country_id = t.country WHERE t.country IS NOT NULL AND c.country_id IS NULL LIMIT 1",
        "uo_team.pool" => "SELECT 1 FROM uo_team t LEFT JOIN uo_pool p ON p.pool_id = t.pool WHERE t.pool IS NOT NULL AND p.pool_id IS NULL LIMIT 1",
        "uo_team.series" => "SELECT 1 FROM uo_team t LEFT JOIN uo_series s ON s.series_id = t.series WHERE t.series IS NOT NULL AND s.series_id IS NULL LIMIT 1",
        "uo_player.team" => "SELECT 1 FROM uo_player p LEFT JOIN uo_team t ON t.team_id = p.team WHERE p.team IS NOT NULL AND t.team_id IS NULL LIMIT 1",
        "uo_player.profile_id" => "SELECT 1 FROM uo_player p LEFT JOIN uo_player_profile pr ON pr.profile_id = p.profile_id WHERE p.profile_id IS NOT NULL AND pr.profile_id IS NULL LIMIT 1",
        "uo_team_profile.team_id" => "SELECT 1 FROM uo_team_profile tp LEFT JOIN uo_team t ON t.team_id = tp.team_id WHERE t.team_id IS NULL LIMIT 1",
        "uo_player_stats.player_id" => "SELECT 1 FROM uo_player_stats ps LEFT JOIN uo_player p ON p.player_id = ps.player_id WHERE p.player_id IS NULL LIMIT 1",
        "uo_player_stats.profile_id" => "SELECT 1 FROM uo_player_stats ps LEFT JOIN uo_player_profile pr ON pr.profile_id = ps.profile_id WHERE pr.profile_id IS NULL LIMIT 1",
        "uo_player_stats.team" => "SELECT 1 FROM uo_player_stats ps LEFT JOIN uo_team t ON t.team_id = ps.team WHERE ps.team IS NOT NULL AND t.team_id IS NULL LIMIT 1",
        "uo_player_stats.series" => "SELECT 1 FROM uo_player_stats ps LEFT JOIN uo_series s ON s.series_id = ps.series WHERE ps.series IS NOT NULL AND s.series_id IS NULL LIMIT 1",
        "uo_player_stats.season" => "SELECT 1 FROM uo_player_stats ps LEFT JOIN uo_season se ON se.season_id = ps.season WHERE ps.season IS NOT NULL AND se.season_id IS NULL LIMIT 1",
        "uo_game.hometeam/visitorteam" => "SELECT 1 FROM uo_game g LEFT JOIN uo_team t1 ON t1.team_id = g.hometeam LEFT JOIN uo_team t2 ON t2.team_id = g.visitorteam WHERE (g.hometeam IS NOT NULL AND t1.team_id IS NULL) OR (g.visitorteam IS NOT NULL AND t2.team_id IS NULL) LIMIT 1",
        "uo_game.reservation" => "SELECT 1 FROM uo_game g LEFT JOIN uo_reservation r ON r.id = g.reservation WHERE g.reservation IS NOT NULL AND r.id IS NULL LIMIT 1",
        "uo_goal.game" => "SELECT 1 FROM uo_goal go LEFT JOIN uo_game g ON g.game_id = go.game WHERE go.game IS NOT NULL AND g.game_id IS NULL LIMIT 1",
        "uo_goal.assist/scorer" => "SELECT 1 FROM uo_goal go LEFT JOIN uo_player p1 ON p1.player_id = go.assist LEFT JOIN uo_player p2 ON p2.player_id = go.scorer WHERE (go.assist IS NOT NULL AND p1.player_id IS NULL) OR (go.scorer IS NOT NULL AND p2.player_id IS NULL) LIMIT 1",
        "uo_played.player/game" => "SELECT 1 FROM uo_played pl LEFT JOIN uo_player p ON p.player_id = pl.player LEFT JOIN uo_game g ON g.game_id = pl.game WHERE p.player_id IS NULL OR g.game_id IS NULL LIMIT 1",
        "uo_timeout.game" => "SELECT 1 FROM uo_timeout ti LEFT JOIN uo_game g ON g.game_id = ti.game WHERE ti.game IS NOT NULL AND g.game_id IS NULL LIMIT 1",
        "uo_spirit_timeout.game" => "SELECT 1 FROM uo_spirit_timeout sti LEFT JOIN uo_game g ON g.game_id = sti.game WHERE sti.game IS NOT NULL AND g.game_id IS NULL LIMIT 1",
        "uo_gameevent.game" => "SELECT 1 FROM uo_gameevent ge LEFT JOIN uo_game g ON g.game_id = ge.game WHERE ge.game IS NOT NULL AND g.game_id IS NULL LIMIT 1",
        "uo_game_pool.game/pool" => "SELECT 1 FROM uo_game_pool gp LEFT JOIN uo_game g ON g.game_id = gp.game LEFT JOIN uo_pool p ON p.pool_id = gp.pool WHERE (gp.game IS NOT NULL AND g.game_id IS NULL) OR (gp.pool IS NOT NULL AND p.pool_id IS NULL) LIMIT 1",
        "uo_reservation.location" => "SELECT 1 FROM uo_reservation r LEFT JOIN uo_location l ON l.id = r.location WHERE r.location IS NOT NULL AND l.id IS NULL LIMIT 1",
        "uo_location_info.location_id" => "SELECT 1 FROM uo_location_info li LEFT JOIN uo_location l ON l.id = li.location_id WHERE li.location_id IS NOT NULL AND l.id IS NULL LIMIT 1",
        "uo_moveteams.frompool/topool" => "SELECT 1 FROM uo_moveteams m LEFT JOIN uo_pool p1 ON p1.pool_id = m.frompool LEFT JOIN uo_pool p2 ON p2.pool_id = m.topool WHERE p1.pool_id IS NULL OR p2.pool_id IS NULL LIMIT 1",
        "uo_moveteams.scheduling_id" => "SELECT 1 FROM uo_moveteams m LEFT JOIN uo_scheduling_name s ON s.scheduling_id = m.scheduling_id WHERE m.scheduling_id IS NOT NULL AND s.scheduling_id IS NULL LIMIT 1",
        "uo_movingtime.season/fromlocation/tolocation" => "SELECT 1 FROM uo_movingtime mt LEFT JOIN uo_season se ON se.season_id = mt.season LEFT JOIN uo_location l1 ON l1.id = mt.fromlocation LEFT JOIN uo_location l2 ON l2.id = mt.tolocation WHERE se.season_id IS NULL OR l1.id IS NULL OR l2.id IS NULL LIMIT 1",
        "uo_series.pool_template" => "SELECT 1 FROM uo_series s LEFT JOIN uo_pooltemplate pt ON pt.template_id = s.pool_template WHERE s.pool_template IS NOT NULL AND pt.template_id IS NULL LIMIT 1",
        "uo_enrolledteam.series/userid" => "SELECT 1 FROM uo_enrolledteam e LEFT JOIN uo_series s ON s.series_id = e.series LEFT JOIN uo_users u ON u.userid = e.userid WHERE s.series_id IS NULL OR u.userid IS NULL LIMIT 1",
        "uo_extraemail.userid" => "SELECT 1 FROM uo_extraemail ex LEFT JOIN uo_users u ON u.userid = ex.userid WHERE ex.userid IS NOT NULL AND u.userid IS NULL LIMIT 1",
        "uo_extraemailrequest.userid" => "SELECT 1 FROM uo_extraemailrequest ex LEFT JOIN uo_users u ON u.userid = ex.userid WHERE ex.userid IS NOT NULL AND u.userid IS NULL LIMIT 1",
        "uo_spirit_score.game/team/category" => "SELECT 1 FROM uo_spirit_score ss LEFT JOIN uo_game g ON g.game_id = ss.game_id LEFT JOIN uo_team t ON t.team_id = ss.team_id LEFT JOIN uo_spirit_category c ON c.category_id = ss.category_id WHERE g.game_id IS NULL OR t.team_id IS NULL OR c.category_id IS NULL LIMIT 1",
        "uo_defense.game/author" => "SELECT 1 FROM uo_defense d LEFT JOIN uo_game g ON g.game_id = d.game LEFT JOIN uo_player p ON p.player_id = d.author WHERE g.game_id IS NULL OR (d.author IS NOT NULL AND p.player_id IS NULL) LIMIT 1",
    ];
    foreach ($orphanChecks as $label => $query) {
        $res = runQuery($query);
        if ($res && mysqli_num_rows($res) > 0) {
            $errors[] = "Orphaned rows for " . $label . ".\n";
        }
    }
    if (hasTable('uo_team_final_standing')) {
        $res = runQuery("SELECT 1 FROM uo_team_final_standing fs
            LEFT JOIN uo_season se ON se.season_id = fs.season
            LEFT JOIN uo_series s ON s.series_id = fs.series
            LEFT JOIN uo_team t ON t.team_id = fs.team_id
            WHERE se.season_id IS NULL OR s.series_id IS NULL OR t.team_id IS NULL
            LIMIT 1");
        if ($res && mysqli_num_rows($res) > 0) {
            $errors[] = "Orphaned rows for uo_team_final_standing season/series/team.\n";
        }
    }
    return $errors;
}

/**
 * Define the InnoDB foreign keys used by the schema.
 * This is applied after converting engines/charset to avoid MyISAM errors.
 */
function addInnoDbForeignKeys()
{
    addForeignKey('uo_club', 'fk_club_country', "FOREIGN KEY (`country`) REFERENCES `uo_country` (`country_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_team', 'fk_team_club', "FOREIGN KEY (`club`) REFERENCES `uo_club` (`club_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_team', 'fk_team_country', "FOREIGN KEY (`country`) REFERENCES `uo_country` (`country_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_team', 'fk_team_pool', "FOREIGN KEY (`pool`) REFERENCES `uo_pool` (`pool_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_team', 'fk_team_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_team_profile', 'fk_team_profile_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_team_stats', 'fk_team_stats_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_stats', 'fk_team_stats_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_team_stats', 'fk_team_stats_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    if (hasTable('uo_team_final_standing')) {
        addForeignKey('uo_team_final_standing', 'fk_team_final_standing_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE CASCADE ON UPDATE CASCADE");
        addForeignKey('uo_team_final_standing', 'fk_team_final_standing_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE CASCADE ON UPDATE CASCADE");
        addForeignKey('uo_team_final_standing', 'fk_team_final_standing_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    }

    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_team_spirit_stats', 'fk_team_spirit_stats_category', "FOREIGN KEY (`category_id`) REFERENCES `uo_spirit_category` (`category_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_player', 'fk_player_team', "FOREIGN KEY (`team`) REFERENCES `uo_team` (`team_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_player', 'fk_player_profile', "FOREIGN KEY (`profile_id`) REFERENCES `uo_player_profile` (`profile_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_player_stats', 'fk_player_stats_player', "FOREIGN KEY (`player_id`) REFERENCES `uo_player` (`player_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_player_stats', 'fk_player_stats_profile', "FOREIGN KEY (`profile_id`) REFERENCES `uo_player_profile` (`profile_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_player_stats', 'fk_player_stats_team', "FOREIGN KEY (`team`) REFERENCES `uo_team` (`team_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_player_stats', 'fk_player_stats_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_player_stats', 'fk_player_stats_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_game', 'fk_game_hometeam', "FOREIGN KEY (`hometeam`) REFERENCES `uo_team` (`team_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_game', 'fk_game_visitorteam', "FOREIGN KEY (`visitorteam`) REFERENCES `uo_team` (`team_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_game', 'fk_game_reservation', "FOREIGN KEY (`reservation`) REFERENCES `uo_reservation` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_goal', 'fk_goal_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_goal', 'fk_goal_assist', "FOREIGN KEY (`assist`) REFERENCES `uo_player` (`player_id`) ON DELETE SET NULL ON UPDATE CASCADE");
    addForeignKey('uo_goal', 'fk_goal_scorer', "FOREIGN KEY (`scorer`) REFERENCES `uo_player` (`player_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_played', 'fk_played_player', "FOREIGN KEY (`player`) REFERENCES `uo_player` (`player_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_played', 'fk_played_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_timeout', 'fk_timeout_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_spirit_timeout', 'fk_spirit_timeout_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_gameevent', 'fk_gameevent_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_game_pool', 'fk_game_pool_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_game_pool', 'fk_game_pool_pool', "FOREIGN KEY (`pool`) REFERENCES `uo_pool` (`pool_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_reservation', 'fk_reservation_location', "FOREIGN KEY (`location`) REFERENCES `uo_location` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_location_info', 'fk_location_info_location', "FOREIGN KEY (`location_id`) REFERENCES `uo_location` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_moveteams', 'fk_moveteams_frompool', "FOREIGN KEY (`frompool`) REFERENCES `uo_pool` (`pool_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_moveteams', 'fk_moveteams_topool', "FOREIGN KEY (`topool`) REFERENCES `uo_pool` (`pool_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_moveteams', 'fk_moveteams_scheduling', "FOREIGN KEY (`scheduling_id`) REFERENCES `uo_scheduling_name` (`scheduling_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_movingtime', 'fk_movingtime_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_movingtime', 'fk_movingtime_fromlocation', "FOREIGN KEY (`fromlocation`) REFERENCES `uo_location` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_movingtime', 'fk_movingtime_tolocation', "FOREIGN KEY (`tolocation`) REFERENCES `uo_location` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_series', 'fk_series_pooltemplate', "FOREIGN KEY (`pool_template`) REFERENCES `uo_pooltemplate` (`template_id`) ON DELETE SET NULL ON UPDATE CASCADE");

    addForeignKey('uo_enrolledteam', 'fk_enrolledteam_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_enrolledteam', 'fk_enrolledteam_user', "FOREIGN KEY (`userid`) REFERENCES `uo_users` (`userid`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_extraemail', 'fk_extraemail_user', "FOREIGN KEY (`userid`) REFERENCES `uo_users` (`userid`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_extraemailrequest', 'fk_extraemailrequest_user', "FOREIGN KEY (`userid`) REFERENCES `uo_users` (`userid`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_spirit_score', 'fk_spirit_score_game', "FOREIGN KEY (`game_id`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_spirit_score', 'fk_spirit_score_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_spirit_score', 'fk_spirit_score_category', "FOREIGN KEY (`category_id`) REFERENCES `uo_spirit_category` (`category_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_season_round', 'fk_season_round_season', "FOREIGN KEY (`season`) REFERENCES `uo_season` (`season_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_season_round', 'fk_season_round_series', "FOREIGN KEY (`series`) REFERENCES `uo_series` (`series_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_season_points', 'fk_season_points_round', "FOREIGN KEY (`round_id`) REFERENCES `uo_season_round` (`round_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_season_points', 'fk_season_points_team', "FOREIGN KEY (`team_id`) REFERENCES `uo_team` (`team_id`) ON DELETE CASCADE ON UPDATE CASCADE");

    addForeignKey('uo_defense', 'fk_defense_game', "FOREIGN KEY (`game`) REFERENCES `uo_game` (`game_id`) ON DELETE CASCADE ON UPDATE CASCADE");
    addForeignKey('uo_defense', 'fk_defense_author', "FOREIGN KEY (`author`) REFERENCES `uo_player` (`player_id`) ON DELETE SET NULL ON UPDATE CASCADE");
}

function hasRow($table, $column, $value)
{
    global $mysqlconnectionref;
    $query = "SELECT * FROM $table WHERE $column='" . $value . "'";
    $result = mysqli_query($mysqlconnectionref, $query);
    return mysqli_num_rows($result);
}

function hasTable($table)
{
    global $mysqlconnectionref;
    $query = sprintf("SHOW TABLES FROM `%s`", DB_DATABASE);
    $tables = mysqli_query($mysqlconnectionref, $query);
    while (list($temp) = mysqli_fetch_array($tables)) {
        if ($temp == $table) {
            return true;
        }
    }
    return false;
}
function getPositions($pos)
{
    $startingpos = explode("-", $pos);
    if (count($startingpos) == 2) {
        $temp = [];
        for ($j = (int) $startingpos[0]; $j <= (int) $startingpos[1]; $j++) {
            $temp[] = $j;
        }
        return $temp;
    } else {
        return explode(",", $pos);
    }
}

function renameTable($oldtable, $newtable)
{
    global $mysqlconnectionref;
    $query = "SHOW COLUMNS FROM $newtable";
    $result = mysqli_query($mysqlconnectionref, $query);
    if ($result) {
        return true;
    }
    $query = "RENAME TABLE $oldtable TO $newtable";
    runQuery($query);
    return true;
}

function renameField($table, $oldfield, $newfield)
{
    if (hasColumn($table, $newfield)) {
        return true;
    }
    $query = "SHOW COLUMNS FROM $table WHERE FIELD='" . $oldfield . "'";
    $result = DBQuery($query);
    if ($row = mysqli_fetch_assoc($result)) {
        $query = "ALTER TABLE $table CHANGE $oldfield $newfield " . $row['Type'];
        if ($row['Null'] == "YES") {
            $query .= " NULL ";
        } else {
            $query .= " NOT NULL ";
        }
        runQuery($query);
    }
    return true;
}

function changeToAutoIncrementField($table, $field)
{
    $query = "SHOW COLUMNS FROM $table WHERE FIELD='" . $field . "'";
    $result = DBQuery($query);
    if ($row = mysqli_fetch_assoc($result)) {
        $query = "ALTER TABLE $table CHANGE $field $field " . $row['Type'] . " NOT NULL auto_increment";
        runQuery($query);
    }
    return true;
}

function dropField($table, $field)
{
    if (hasColumn($table, $field)) {
        $query = "ALTER TABLE $table DROP $field";
        $result = DBQuery($query);
        if ($result) {
            return true;
        } else {
            return false;
        }
    }
    return true;
}

function copyProfileImages()
{

    //club images
    $results = runQuery("SELECT * FROM uo_club WHERE image IS NOT NULL");
    while ($row = mysqli_fetch_assoc($results)) {
        $image = GetImage($row['image']);
        if ($image) {
            $type = $image['image_type'];
            $data = $image['image'];
            $org = imagecreatefromstring($data);
            $target = "" . UPLOAD_DIR . "";
            if (!is_dir($target)) {
                recur_mkdirs($target, 0775);
            }
            switch ($type) {
                case "image/jpeg":
                case "image/pjpeg":
                    $target .= "tmp.jpg";
                    imagejpeg($org, $target);
                    break;
                case "image/png":
                    $target .= "tmp.png";
                    imagepng($org, $target);
                    break;
                case "image/gif":
                    $target .= "tmp.gif";
                    imagegif($org, $target);
                    break;
            }
            $imgname = time() . $row['club_id'] . ".jpg";
            $basedir = "" . UPLOAD_DIR . "clubs/" . $row['club_id'] . "/";
            if (!is_dir($basedir)) {
                recur_mkdirs($basedir, 0775);
                recur_mkdirs($basedir . "thumbs/", 0775);
            }

            ConvertToJpeg($target, $basedir . $imgname);
            CreateThumb($basedir . $imgname, $basedir . "thumbs/" . $imgname, 160, 120);
            $query = sprintf(
                "UPDATE uo_club SET profile_image='%s' WHERE club_id='%s'",
                DBEscapeString($imgname),
                DBEscapeString($row['club_id']),
            );
            runQuery($query);
            unlink($target);
        }
    }

    //team images
    $results = runQuery("SELECT * FROM uo_team_profile WHERE image IS NOT NULL");
    while ($row = mysqli_fetch_assoc($results)) {
        $image = GetImage($row['image']);
        if ($image) {
            $type = $image['image_type'];
            $data = $image['image'];
            $org = imagecreatefromstring($data);
            $target = "" . UPLOAD_DIR . "";
            if (!is_dir($target)) {
                recur_mkdirs($target, 0775);
            }
            switch ($type) {
                case "image/jpeg":
                case "image/pjpeg":
                    $target .= "tmp.jpg";
                    imagejpeg($org, $target);
                    break;
                case "image/png":
                    $target .= "tmp.png";
                    imagepng($org, $target);
                    break;
                case "image/gif":
                    $target .= "tmp.gif";
                    imagegif($org, $target);
                    break;
            }
            $imgname = time() . $row['team_id'] . ".jpg";
            $basedir = "" . UPLOAD_DIR . "teams/" . $row['team_id'] . "/";
            if (!is_dir($basedir)) {
                recur_mkdirs($basedir, 0775);
                recur_mkdirs($basedir . "thumbs/", 0775);
            }

            ConvertToJpeg($target, $basedir . $imgname);
            CreateThumb($basedir . $imgname, $basedir . "thumbs/" . $imgname, 320, 240);
            $query = sprintf(
                "UPDATE uo_team_profile SET profile_image='%s' WHERE team_id='%s'",
                DBEscapeString($imgname),
                DBEscapeString($row['team_id']),
            );
            runQuery($query);
            unlink($target);
        }
    }

    //player images
    $results = runQuery("SELECT * FROM uo_player_profile WHERE image IS NOT NULL");
    while ($row = mysqli_fetch_assoc($results)) {
        $image = GetImage($row['image']);
        if ($image) {
            $type = $image['image_type'];
            $data = $image['image'];
            $org = imagecreatefromstring($data);
            $target = "" . UPLOAD_DIR . "";
            if (!is_dir($target)) {
                recur_mkdirs($target, 0775);
            }
            switch ($type) {
                case "image/jpeg":
                case "image/pjpeg":
                    $target .= "tmp.jpg";
                    imagejpeg($org, $target);
                    break;
                case "image/png":
                    $target .= "tmp.png";
                    imagepng($org, $target);
                    break;
                case "image/gif":
                    $target .= "tmp.gif";
                    imagegif($org, $target);
                    break;
            }
            $imgname = time() . $row['accreditation_id'] . ".jpg";
            $basedir = "" . UPLOAD_DIR . "players/" . $row['accreditation_id'] . "/";
            if (!is_dir($basedir)) {
                recur_mkdirs($basedir, 0775);
                recur_mkdirs($basedir . "thumbs/", 0775);
            }

            ConvertToJpeg($target, $basedir . $imgname);
            CreateThumb($basedir . $imgname, $basedir . "thumbs/" . $imgname, 120, 160);
            $query = sprintf(
                "UPDATE uo_player_profile SET profile_image='%s' WHERE accreditation_id='%s'",
                DBEscapeString($imgname),
                DBEscapeString($row['accreditation_id']),
            );
            runQuery($query);
            unlink($target);
        }
    }
}
