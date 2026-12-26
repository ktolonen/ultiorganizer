<?php

require_once __DIR__ . '/include_only.guard.php';
denyDirectLibAccess(__FILE__);

require_once __DIR__ . '/hsvclass/HSVClass.php';
require_once __DIR__ . '/comment.functions.php';
require_once __DIR__ . '/spirit.functions.php';

if (!function_exists('convertToUtf8')) {
    function convertToUtf8($value, $sourceEncoding = 'ISO-8859-1')
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value)) {
            $value = (string) $value;
        }

        // If the value already is valid UTF-8 just return it.
        if (function_exists('mb_check_encoding') && mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        // Try the declared source encoding first.
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($value, 'UTF-8', $sourceEncoding);
            if ($converted !== false && (!function_exists('mb_check_encoding') || mb_check_encoding($converted, 'UTF-8'))) {
                return $converted;
            }
        }

        // Fallback conversions for environments without mbstring.
        if (function_exists('iconv')) {
            $converted = @iconv($sourceEncoding, 'UTF-8//TRANSLIT', $value);
            if ($converted !== false && (!function_exists('mb_check_encoding') || mb_check_encoding($converted, 'UTF-8'))) {
                return $converted;
            }
        }

        // Strip out any invalid bytes to avoid failing DB inserts.
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            if ($converted !== false) {
                return $converted;
            }
        }

        return $value;
    }
}

if (!function_exists('normalizeTextInput')) {
    function normalizeTextInput($value, $sourceEncoding = 'ISO-8859-1')
    {
        return convertToUtf8(trim(urldecode($value)), $sourceEncoding);
    }
}

function SafeDivide($dividend, $divisor)
{
    if (!isset($divisor) || $divisor == 0) {
        $result = 0;
    } else {
        $result = $dividend / $divisor;
    }

    return $result;
}

function SecToMin($sec)
{
    $s = intval($sec);
    $str = $s % 60;

    if ($str < 10) {
        $str = "0" . $str;
    }

    $s = $s / 60;
    return (intval($s) . "." . $str);
}

function Hours($timestamp)
{
    $datetime = strtotime($timestamp);
    $hours = date('H', $datetime);

    return intval($hours);
}

function Minutes($timestamp)
{
    $datetime = strtotime($timestamp);
    $min = date('i', $datetime);

    return intval($min);
}

function WeekdayString($timestamp, $cap)
{
    //$datetime = date_create($timestamp);
    //$weekday = date_format($datetime, 'w');
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $weekday = date('w', $datetime);
    switch ($weekday) {
        case 0:
            $weekday = $cap ? _("Sun") : _("Sunday");
            break;
        case 1:
            $weekday = $cap ? _("Mon") : _("Monday");
            break;
        case 2:
            $weekday = $cap ? _("Tue") : _("Tuesday");
            break;
        case 3:
            $weekday = $cap ? _("Wed") : _("Wednesday");
            break;
        case 4:
            $weekday = $cap ? _("Thu") : _("Thursday");
            break;
        case 5:
            $weekday = $cap ? _("Fri") : _("Friday");
            break;
        case 6:
            $weekday = $cap ? _("Sat") : _("Saturday");
            break;
        default:
            $weekday = '';
            break;
    }

    return $weekday;
}

function ShortDate($timestamp)
{
    //$datetime = date_create($timestamp);
    //$shortdate = date_format($datetime, 'j.n.Y');
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $shortdate = date('j.n.Y', $datetime);
    return $shortdate;
}

function ShortEnDate($timestamp)
{
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $shortdate = date('Y-m-d', $datetime);
    return $shortdate;
}

function JustDate($timestamp)
{
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $shortdate = date('j.n.', $datetime);
    return $shortdate;
}

function DefWeekDateFormat($timestamp)
{
    return WeekdayString($timestamp, true) . " " . ShortDate($timestamp);
}

function DefHourFormat($timestamp)
{
    //$datetime = date_create($timestamp);
    //$hours = date_format($datetime, 'H:i');
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $hours = date('H:i', $datetime);

    return $hours;
}

function DefTimeFormat($timestamp)
{
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $shorttime = date('j.n.Y H:i', $datetime);
    return $shorttime;
}

function ShortTimeFormat($timestamp)
{
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $shorttime = date('j.n. H:i', $datetime);
    return $shorttime;
}

function LongTimeFormat($timestamp)
{
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $shorttime = date('j.n.Y H:i:s', $datetime);
    return $shorttime;
}

function ISOTimeFormat($timestamp)
{
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $timestr = date('c', $datetime);
    return $timestr;
}

function DefBirthdayFormat($timestamp)
{
    //$datetime = date_create($timestamp);
    //$hours = date_format($datetime, 'd.m.Y');
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $hours = date('d.m.Y', $datetime);
    return $hours;
}

function TimeToIcal($timestamp)
{
    //$datetime = date_create($timestamp);
    //$time = date_format($datetime, 'Ymd\THi00');
    if (empty($timestamp)) {
        return "";
    }
    $datetime = strtotime($timestamp);
    $time = date('Ymd\THi00', $datetime);
    return $time;
}

function DefTimestamp()
{
    return date('H:i:s', time());
}

function TimeToSec($timestamp)
{
    if (empty($timestamp)) {
        return 0;
    }
    $format = substr_count($timestamp, ".");
    $secs = 0;

    //mm
    if ($format == 0) {
        $secs = intval($timestamp) * 60;
    }
    //mm.ss
    elseif ($format == 1) {
        $tmp1 = strtok($timestamp, ".");
        $tmp2 = strtok(".");
        $secs = intval($tmp1) * 60 + intval($tmp2);
    }
    //hh.mm.ss
    elseif ($format == 2) {
        $tmp1 = strtok($timestamp, ".");
        $tmp2 = strtok(".");
        $tmp3 = strtok(".");
        $secs = intval($tmp1) * 3600 + intval($tmp2) * 60 + intval($tmp3);
    }
    return $secs;
}

function ToInternalTimeFormat($timestamp)
{
    if (empty($timestamp)) {
        $timestamp = "1.1.1971 00:00"; //safer option since depending of timezone 1.1.1970 can cause error
    } elseif (!uo_strptime($timestamp, DATE_FORMAT)) {
        if (!uo_strptime($timestamp . " 00:00", DATE_FORMAT)) {
            $timestamp = "1.1.1971 00:00"; //safer option since depending of timezone 1.1.1970 can cause error
        } else {
            $timestamp .= " 00:00";
        }
    }
    $datearr = uo_strptime($timestamp, DATE_FORMAT);
    return (1900 + $datearr['tm_year']) . "-" . ($datearr['tm_mon'] + 1) . "-" . $datearr['tm_mday'] . " " . $datearr['tm_hour'] . ":" . $datearr['tm_min'] . ":00";
}

function isEmptyDate($timestamp)
{
    if (empty($timestamp)) {
        return true;
    }
    $datetime = strtotime($timestamp);
    $time = date('j.n.Y H:i', $datetime);

    if (strcmp("1.1.1971 00:00", $time) == 0) {
        return true;
    }
    if (strcmp("1.1.1970 00:00", $time) == 0) {
        return true;
    }

    return false;
}

function EpocToMysql($epoc)
{
    return date('Y-m-d H:i:s', $epoc);
}


function GetScriptName()
{
    if (isset($_SERVER['SCRIPT_NAME'])) {
        return $_SERVER['SCRIPT_NAME'];
    } elseif (isset($_SERVER['PHP_SELF'])) {
        return htmlspecialchars($_SERVER['PHP_SELF']);
    } elseif (isset($_SERVER['PATH_INFO'])) {
        return $_SERVER['PATH_INFO'];
    } else {
        die("Cannot find page address");
    }
}

/**
 * Builds the absolute URL for the directory that contains the current routed script.
 *
 * Prefers the configured BASEURL because generated links are usually consumed by
 * browsers, RSS readers, emails, or embedded pages outside the current request.
 * When BASEURL is missing or empty, falls back to the request scheme, server name,
 * optional non-standard port, and script path. If a view is included from a
 * subdirectory, $include_prefix can contain "../" segments; each such segment
 * trims one directory level so generated links point back to the application root
 * instead of the included file's directory.
 */
function GetURLBase()
{
    if (defined('BASEURL')) {
        $baseUrl = rtrim(BASEURL, '/');
        if ($baseUrl !== '') {
            return $baseUrl;
        }
    }

    $scheme = "http";
    if (isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] == "on") {
        $scheme .= "s";
    }

    $serverName = GetServerName();
    $serverPort = $_SERVER["SERVER_PORT"] ?? "";
    $isDefaultPort = ($scheme === "http" && $serverPort === "80")
        || ($scheme === "https" && $serverPort === "443");

    if ($serverPort !== "" && !$isDefaultPort && strpos($serverName, ':') === false) {
        $serverName .= ":" . $serverPort;
    }

    $url = $scheme . "://" . $serverName . GetScriptName();

    $cutpos = strrpos($url, "/");
    $url = substr($url, 0, $cutpos);
    global $include_prefix;
    if (!empty($include_prefix)) {
        $updirs = explode("/", trim($include_prefix, "/"));
        foreach ($updirs as $dotdot) {
            if ($dotdot !== "..") {
                continue;
            }
            $cutpos = strrpos($url, "/");
            $url = substr($url, 0, $cutpos);
        }
    }
    return $url;
}

/**
 * Builds the absolute URL for the current request, including path and query string.
 *
 * Non-default ports are included so local development URLs such as :8080 continue
 * to point at the active server. The default HTTP port 80 is omitted from the URL.
 */
function GetPageURL()
{
    $pageURL = 'http';
    if (isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] == "on") {
        $pageURL .= "s";
    }
    $pageURL .= "://";
    if (isset($_SERVER["SERVER_PORT"]) && $_SERVER["SERVER_PORT"] != "80") {
        $pageURL .= $_SERVER["SERVER_NAME"] . ":" . $_SERVER["SERVER_PORT"] . $_SERVER["REQUEST_URI"];
    } else {
        $pageURL .= $_SERVER["SERVER_NAME"] . $_SERVER["REQUEST_URI"];
    }
    return $pageURL;
}

function getSessionLocale()
{
    if (isset($_SESSION['userproperties']['locale']) && is_array($_SESSION['userproperties']['locale'])) {
        $tmparr = array_keys($_SESSION['userproperties']['locale']);
        return $tmparr[0];
    } elseif (isset($_SESSION['userproperties']['locale'])) {
        return $_SESSION['userproperties']['locale'];
    } else {
        return GetDefaultLocale();
    }
}

function GetW3CLocale()
{
    $locale = GetSessionLocale();
    $locale = str_replace("_", '-', $locale);
    return $locale;
}

function validEmail($email)
{
    if (!is_string($email) || $email === '') {
        return false;
    }

    $isValid = true;
    $atIndex = strrpos($email, "@");
    if ($atIndex === false) {
        $isValid = false;
    } else {
        $domain = substr($email, $atIndex + 1);
        $local = substr($email, 0, $atIndex);
        $localLen = strlen($local);
        $domainLen = strlen($domain);
        if ($localLen < 1 || $localLen > 64) {
            // local part length exceeded
            $isValid = false;
        } elseif ($domainLen < 1 || $domainLen > 255) {
            // domain part length exceeded
            $isValid = false;
        } elseif ($local[0] == '.' || $local[$localLen - 1] == '.') {
            // local part starts or ends with '.'
            $isValid = false;
        } elseif (preg_match('/\\.\\./', $local)) {
            // local part has two consecutive dots
            $isValid = false;
        } elseif (!preg_match('/^[A-Za-z0-9\\-\\.]+$/', $domain)) {
            // character not valid in domain part
            $isValid = false;
        } elseif (preg_match('/\\.\\./', $domain)) {
            // domain part has two consecutive dots
            $isValid = false;
        } elseif (!preg_match(
            '/^(\\\\.|[A-Za-z0-9!#%&`_=\\/$\'*+?^{}|~.-])+$/',
            str_replace("\\\\", "", $local),
        )) {
            // character not valid in local part unless
            // local part is quoted
            if (!preg_match(
                '/^"(\\\\"|[^"])+"$/',
                str_replace("\\\\", "", $local),
            )) {
                $isValid = false;
            }
        }
        //if ($isValid && function_exists('checkdnsrr') && !(checkdnsrr($domain,"MX") || checkdnsrr($domain,"A")))
        //{
        // domain not found in DNS
        //   $isValid = false;
        //}
    }
    return $isValid;
}

function is_odd($number)
{
    return $number & 1; // 0 = even, 1 = odd
}

function textColor($bgcolor)
{
    $hsv = new HSVClass();
    $hsv->setRGBString($bgcolor);
    $hsv->changeHue(180);
    $hsvArr = $hsv->getHSV();
    $hsv->setHSV($hsvArr['h'], 1 - $hsvArr['s'], 1 - $hsvArr['v']);
    return $hsv->getRGBString();
}

function RGBtoRGBa($rgbstring, $alpha)
{
    if (is_string($rgbstring) && strlen($rgbstring) > 0 && $rgbstring[0] === '#') {
        $rgbstring = substr($rgbstring, 1);
    }
    if (!is_string($rgbstring) || strlen($rgbstring) < 6) {
        $rgbstring = "000000";
    }
    $r = $rgbstring[0] . $rgbstring[1];
    $g = $rgbstring[2] . $rgbstring[3];
    $b = $rgbstring[4] . $rgbstring[5];

    $r = hexdec($r);
    $g = hexdec($g);
    $b = hexdec($b);
    return "rgba($r,$g,$b,$alpha)";
}

if (!function_exists('str_split')) {
    function str_split($string, $split_length = 1)
    {
        $array = explode("\r\n", chunk_split($string, $split_length));
        array_pop($array);
        return $array;
    }
}

/*
 * This work of Lionel SAURON (http://sauron.lionel.free.fr:80) is licensed under the
 * Creative Commons Attribution-Noncommercial-Share Alike 2.0 France License.
 *
 * To view a copy of this license, visit http://creativecommons.org/licenses/by-nc-sa/2.0/fr/
 * or send a letter to Creative Commons, 171 Second Street, Suite 300, San Francisco, California, 94105, USA.
 */

/**
 * Portable wrapper for parsing a time/date generated with strftime().
 */
function uo_strptime($sDate, $sFormat)
{
    return uo_strptime_fallback($sDate, $sFormat);
}

/**
 * Limited strptime() implementation that supports %S, %M, %H, %d, %m, %Y.
 *
 * @author Lionel SAURON
 */
function uo_strptime_fallback($sDate, $sFormat)
{
    $aResult = [
        'tm_sec'   => 0,
        'tm_min'   => 0,
        'tm_hour'  => 0,
        'tm_mday'  => 1,
        'tm_mon'   => 0,
        'tm_year'  => 0,
        'tm_wday'  => 0,
        'tm_yday'  => 0,
        'unparsed' => $sDate,
    ];

    while ($sFormat != "") {
        $nIdxFound = strpos($sFormat, '%');
        if ($nIdxFound === false) {
            $aResult['unparsed'] = ($sFormat == $sDate) ? "" : $sDate;
            break;
        }

        $sFormatBefore = substr($sFormat, 0, $nIdxFound);
        $sDateBefore   = substr($sDate, 0, $nIdxFound);

        if ($sFormatBefore != $sDateBefore) {
            break;
        }

        $sFormat = substr($sFormat, $nIdxFound);
        $sDate   = substr($sDate, $nIdxFound);

        $aResult['unparsed'] = $sDate;

        $sFormatCurrent = substr($sFormat, 0, 2);
        $sFormatAfter   = substr($sFormat, 2);

        $nValue = -1;
        $sDateAfter = "";

        switch ($sFormatCurrent) {
            case '%S':
                sscanf($sDate, "%2d%[^\\n]", $nValue, $sDateAfter);
                if (($nValue < 0) || ($nValue > 59)) {
                    return false;
                }
                $aResult['tm_sec']  = $nValue;
                break;
            case '%M':
                sscanf($sDate, "%2d%[^\\n]", $nValue, $sDateAfter);
                if (($nValue < 0) || ($nValue > 59)) {
                    return false;
                }
                $aResult['tm_min']  = $nValue;
                break;
            case '%H':
                sscanf($sDate, "%2d%[^\\n]", $nValue, $sDateAfter);
                if (($nValue < 0) || ($nValue > 23)) {
                    return false;
                }
                $aResult['tm_hour']  = $nValue;
                break;
            case '%d':
                sscanf($sDate, "%2d%[^\\n]", $nValue, $sDateAfter);
                if (($nValue < 1) || ($nValue > 31)) {
                    return false;
                }
                $aResult['tm_mday']  = $nValue;
                break;
            case '%m':
                sscanf($sDate, "%2d%[^\\n]", $nValue, $sDateAfter);
                if (($nValue < 1) || ($nValue > 12)) {
                    return false;
                }
                $aResult['tm_mon']  = ($nValue - 1);
                break;
            case '%Y':
                sscanf($sDate, "%4d%[^\\n]", $nValue, $sDateAfter);
                if ($nValue < 1900) {
                    return false;
                }
                $aResult['tm_year']  = ($nValue - 1900);
                break;
            default:
                break 2;
        }

        $sFormat = $sFormatAfter;
        $sDate   = $sDateAfter;

        $aResult['unparsed'] = $sDate;
    }

    $nParsedDateTimestamp = mktime(
        $aResult['tm_hour'],
        $aResult['tm_min'],
        $aResult['tm_sec'],
        $aResult['tm_mon'] + 1,
        $aResult['tm_mday'],
        $aResult['tm_year'] + 1900,
    );

    if (($nParsedDateTimestamp === false)
        || ($nParsedDateTimestamp === -1)
    ) {
        return false;
    }

    $aResult['tm_wday'] = (int) date('w', $nParsedDateTimestamp);
    $aResult['tm_yday'] = (int) date('z', $nParsedDateTimestamp);

    return $aResult;
}

if (!function_exists("stripos")) {
    function stripos($str, $needle, $offset = 0)
    {
        return strpos(strtolower($str), strtolower($needle), $offset);
    }/* endfunction stripos */
}/* endfunction exists stripos */

function recur_mkdirs($path, $mode = 0775)
{
    $dirs = explode('/', $path);
    $pos = strrpos($path, ".");
    if ($pos === false) { // note: three equal signs
        // not found, means path ends in a dir not file
        $subamount = 0;
    } else {
        $subamount = 1;
    }

    for ($c = 0; $c < count($dirs) - $subamount; $c++) {
        $thispath = "";
        for ($cc = 0; $cc <= $c; $cc++) {
            $thispath .= $dirs[$cc] . '/';
        }
        if (!file_exists($thispath)) {
            //print "$thispath<br>";
            mkdir($thispath, $mode);
            // mkdir() masks its mode with the umask, so a restrictive umask
            // would leave the directory untraversable by a web server running
            // as another user, and every file below it unreachable.
            chmod($thispath, $mode);
        }
    }
}

function SafeUrl($url)
{
    if ((strtolower(substr($url, 0, 7)) != "http://") && (strtolower(substr($url, 0, 8)) != "https://")) {
        $url = "http://" . $url;
    }
    return $url;
}

/**
 * Validate a caller-supplied redirect target.
 *
 * Pages seed their "back" link from HTTP_REFERER, so the value legitimately
 * carries an absolute URL on this installation and cannot simply be required
 * to be a relative path. Absolute URLs are accepted only when the host matches
 * the installation host; anything else falls back to $default.
 *
 * Values containing a CR or LF are rejected outright: they would otherwise
 * inject additional response headers through header("location:...").
 */
function SafeRedirectUrl($url, $default = "index.php")
{
    $url = trim((string) $url);
    if ($url === "" || preg_match('/[\x00-\x1f\x7f]/', $url)) {
        return $default;
    }

    // A backslash is never valid in a path here and browsers may normalise it
    // into a slash, turning "/\host" into "//host".
    if (strpos($url, "\\") !== false) {
        return $default;
    }

    // Protocol-relative "//host/path" inherits the current scheme and points
    // off-site, so it is rejected before anything else looks at it.
    if (strpos($url, "//") === 0) {
        return $default;
    }

    $parts = parse_url($url);
    if ($parts === false) {
        // parse_url() rejects malformed input such as "https:///host/path" that
        // browsers still normalise to an absolute off-site URL, so a parsing
        // failure must never be read as "this is a relative path".
        return $default;
    }

    $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : null;
    $host = isset($parts['host']) ? $parts['host'] : null;

    // Only a target with neither scheme nor host is genuinely relative.
    if ($scheme === null && $host === null) {
        return $url;
    }

    if ($scheme !== "http" && $scheme !== "https") {
        return $default;
    }

    // A scheme without a host is malformed - "https:/host" and "https:///host"
    // both parse this way - and browsers resolve it off-site, so require one.
    if (!is_string($host) || $host === "") {
        return $default;
    }

    $baseHost = parse_url(GetURLBase(), PHP_URL_HOST);
    if (!is_string($baseHost) || strcasecmp($host, $baseHost) !== 0) {
        return $default;
    }

    return $url;
}

/**
 * Validate a stylesheet reference supplied through a query parameter.
 *
 * The external display pages let the caller point at any stylesheet, including
 * one hosted elsewhere (ext/index.php offers "a link to your own style
 * definition"), so the host cannot be constrained. Only the shape is checked:
 * an http/https URL or a relative path, ending in .css. Anything else - most
 * importantly a javascript: or data: scheme - falls back to the default.
 *
 * The return value is still untrusted text and must be HTML-escaped on output.
 */
function ValidStyleSheet($style, $default)
{
    $style = trim((string) $style);
    if ($style === "") {
        return $default;
    }

    // Reject control characters, whitespace and anything that could break out
    // of the attribute before the shape is examined.
    if (preg_match('/[\x00-\x20\x7f"\'<>\\\\]/', $style)) {
        return $default;
    }

    $scheme = parse_url($style, PHP_URL_SCHEME);
    if ($scheme !== null && !in_array(strtolower($scheme), ["http", "https"], true)) {
        return $default;
    }

    $path = parse_url($style, PHP_URL_PATH);
    if (!is_string($path) || strtolower(substr($path, -4)) !== ".css") {
        return $default;
    }

    return $style;
}

function colorstring2rgb($color)
{
    if (!is_string($color) || $color === '') {
        return ['r' => 230, 'g' => 230, 'b' => 230];
    }

    if ($color[0] == '#') {
        $color = substr($color, 1);
    }

    if (strlen($color) == 6) {
        list($r, $g, $b) = [
            $color[0] . $color[1],
            $color[2] . $color[3],
            $color[4] . $color[5],
        ];
    } elseif (strlen($color) == 3) {
        list($r, $g, $b) = [$color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2]];
    } else {
        return ['r' => 230, 'g' => 230, 'b' => 230];
    }

    $r = hexdec($r);
    $g = hexdec($g);
    $b = hexdec($b);

    return ['r' => $r, 'g' => $g, 'b' => $b];
}

# Define parse_ini_string if it doesn't exist.
# Does accept lines starting with ; as comments
# Does not accept comments after values
if (!function_exists('parse_ini_string')) {

    function parse_ini_string($string, $process_sections = false, $scanner_mode = INI_SCANNER_NORMAL)
    {
        $array = [];

        $lines = explode("\n", $string);

        foreach ($lines as $line) {
            $statement = preg_match(
                "/^(?!;)(?P<key>[\w+\.\-]+?)\s*=\s*(?P<value>.+?)\s*$/",
                $line,
                $match,
            );

            if ($statement) {
                $key    = $match['key'];
                $value    = $match['value'];

                # Remove quote
                if (preg_match("/^\".*\"$/", $value) || preg_match("/^'.*'$/", $value)) {
                    $value = mb_substr($value, 1, mb_strlen($value) - 2);
                }

                $array[$key] = $value;
            }
        }
        return $array;
    }
}
if (!function_exists('array_combine')) {
    function array_combine($arr1, $arr2)
    {
        $out = [];

        $arr1 = array_values($arr1);
        $arr2 = array_values($arr2);

        foreach ($arr1 as $key1 => $value1) {
            $out[(string) $value1] = $arr2[$key1];
        }

        return $out;
    }
}

/**
 * Check that a caller-supplied character encoding is one mbstring can produce.
 *
 * mb_convert_encoding() throws a ValueError on an unknown encoding name, so an
 * ordinary typo in a hand-written export link surfaces as an uncaught error
 * page. The name is probed against a short string instead of being matched
 * against a fixed list: mbstring accepts common aliases such as UTF8, latin1
 * and CP1252 that mb_list_encodings() does not report, and existing export
 * links may well use them.
 */
function ValidCsvEncoding($encoding)
{
    $encoding = (string) $encoding;
    if ($encoding === "") {
        return false;
    }

    try {
        $probe = mb_convert_encoding("0", $encoding, "UTF-8");
    } catch (\ValueError $e) {
        return false;
    }

    return $probe === false ? false : $encoding;
}

/**
 * A CSV delimiter must be exactly one byte. fputcsv() rejects anything else,
 * so the value is constrained here rather than at each serializer.
 */
function ValidCsvSeparator($separator)
{
    $separator = (string) $separator;
    if (strlen($separator) !== 1) {
        return false;
    }
    // A quote or a newline as the delimiter would produce unparseable output.
    if (strpos("\"\r\n", $separator) !== false) {
        return false;
    }

    return $separator;
}

/**
 * Formats one CSV field.
 *
 * Every value that is written is enclosed in quotes and an embedded quote is
 * doubled ("") as RFC 4180 requires. The previous code escaped it as a
 * backslash followed by a quote, which common spreadsheet readers parse wrongly.
 *
 * fputcsv() is deliberately not used here. It encloses a field only when it has
 * to, which would change the shape of every exported file; this project has
 * always emitted fully enclosed fields and consumers depend on it.
 */
function CsvField($value)
{
    if ($value === null) {
        return '';
    }
    // Preserves the long-standing behaviour that an empty value is written as
    // an empty field rather than an empty pair of quotes, while a literal "0"
    // is still written normally.
    if ($value != '0' && $value == '') {
        return '';
    }

    return '"' . str_replace('"', '""', $value) . '"';
}

/**
 * Formats one CSV header field. Headers are always enclosed.
 */
function CsvHeaderField($value)
{
    return '"' . str_replace('"', '""', stripslashes((string) $value)) . '"';
}

function ResultsetToCsv($result, $separator)
{
    $fields_cnt = mysqli_num_fields($result);

    $header = [];
    for ($i = 0; $i < $fields_cnt; $i++) {
        $header[] = CsvHeaderField(mysqli_fetch_field_direct($result, $i)->name);
    }
    $out = implode($separator, $header) . "\n";

    while ($row = mysqli_fetch_array($result)) {
        $fields = [];
        for ($j = 0; $j < $fields_cnt; $j++) {
            $fields[] = CsvField($row[$j]);
        }
        $out .= implode($separator, $fields) . "\n";
    }

    return $out;
}

function ArrayToCsv($result, $separator)
{
    if (count($result) == 0) {
        return "";
    }

    $header = [];
    foreach (array_keys($result[0]) as $fieldname) {
        $header[] = CsvHeaderField($fieldname);
    }
    $out = implode($separator, $header) . "\n";

    foreach ($result as $row) {
        $fields = [];
        foreach ($row as $value) {
            $fields[] = CsvField($value);
        }
        $out .= implode($separator, $fields) . "\n";
    }

    return $out;
}

function CreateOrdering($tables, $orderby)
{
    if (!isset($orderby)) {
        return "";
    }
    if (!is_array($orderby)) {
        $check = [$orderby => "ASC"];
    } elseif (is_array(current($orderby))) {
        $check = current($orderby);
    } else {
        $check = $orderby;
    }

    $fields = [];
    if (is_array($tables)) {
        foreach ($tables as $table => $alias) {
            $fields[$alias] = GetTableColumns($table);
        }
    } else {
        $fields[$tables] = GetTableColumns($tables);
    }
    $ret = "";
    foreach ($check as $field => $direction) {
        if (is_numeric($field)) {
            $field = $direction;
            $direction = "ASC";
        } else {
            $direction = strtoupper($direction);
        }
        if ($direction != "DESC" && $direction != "ASC") {
            die("Invalid ordering direction '" . $direction . "'");
        }
        $tableAndField = explode(".", $field, 2);
        if (count($tableAndField) != 2) {
            die("Table alias missing from field '" . $field . "'");
        }
        $table = $tableAndField[0];
        $field = $tableAndField[1];
        if (!isset($fields[$table])) {
            die("Unknown table alias '" . $table . "'. Available aliases are: " . print_r(array_keys($fields), true));
        }
        $tableFields = $fields[$table];

        if (!isset($tableFields[$field])) {
            die("Invalid field '" . $field . "'");
        }
        $field = $table . "." . $field;
        $ret .= ", " . $field . " " . $direction;
    }
    if (strlen($ret) > 0) {
        $ret = "ORDER BY" . substr($ret, 1);
    }
    return $ret;
}

function CreateFilter($tables, $filter)
{
    if (!isset($filter) || !is_array($filter) || (count($filter) == 0)) {
        return "";
    }
    $fields = [];
    if (is_array($tables)) {
        foreach ($tables as $table => $alias) {
            $fields[$alias] = GetTableColumns($table);
        }
    } else {
        $fields[$tables] = GetTableColumns($tables);
    }
    $ret = "";
    if (isset($filter["field"])) {
        $ret = _handleCriteria($filter, $fields);
    } elseif (isset($filter["join"])) {
        $ret = _handleJoin($filter, $fields);
    } elseif (is_array(current($filter))) {
        $ret = _handleArray(current($filter), $fields);
    }
    if (strlen(trim(preg_replace('/[\(\)]/', '', $ret))) > 0) {
        $ret = "WHERE " . $ret;
    } else {
        $ret = "";
    }
    return $ret;
}

function _handleArray($filter, $fields)
{
    if (isset($filter["join"])) {
        return _handleJoin($filter, $fields);
    } elseif (isset($filter["field"])) {
        return _handleCriteria($filter, $fields);
    } elseif (is_array(current($filter))) {
        return _handleArray(current($filter), $fields);
    }
}

function _handleJoin($filter, $fields)
{
    if (!(isset($filter['join']) && isset($filter['criteria']) && is_array($filter['criteria']))) {
        die("Invalid join " . print_r($filter, true));
    }
    $operator = strtoupper($filter['join']);
    if ($operator != "AND" && $operator != "OR") {
        die("Invalid join operator '" . $operator . "'");
    }
    $criteria = [];
    foreach ($filter['criteria'] as $next) {
        if (isset($next["join"])) {
            $criteria[] = _handleJoin($next, $fields);
        } elseif (isset($next["field"])) {
            $criteria[] = _handleCriteria($next, $fields);
        } elseif (is_array(current($next))) {
            $criteria[] = _handleArray(current($next), $fields);
        }
    }
    return "(" . implode(") " . $operator . " (", $criteria) . ")";
}

function _handleCriteria($filter, $fields)
{
    if (!(isset($filter['field']) && isset($filter['operator']) && isset($filter['value']))) {
        die("Invalid criteria " . print_r($filter, true));
    }
    $field = $filter['field'];
    if (is_array($field) && isset($field['function'])) {
        $fieldAndType = _handleFunction($field, $fields);
        $field = current($fieldAndType);
        $type = next($fieldAndType);
    } elseif (is_array($field) && isset($field['constanttype'])) {
        $fieldAndType = _handleConstant($field);
        $field = current($fieldAndType);
        $type = next($fieldAndType);
    } else {
        $fieldAndType = _handleFieldName($field, $fields);
        $field = current($fieldAndType);
        $type = next($fieldAndType);
    }

    $operator = strtoupper($filter['operator']);
    if (
        $operator != "=" && $operator != ">" && $operator != ">=" && $operator != "<" && $operator != "<=" && $operator != "!="
        && $operator != "LIKE" && $operator != "IN" && $operator != "SUBSELECT"
    ) {
        die("Invalid comparison operator '" . $operator . "'");
    }
    if ($operator == "SUBSELECT") {
        $start = $field . " IN ";
    } else {
        $start = $field . " " . $operator . " ";
    }
    $query = $start . _handleLiteral($operator, $type, $filter['value']);
    return $query;
}

function _handleConstant($field)
{
    if (!(isset($field['constanttype']) && isset($field['value']))) {
        die("Invalid constant " . print_r($field, true));
    }
    $type = $field['constanttype'];
    $value = _handleLiteral("=", $type, $field['value']);
    return [$value, $type];
}

function _handleLiteral($operator, $type, $value)
{
    if (is_array($value) && isset($value['variable'])) {
        $value = _handleVariable($value);
    }
    if ($operator == "IN") {
        if ($type == "int") {
            return "(" . DBEscapeString($value) . ")";
        } else {
            // split a string at unescaped comma
            // where backslash is the escape character
            $splitter = "/\\,((?:[^\\\\,]|\\\\.)*)/";
            preg_match_all($splitter, "," . $value, $aPieces, PREG_PATTERN_ORDER);
            $aPieces = $aPieces[1];

            // $aPieces now contains the exploded string
            // and unescaping can be safely done on each piece
            foreach ($aPieces as $idx => $piece) {
                $aPieces[$idx] = DBEscapeString(preg_replace("/\\\\(.)/s", "$1", $piece));
            }
            return "('" . implode("', '", $aPieces) . "')";
        }
    } elseif ($operator == "SUBSELECT") {
        if (!(is_array($value) && isset($value['table']) &&
            isset($value['field']) && isset($value['join']) &&
            isset($value['criteria']))) {
            die("Invalid SUBSELECT '" . print_r($value, true) . "'");
        }
        $table = $value['table'];
        $columns = GetTableColumns("uo_" . $table);
        if (count($columns) < 1) {
            die("Invalid SUBSELECT table '" . $table . "'");
        }
        $field = $value['field'];
        $fields = [$table => $columns];
        if (is_array($field)) {
            $fieldAndType = _handleFunction($field, $fields);
            $field = current($fieldAndType);
            $type = next($fieldAndType);
        } else {
            $fieldAndType = _handleFieldName($field, $fields);
            $field = current($fieldAndType);
            $type = next($fieldAndType);
        }
        $join = _handleJoin($value, $fields);
        return "(SELECT " . $field . " FROM uo_" . $table . " " . $table . " WHERE " . $join . ")";
    } elseif ($type == "int") {
        return intval($value);
    } else {
        return "'" . DBEscapeString($value) . "'";
    }
}

function _handleFieldName($field, $fields)
{
    $tableAndField = explode(".", $field, 2);
    if (count($tableAndField) != 2) {
        die("Table alias missing from field '" . $field . "'");
    }
    $table = $tableAndField[0];
    $field = $tableAndField[1];
    if (!isset($fields[$table])) {
        die("Unknown table alias '" . $table . "'. Available aliases are: " . print_r(array_keys($fields), true));
    }
    $tableFields = $fields[$table];

    if (!isset($tableFields[$field])) {
        die("Invalid field '" . $field . "'");
    }
    $type = $tableFields[$field];
    $field = $table . "." . $field;
    return [$field, $type];
}

function _handleFunction($filter, $fields)
{
    if (!(isset($filter['function']) && isset($filter['args'])
        && is_array($filter['args']) && isset($filter['returntype']))) {
        die("Invalid function " . print_r($filter, true));
    }
    $func = strtoupper($filter['function']);
    if (!preg_match('/^([0-9A-Z_])*$/', $func)) {
        die("Invalid function name '" . $func . "'");
    }
    $args = $filter['args'];
    $finalArgs = [];
    foreach ($args as $nextarg) {
        if (!is_array($nextarg)) {
            die("Invalid function argument " . var_export($nextarg, true));
        }
        if (isset($nextarg['field'])) {
            $fieldAndType = _handleFieldName($nextarg['field'], $fields);
            $finalArgs[] = current($fieldAndType);
        } elseif (isset($nextarg['value']) && isset($nextarg['type'])) {
            $finalArgs[] = _handleLiteral("=", $nextarg['type'], $nextarg['value']);
        } else {
            die("Invalid function argument " . var_export($nextarg, true));
        }
    }
    $ret = $func . "(" . implode(', ', $finalArgs) . ")";
    return [$ret, $filter['returntype']];
}

function _handleVariable($value)
{
    if (!(isset($value['variable']))) {
        //die("Invalid variable ".print_r($value, true));
        return "";
    }

    $varname = $value['variable'];
    if (!(isset($GLOBALS[$varname]) || isset($_SESSION[$varname]))) {
        //die("Variable unavailable '".$varname."'");
        return "";
    }
    if (isset($_SESSION[$varname])) {
        $varvalue = $_SESSION[$varname];
    } else {
        $varvalue = $GLOBALS[$varname];
    }

    if (is_array($varvalue)) {
        $i = 1;
        while (isset($value['key' . $i])) {
            if (isset($varvalue[$value['key' . $i]])) {
                $varvalue = $varvalue[$value['key' . $i]];
            } else {
                //die("Key ".$value['key'.$i]." not set for variable ".$varname);
                return "";
            }
            $i++;
        }
    }

    if (is_array($varvalue)) {
        if (isset($value['implode-keys'])) {
            $keys = array_keys($varvalue);
            $varvalue = implode($value['implode-keys'], $keys);
        }
        if (isset($value['implode-values'])) {
            $varvalue = implode($value['implode-values'], $varvalue);
        }
    }

    while (is_array($varvalue)) {
        $varvalue = current($varvalue);
    }

    return $varvalue;
}


function GetTableColumns($table)
{
    global $include_prefix;
    $ret = [];
    $result = DBQuery(sprintf(
        "SELECT * FROM %s WHERE 1=0",
        DBEscapeString($table),
    ));
    $fields = mysqli_num_fields($result);
    for ($i = 0; $i < $fields; $i++) {
        $field = mysqli_fetch_field_direct($result, $i);
        $name  = strtolower($field->name);
        switch ($field->type) {
            case MYSQLI_TYPE_TINY:
            case MYSQLI_TYPE_SHORT:
            case MYSQLI_TYPE_LONG:
            case MYSQLI_TYPE_INT24:
            case MYSQLI_TYPE_LONGLONG:
            case MYSQLI_TYPE_YEAR:
                $ret[$name] = 'int';
                break;

            default:
                $ret[$name] = 'string';
                break;
        }
    }
    return $ret;
}

/**
 * make a recursive copy of an array
 *
 * @param array $aSource
 * @return array    copy of source array
 */

function array_copy($aSource)
{
    // check if input is really an array
    if (!is_array($aSource)) {
        die("Input is not an Array");
    }

    // initialize return array
    $aRetAr = [];

    // get array keys
    $aKeys = array_keys($aSource);
    // get array values
    $aVals = array_values($aSource);

    // loop through array and assign keys+values to new return array
    for ($x = 0; $x < count($aKeys); $x++) {
        // clone if object
        if (is_object($aVals[$x])) {
            $aRetAr[$aKeys[$x]] = clone ($aVals[$x]);
            // recursively add array
        } elseif (is_array($aVals[$x])) {
            $aRetAr[$aKeys[$x]] = array_copy($aVals[$x]);
            // assign just a plain scalar value
        } else {
            $aRetAr[$aKeys[$x]] = $aVals[$x];
        }
    }

    return $aRetAr;
}

function startsWith($haystack, $needle)
{
    // search backwards starting from haystack length characters from the end
    return $needle === "" || strrpos($haystack, $needle, -strlen($haystack)) !== false;
}


/**
 * returns the English ordinal of an integer
 *
 * @param int $number a number
 * @return string the ordinal number in the current locale
 */

function ordinal($number)
{
    if (class_exists("NumberFormatter")) {
        $nf = new NumberFormatter(GetSessionLocale(), NumberFormatter::ORDINAL);
        return $nf->format($number);
    }
    if (startsWith(GetSessionLocale(), 'en')) {
        // check if we can handle the size of the number
        $ordinal = $number;
        if ($number % 100 >= 11 && $number % 100 <= 13) {
            $ordinal .= "th";
        } else {
            switch ($number % 10) {
                case 1:
                    $ordinal .= "st";
                    break;
                case 2:
                    $ordinal .= "nd";
                    break;
                case 3:
                    $ordinal .= "rd";
                    break;
                default:
                    $ordinal .= "th";
                    break;
            }
        }
        return $ordinal;
    } else {
        return $number . ".";
    }
}


function strEndsWith($whole, $end)
{
    return (strpos($whole, $end, strlen($whole) - strlen($end)) !== false);
}


/**
 *
 * Returns string from $_GET by ignoring case.
 * @param string $string
 */
function iget($string)
{

    if (!empty($_GET[$string])) {
        return GetString($string);
    }

    $string = strtolower($string);

    if (!empty($_GET[$string])) {
        return GetString($string);
    }

    $string = ucfirst($string);

    if (!empty($_GET[$string])) {
        return GetString($string);
    }

    $string = strtoupper($string);

    if (!empty($_GET[$string])) {
        return GetString($string);
    }

    return "";
}

/**
 *
 * Validates INT from $_GET using filter_input.
 * @param string $string
 */
function GetInt($string)
{
    return filter_input(INPUT_GET, $string, FILTER_VALIDATE_INT);
}


/**
 *
 * Returns a normalized string value from $_GET.
 * Use context-specific escaping at output/SQL boundaries.
 * @param string $string
 */
function GetString($string)
{

    $str = filter_input(INPUT_GET, $string, FILTER_UNSAFE_RAW, FILTER_NULL_ON_FAILURE);
    if ($str === null || $str === false || !is_string($str)) {
        return "";
    }

    $str = convertToUtf8(urldecode($str));
    $str = str_replace("\0", "", $str);
    return trim($str);
}

/**
 * Safely resolve a view script name to an includeable path inside a base directory.
 *
 * @param string $view Raw view name from request
 * @param string $baseDir Directory that contains the view files
 * @param string $default Default view name to fall back to
 * @param array $deny List of disallowed view names (without .php)
 * @return string Full path to the resolved view file
 */
function resolveViewPath($view, $baseDir, $default = 'frontpage', $deny = [])
{
    // Default when empty
    if (!$view) {
        $view = $default;
    }

    // Basic format check (allow subdirectories, block traversal) and deny-list
    if (strpos($view, '..') !== false || !preg_match('/^[a-z0-9_\\/\\-]+$/i', $view) || in_array($view, $deny, true)) {
        http_response_code(400);
        $view = $default;
    }

    $baseDirReal = rtrim(realpath($baseDir), DIRECTORY_SEPARATOR);
    $target = $baseDirReal . '/' . $view . '.php';

    // Ensure file exists and is within base dir
    $targetReal = realpath($target);
    if ($targetReal === false || strpos($targetReal, $baseDirReal . DIRECTORY_SEPARATOR) !== 0 || !is_file($targetReal)) {
        http_response_code(404);
        $view = $default;
        $targetReal = $baseDirReal . '/' . $view . '.php';
    }

    return $targetReal;
}

/**
 *  HTML escapes a string but leaves some tags intact
 */
function someHTML($string)
{
    $string = utf8entities($string);
    $string = str_replace("&lt;b&gt;", "<b>", $string);
    $string = str_replace("&lt;/b&gt;", "</b>", $string);
    $string = str_replace("&lt;i&gt;", "<i>", $string);
    $string = str_replace("&lt;/i&gt;", "</i>", $string);
    $string = str_replace("&lt;em&gt;", "<em>", $string);
    $string = str_replace("&lt;/em&gt;", "</em>", $string);
    $string = str_replace("&lt;br&gt;", "<br />", $string);
    $string = str_replace("&lt;br /&gt;", "<br />", $string);
    $string = str_replace("&lt;br/&gt;", "<br />", $string);
    return $string;
}

/**
 * Returns a comment field, with most of the html-tags and entities encoded.
 *
 * @param int $type The type of entity. 1: season, 2: series, 3: pool.
 * @param string $id The id of the season, series, or pool.
 * @return string the comment or an empty string if no comment exists.
 */
function CommentHTML($type, $id)
{
    $comment = CommentRaw($type, $id);
    if ($comment !== "") {
        return "<div class='comment'>" . someHTML($comment) . "</div>\n";
    } else {
        return "";
    }
}

/**
 * Sets or deletes a comment.
 *
 * @param int $type The type of entity. 1: season, 2: series, 3: pool.
 * @param int|string $id The id of the season, series, or pool.
 * @param string $comment the new value or an empty string or null if the comment should be deleted.
 * @return bool true if the query was successful, false otherwise
 */
function SetComment($type, $id, $comment)
{
    // Not empty(), which would also delete a comment of "0" -- a scoresheet
    // history restore replays a stored comment through here.
    if ($comment === null || $comment === "") {
        $query = sprintf(
            "DELETE FROM uo_comment WHERE type='%d' AND id='%s'",
            (int) $type,
            DBEscapeString($id),
        );
    } else {
        $query = sprintf(
            "INSERT INTO uo_comment
  				(type, id, comment) 
  				VALUES	(%d,'%s','%s') ON DUPLICATE KEY UPDATE comment='%s'",
            (int) $type,
            DBEscapeString($id),
            DBEscapeString($comment),
            DBEscapeString($comment),
        );
    }
    return DBExecute($query);
}

/**
 * Has the same interface as usort, but provides a stable sort, i.e., if two members compare equal in cmp_function, their relative order is not changed with respect to the original order.
 *
 * @param array $array
 *          The input array.
 * @param mixed $cmp_function
 *          The comparison function must return an integer less than, equal to, or greater than zero if the first argument is considered to be respectively less than, equal to, or greater than the second: int callback ( mixed $a, mixed $b )
 */
function mergesort(&$array, $cmp_function = 'strcmp')
{
    // Arrays of size < 2 require no action.
    if (count($array) < 2) {
        return;
    }
    // Split the array in half
    $halfway = (int) floor(count($array) / 2);
    $array1 = array_slice($array, 0, $halfway);
    $array2 = array_slice($array, $halfway);
    // Recurse to sort the two halves
    mergesort($array1, $cmp_function);
    mergesort($array2, $cmp_function);
    // If all of $array1 is <= all of $array2, just append them.
    if (call_user_func($cmp_function, end($array1), $array2[0]) < 1) {
        $array = array_merge($array1, $array2);
        return;
    }
    // Merge the two sorted arrays into a single sorted array
    $array = [];
    $ptr1 = $ptr2 = 0;
    while ($ptr1 < count($array1) && $ptr2 < count($array2)) {
        if (call_user_func($cmp_function, $array1[$ptr1], $array2[$ptr2]) < 1) {
            $array[] = $array1[$ptr1++];
        } else {
            $array[] = $array2[$ptr2++];
        }
    }
    // Merge the remainder
    while ($ptr1 < count($array1)) {
        $array[] = $array1[$ptr1++];
    }
    while ($ptr2 < count($array2)) {
        $array[] = $array2[$ptr2++];
    }
    return;
}

/**
 * Compact-table column abbreviations.
 *
 * Wide statistics and standings tables use short, language-neutral
 * abbreviations in their headers (GP, W, GF, ...). The abbreviation is never
 * translated and reads the same in every locale; the explanation is, and is
 * shown in a legend below the table (see TableLegend()). Each label reuses an
 * existing gettext string, so no new translatable strings are introduced. See
 * docs/terminology.md for the approved abbreviations.
 *
 * Returns ['abbr' => string, 'label' => string] for a known column key, or null
 * for an unregistered key (callers then fall back to the full label).
 */
function ColumnAbbr($key)
{
    switch ($key) {
        // Standings / results columns.
        case 'games':
            return ['abbr' => 'GP', 'label' => _("Games")];
        case 'shared_games':
            return ['abbr' => 'GP', 'label' => _("Games played together")];
        case 'points':
            return ['abbr' => 'Pts', 'label' => _("Points")];
        case 'wins':
            return ['abbr' => 'W', 'label' => _("Wins")];
        case 'draws':
            return ['abbr' => 'D', 'label' => _("Draws")];
        case 'losses':
            return ['abbr' => 'L', 'label' => _("Losses")];
        case 'goalsfor':
            return ['abbr' => 'GF', 'label' => _("Goals for")];
        case 'goalsagainst':
            return ['abbr' => 'GA', 'label' => _("Goals against")];
        case 'goalsdiff':
            return ['abbr' => 'GD', 'label' => _("Goal difference")];
            // Player-statistics columns.
        case 'goals':
            return ['abbr' => 'G', 'label' => _("Goals")];
        case 'assists':
            return ['abbr' => 'A', 'label' => _("Assists")];
        case 'callahans':
            // Reuse the existing singular msgid rather than mint a plural variant.
            return ['abbr' => 'Call.', 'label' => _("Callahan")];
        case 'defences':
            return ['abbr' => 'D', 'label' => _("Defences")];
        case 'total':
            return ['abbr' => 'Tot.', 'label' => _("Total")];
        case 'pair_a_to_b':
            return ['abbr' => 'A &#8594; B', 'label' => _("Assists from A to B")];
        case 'pair_b_to_a':
            return ['abbr' => 'B &#8594; A', 'label' => _("Assists from B to A")];
            // Generic per-game-average marker; combine with a stat letter for the
            // header (e.g. "A Avg.") and explain it once in the legend.
        case 'avg':
            return ['abbr' => 'Avg.', 'label' => _("Average")];
        default:
            return null;
    }
}

/**
 * Inner header text for a column: the abbreviation when registered, otherwise
 * $fallback (typically the full translated label). Use this when the caller
 * builds its own <th>, e.g. sortable headers wrapped in <a class='thsort'>.
 */
function ColumnAbbrLabel($key, $fallback = null)
{
    $abbr = ColumnAbbr($key);
    if ($abbr !== null) {
        return $abbr['abbr'];
    }
    return $fallback !== null ? $fallback : $key;
}

/**
 * Complete <th> cell for a column header. Renders the abbreviation when
 * registered, otherwise the full translated $fallback label. $class keeps the
 * caller's existing cell styling (defaults to 'center').
 */
function ColumnAbbrCell($key, $fallback = null, $class = 'center')
{
    $text = ColumnAbbrLabel($key, $fallback);
    $classAttr = $class !== '' ? " class='" . $class . "'" : '';
    return "<th" . $classAttr . ">" . $text . "</th>";
}

/**
 * Localized legend caption for a set of abbreviated columns, built from the
 * ColumnAbbr() registry. Only registered keys appear; order follows $keys.
 */
function ColumnLegend(array $keys)
{
    $pairs = [];
    foreach ($keys as $key) {
        $abbr = ColumnAbbr($key);
        if ($abbr !== null) {
            $pairs[$abbr['abbr']] = $abbr['label'];
        }
    }
    return TableLegend($pairs);
}

/** Render scoring-pair rows using profile links when a profile is available. */
function ScoringPairsTable(array $rows)
{
    $showLatest = isset($rows[0]['last_team']);
    $showGames = isset($rows[0]['shared_games']);
    $columns = $showGames ? ['shared_games'] : [];
    $html = "<table class='statistics-table' border='1' width='100%'>";
    $html .= ColumnLegend([...$columns, 'pair_a_to_b', 'pair_b_to_a', 'total']);
    $html .= "<tr><th>#</th><th>" . _("Player A") . "</th><th>" . _("Player B") . "</th>";
    if ($showLatest) {
        $html .= "<th>" . _("Latest event / team") . "</th>";
    }
    if ($showGames) {
        $html .= ColumnAbbrCell('shared_games');
    }
    $html .= ColumnAbbrCell('pair_a_to_b') . ColumnAbbrCell('pair_b_to_a') . ColumnAbbrCell('total');
    $html .= "</tr>\n";
    foreach ($rows as $index => $row) {
        $html .= "<tr><td>" . ($index + 1) . ".</td>";
        foreach (['a', 'b'] as $side) {
            $profileKey = $side . '_profile';
            $profileId = array_key_exists($profileKey, $row) ? $row[$profileKey] : $row[$side . '_id'];
            $name = utf8entities($row[$side . '_name']);
            $html .= "<td>";
            if (!empty($profileId)) {
                $html .= "<a href='?view=playercard&amp;profile=" . (int) $profileId . "'>" . $name . "</a>";
            } else {
                $html .= $name;
            }
            $html .= "</td>";
        }
        if ($showLatest) {
            $html .= "<td>" . utf8entities(U_($row['event_name'])) . " / " . utf8entities($row['team_name']) . "</td>";
        }
        if ($showGames) {
            $html .= "<td class='center'>" . (int) $row['shared_games'] . "</td>";
        }
        $html .= "<td class='center'>" . (int) $row['a_to_b'] . "</td>";
        $html .= "<td class='center'>" . (int) $row['b_to_a'] . "</td>";
        $html .= "<td class='center'>" . (int) $row['total'] . "</td></tr>\n";
    }
    return $html . "</table>\n";
}

/**
 * Generic localized legend caption from ordered [abbreviation => explanation]
 * pairs. Emitted as the first child of the table; CSS .table-legend renders it
 * below. Returns an empty string when there are no pairs. Use this directly
 * when the abbreviations are not part of the ColumnAbbr() registry, e.g. spirit
 * categories listed under a table.
 */
function TableLegend(array $pairs)
{
    $parts = [];
    foreach ($pairs as $abbr => $label) {
        $parts[] = $abbr . ": " . $label;
    }
    if (count($parts) == 0) {
        return "";
    }
    return "<caption class='table-legend'>" . implode(" | ", $parts) . "</caption>";
}

/**
 * One labelled row of a grouped settings form (see .settings-* in the default skin).
 * $label, $control and $hint are HTML; $for is the id of the labelled control.
 */
function SettingsRow(string $label, string $control, string $hint = "", string $for = "", string $class = ""): string
{
    $forAttr = $for !== "" ? " for='" . utf8entities($for) . "'" : "";
    $row = "<div class='settings-row " . $class . "'>";
    $row .= "<label class='settings-label'" . $forAttr . ">" . $label . "</label>";
    $row .= "<div class='settings-control'>" . $control;
    if ($hint !== "") {
        $row .= "<span class='settings-hint'>" . $hint . "</span>";
    }
    return $row . "</div></div>\n";
}

/**
 * Settings row for a checkbox; the box's id and name are both $name.
 */
function SettingsCheckRow(string $name, string $label, bool $checked, string $hint = ""): string
{
    $box = "<input type='checkbox' id='" . utf8entities($name) . "' name='" . utf8entities($name) . "' value='1'" . ($checked ? " checked='checked'" : "") . "/>";
    return SettingsRow($label, $box, $hint, $name, "settings-check");
}
