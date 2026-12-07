<?php
/**
*
* @package Icy Phoenix
* @version $Id$
* @copyright (c) 2008 Icy Phoenix
* @license http://opensource.org/licenses/gpl-license.php GNU Public License
*
*/

/*
* Icy Phoenix - Database conversion to utf8mb4
*
* Converts all the tables (and the text columns) of the Icy Phoenix database to utf8mb4, so that 4 bytes characters (emoji, etc...) are stored correctly.
* The tool reads the database settings from config.php, so it can be used on any Icy Phoenix installation (local, customers' servers, etc...).
*
* The tool is safe to run more than once: tables already converted are skipped.
*
* USAGE
*   Browser: http://yoursite/_install/convert_utf8mb4.php
*   CLI:     php _install/convert_utf8mb4.php [param=value ...]
*
* By default the tool only produces a REPORT (nothing is changed). To convert the database use "action=convert" and "confirm=DATABASE_NAME".
* !!! MAKE A FULL BACKUP OF THE DATABASE BEFORE CONVERTING !!!
*
* PARAMETERS
*   action=report|convert   report is the default, convert changes the database
*   confirm=DBNAME          required for "convert": must be equal to the database name (to avoid accidental runs)
*   collation=auto|...      auto (default) keeps the case sensitivity of each table: *_bin => utf8mb4_bin, everything else => utf8mb4_unicode_ci.
*                           Any other utf8mb4 collation available on the server can be forced (e.g. utf8mb4_bin, utf8mb4_unicode_ci, utf8mb4_0900_ai_ci)
*   fix_indexes=1|0         (default 1) utf8mb4 uses up to 4 bytes per char and MyISAM keys are limited to 1000 bytes: indexed columns that would be
*                           too long (e.g. VARCHAR(255) primary keys) are shortened (if no data is lost) or the index is created with a prefix
*   all=1                   process all the tables of the database and not only the ones with the Icy Phoenix prefix
*   table=name              process only the specified table
*   mislabeled=1            for tables declared as latin1 (or other charset) but which contain UTF-8 data (very common in old databases):
*                           the columns are converted through a binary type, without re-encoding the data. Use it only if the report says so!
*                           Without this option tables with a non UTF-8 charset are skipped and reported.
*   mojibake=1              (slow) checks the text columns for already double encoded data (Ã¨, Ã , etc...) and reports them
*/

$u8m4_cli = (php_sapi_name() === 'cli');

define('IN_ICYPHOENIX', true);
define('IN_INSTALL', true);
if (!defined('IP_ROOT_PATH')) define('IP_ROOT_PATH', dirname(__FILE__) . '/../');
if (!defined('PHP_EXT')) define('PHP_EXT', substr(strrchr(__FILE__, '.'), 1));

@set_time_limit(0);
@ini_set('memory_limit', '256M');
@ini_set('display_errors', '1');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

/**
* Read a parameter from the command line (param=value) or from the request
*/
function u8m4_param($name, $default = '')
{
	global $u8m4_cli, $argv;

	if ($u8m4_cli)
	{
		for ($i = 1; $i < sizeof($argv); $i++)
		{
			$arg = ltrim($argv[$i], '-');
			if (strpos($arg, $name . '=') === 0)
			{
				return substr($arg, strlen($name) + 1);
			}
		}
		return $default;
	}

	$value = isset($_REQUEST[$name]) ? $_REQUEST[$name] : $default;
	return is_string($value) ? $value : $default;
}

// Load the configuration and the DB layer
if (!@file_exists(IP_ROOT_PATH . 'config.' . PHP_EXT))
{
	die('config.' . PHP_EXT . ' not found: this tool must be run from the "_install" folder of an installed Icy Phoenix.');
}
include(IP_ROOT_PATH . 'config.' . PHP_EXT);
define('SQL_LAYER', 'mysql');
include(IP_ROOT_PATH . 'includes/db/mysql.' . PHP_EXT);
include(dirname(__FILE__) . '/includes/class_utf8mb4.' . PHP_EXT);

$db = new sql_db(SQL_LAYER, $dbhost, $dbuser, $dbpasswd, $dbname);
if (!$db->db_connect_id)
{
	die('Could not connect to the database, please check config.' . PHP_EXT);
}

$table_prefix = isset($table_prefix) ? $table_prefix : 'phpbb_';

// Parameters
$action = (u8m4_param('action', 'report') == 'convert') ? 'convert' : 'report';
$confirm = u8m4_param('confirm', '');
$options = array(
	'execute' => ($action == 'convert'),
	'collation' => u8m4_param('collation', 'auto'),
	'fix_indexes' => (u8m4_param('fix_indexes', '1') == '0') ? false : true,
	'all_tables' => (u8m4_param('all', '') == '1'),
	'only_table' => u8m4_param('table', ''),
	'mislabeled' => (u8m4_param('mislabeled', '') == '1'),
	'mojibake' => (u8m4_param('mojibake', '') == '1'),
);

// HTML header
if (!$u8m4_cli)
{
	header('Content-Type: text/html; charset=UTF-8');
	echo('<!DOCTYPE html>' . "\n" . '<html><head><meta charset="UTF-8" /><title>Icy Phoenix :: utf8mb4 Conversion</title></head>' . "\n");
	echo('<body style="font-family: \'Lucida Grande\', \'Trebuchet MS\', Verdana, Helvetica, Arial, sans-serif; font-size: 12px;">' . "\n");
}

$converter = new ip_utf8mb4($db, $dbname, $table_prefix, $options, !$u8m4_cli);
$converter->out('Icy Phoenix - utf8mb4 conversion tool (' . (($action == 'convert') ? 'CONVERT' : 'REPORT') . ')', 'title');

if (($action == 'convert') && ($confirm !== $dbname))
{
	$converter->out('To convert the database you must pass confirm=' . $dbname . ' (and you must have a full backup of the database!).', 'error');
	exit;
}
if ($action == 'convert')
{
	$converter->out('Conversion in progress, please do not stop the process until it is finished...', 'warn');
}

$success = $converter->run();
$converter->summary();

if ($action == 'report')
{
	$converter->out('Nothing has been changed. To convert use: action=convert&confirm=' . $dbname . ' (after a FULL BACKUP of the database).');
	if (!$u8m4_cli)
	{
		echo('<form method="get" action="" style="margin-top: 10px;"><input type="hidden" name="action" value="convert" />');
		echo('<label>Collation: <input type="text" name="collation" value="' . htmlspecialchars($options['collation']) . '" /></label> ');
		echo('<label>Type the database name to confirm: <input type="text" name="confirm" value="" /></label> ');
		echo('<label><input type="checkbox" name="mislabeled" value="1"' . ($options['mislabeled'] ? ' checked="checked"' : '') . ' /> mislabeled</label> ');
		echo('<input type="submit" value="Convert (I have a backup)" /></form>' . "\n");
	}
}
elseif ($success)
{
	$converter->out('Conversion completed. Delete the "_install" folder when you have finished.', 'ok');
}

if (!$u8m4_cli)
{
	echo('</body></html>');
}
