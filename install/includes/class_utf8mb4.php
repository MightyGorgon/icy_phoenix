<?php
/**
*
* @package Icy Phoenix
* @version $Id$
* @copyright (c) 2008 Icy Phoenix
* @license http://opensource.org/licenses/gpl-license.php GNU Public License
*
*/

if (!defined('IN_ICYPHOENIX'))
{
	die('Hacking attempt');
}

/*
* Database conversion to utf8mb4
*
* Used by:
*  - _install/convert_utf8mb4.php (standalone tool, report/convert)
*  - _install/install.php (new installations, through ip_sql::convert_utf8())
*  - _install/database_update.php (updates, at the end of the DB update)
*
* The conversion is safe to run more than once: tables already converted are skipped.
*
* Options (all optional):
*  'execute'      => false  report only (default), true to change the database
*  'collation'    => 'auto' auto keeps the case sensitivity of each table (*_bin => utf8mb4_bin, anything else => utf8mb4_unicode_ci), or any available utf8mb4 collation
*  'fix_indexes'  => true   utf8mb4 uses up to 4 bytes per char and MyISAM keys are limited to 1000 bytes (3072 for InnoDB): too long indexed columns are
*                           shortened (only if no data is lost) or the (non unique) index is recreated with a prefix
*  'all_tables'   => false  all the tables of the database and not only the ones with the Icy Phoenix prefix
*  'only_table'   => ''     only this table
*  'mislabeled'   => false  tables declared as latin1 (or other charset) but containing UTF-8 data: the columns are converted through a binary type, without re-encoding
*  'mojibake'     => false  (slow) reports text columns with double encoded data
*/
class ip_utf8mb4
{
	var $db = null;
	var $dbname = '';
	var $prefix = '';
	var $options = array();
	var $html = false;
	var $error = '';

	var $stats = array();
	var $failed_tables = array();
	var $manual_indexes = array();
	var $skipped_tables = array();

	var $is_mariadb = false;
	var $version_num = 0;
	var $available_collations = array();
	var $default_collation = 'utf8mb4_unicode_ci';
	var $myisam_key_limit = 1000;
	var $innodb_key_limit = 767;

	function __construct($db, $dbname, $prefix, $options = array(), $html = false)
	{
		$this->db = $db;
		$this->dbname = $dbname;
		$this->prefix = $prefix;
		$this->html = $html;
		$this->options = array_merge(array(
			'execute' => false,
			'collation' => 'auto',
			'fix_indexes' => true,
			'all_tables' => false,
			'only_table' => '',
			'mislabeled' => false,
			'mojibake' => false,
		), $options);
		$this->options['only_table'] = preg_replace('#[^a-zA-Z0-9_]#', '', $this->options['only_table']);
		$this->options['collation'] = preg_replace('#[^a-z0-9_]#', '', strtolower($this->options['collation']));
		if (empty($this->options['collation']))
		{
			$this->options['collation'] = 'auto';
		}
		$this->reset_stats();
	}

	function reset_stats()
	{
		$this->stats = array('done' => 0, 'to_convert' => 0, 'converted' => 0, 'failed' => 0, 'other_charset' => 0, 'other_prefix' => 0);
		$this->failed_tables = array();
		$this->manual_indexes = array();
		$this->skipped_tables = array();
	}

	/**
	* Output a message
	*/
	function out($text, $type = '')
	{
		if ($this->html)
		{
			$colors = array('error' => '#cc0000', 'warn' => '#bb7700', 'ok' => '#118811');
			$style = isset($colors[$type]) ? (' style="color: ' . $colors[$type] . ';"') : '';
			$style = ($type == 'title') ? ' style="font-weight: bold;"' : $style;
			echo('<div' . $style . '>' . htmlspecialchars($text) . '</div>' . "\n");
		}
		else
		{
			$prefix = array('error' => '[ERROR] ', 'warn' => '[WARN]  ', 'ok' => '[OK]    ');
			echo((isset($prefix[$type]) ? $prefix[$type] : '') . $text . "\n");
		}
		@flush();
	}

	/**
	* Quote an identifier (table or column name)
	*/
	function id($name)
	{
		return '`' . str_replace('`', '``', $name) . '`';
	}

	/**
	* Execute a query: returns the result or false on error (the error is stored in $this->error)
	*/
	function q($sql)
	{
		$this->error = '';
		$result = $this->db->sql_query($sql);
		if ($result === false)
		{
			$error = $this->db->_sql_error();
			$this->error = $error['message'] . ' (' . $error['code'] . ')';
		}
		return $result;
	}

	/**
	* Execute a SELECT/SHOW query and return all the rows
	*/
	function fetch_all($sql)
	{
		$result = $this->q($sql);
		if ($result === false)
		{
			return array();
		}
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		return is_array($rows) ? $rows : array();
	}

	/**
	* Check that the server supports utf8mb4 and read the available collations. Returns true if the conversion can be done.
	*/
	function check_server()
	{
		$version_raw = $this->db->sql_server_info(true);
		$this->is_mariadb = (stripos($version_raw, 'mariadb') !== false);
		$v = array(0, 0, 0, 0);
		preg_match('#^(\d+)\.(\d+)\.(\d+)#', $version_raw, $v);
		$this->version_num = ((int) $v[1] * 10000) + ((int) $v[2] * 100) + (int) $v[3];
		$this->out('Server: ' . $version_raw . ' - Database: ' . $this->dbname . ' - Prefix: ' . $this->prefix);

		if (!$this->is_mariadb && ($this->version_num < 50503))
		{
			$this->out('utf8mb4 requires MySQL 5.5.3 or higher: this server cannot be converted.', 'error');
			return false;
		}

		// InnoDB index limit: 767 bytes on old servers (COMPACT row format), 3072 bytes with DYNAMIC row format
		$this->innodb_key_limit = (($this->is_mariadb && ($this->version_num >= 100202)) || (!$this->is_mariadb && ($this->version_num >= 50707))) ? 3072 : 767;

		$this->available_collations = array();
		$rows = $this->fetch_all("SHOW COLLATION WHERE Charset = 'utf8mb4'");
		for ($i = 0; $i < sizeof($rows); $i++)
		{
			$this->available_collations[$rows[$i]['Collation']] = true;
		}
		if (empty($this->available_collations))
		{
			$this->out('This server does not support utf8mb4.', 'error');
			return false;
		}

		$this->default_collation = isset($this->available_collations['utf8mb4_unicode_ci']) ? 'utf8mb4_unicode_ci' : (isset($this->available_collations['utf8mb4_general_ci']) ? 'utf8mb4_general_ci' : key($this->available_collations));
		if (($this->options['collation'] != 'auto') && !isset($this->available_collations[$this->options['collation']]))
		{
			$this->out('Collation "' . $this->options['collation'] . '" is not available on this server. Available collations: ' . implode(', ', array_keys($this->available_collations)), 'error');
			return false;
		}
		return true;
	}

	/**
	* Target collation for a table/column
	*/
	function target_collation($current_collation)
	{
		if ($this->options['collation'] != 'auto')
		{
			return $this->options['collation'];
		}
		if ((substr($current_collation, -4) == '_bin') && isset($this->available_collations['utf8mb4_bin']))
		{
			return 'utf8mb4_bin';
		}
		return $this->default_collation;
	}

	/**
	* Approximate size in bytes of a non text column when used in an index
	*/
	function key_bytes($type, $nullable)
	{
		$bytes = 8;
		if (preg_match('#^(tinyint|smallint|mediumint|int|integer|bigint|year|date|datetime|timestamp|time|float|double|real|decimal|numeric|bit)#i', $type, $m))
		{
			$sizes = array('tinyint' => 1, 'smallint' => 2, 'mediumint' => 3, 'int' => 4, 'integer' => 4, 'bigint' => 8, 'year' => 1, 'date' => 3, 'datetime' => 8, 'timestamp' => 4, 'time' => 3, 'float' => 4, 'double' => 8, 'real' => 8, 'decimal' => 16, 'numeric' => 16, 'bit' => 8);
			$bytes = $sizes[strtolower($m[1])];
		}
		return $bytes + ($nullable ? 1 : 0);
	}

	/**
	* Column definition (used to modify a column keeping type, null/default and comment)
	*/
	function column_def($col, $type, $charset_clause = '')
	{
		$def = $this->id($col['Field']) . ' ' . $type . $charset_clause . (($col['Null'] == 'YES') ? ' NULL' : ' NOT NULL');
		$is_blob = (bool) preg_match('#(text|blob)$#i', $type);
		if (!$is_blob)
		{
			if ($col['Default'] !== null)
			{
				$def .= " DEFAULT '" . $this->db->sql_escape($col['Default']) . "'";
			}
			elseif ($col['Null'] == 'YES')
			{
				$def .= ' DEFAULT NULL';
			}
		}
		if (!empty($col['Comment']))
		{
			$def .= " COMMENT '" . $this->db->sql_escape($col['Comment']) . "'";
		}
		return $def;
	}

	/**
	* Run the report/conversion. Returns true if there are no failures nor tables requiring manual intervention.
	*/
	function run()
	{
		$this->reset_stats();
		$execute = !empty($this->options['execute']);

		if (!$this->check_server())
		{
			return false;
		}

		// ALTER TABLE rebuilds the table checking defaults and data: strict modes (NO_ZERO_DATE, STRICT_TRANS_TABLES, etc...) would make the conversion fail on legacy data
		$rows = $this->fetch_all('SELECT @@sql_mode AS sql_mode');
		$old_sql_mode = isset($rows[0]['sql_mode']) ? $rows[0]['sql_mode'] : '';
		$this->q("SET SESSION sql_mode = ''");

		$tables = $this->fetch_all("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_ROWS
			FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
				AND TABLE_TYPE = 'BASE TABLE'
			ORDER BY TABLE_NAME ASC");

		$selected_tables = array();
		for ($t = 0; $t < sizeof($tables); $t++)
		{
			$table = $tables[$t]['TABLE_NAME'];
			if (!empty($this->options['only_table']))
			{
				if ($table != $this->options['only_table'])
				{
					continue;
				}
			}
			elseif (empty($this->options['all_tables']) && ($this->prefix != '') && (strpos($table, $this->prefix) !== 0))
			{
				$this->stats['other_prefix']++;
				continue;
			}
			$selected_tables[] = $tables[$t];
		}

		for ($t = 0; $t < sizeof($selected_tables); $t++)
		{
			$this->process_table($selected_tables[$t], $execute);
		}

		// Database default charset
		if ($execute && empty($this->options['only_table']) && empty($this->failed_tables) && empty($this->stats['other_charset']))
		{
			$db_collation = ($this->options['collation'] == 'auto') ? $this->default_collation : $this->options['collation'];
			if ($this->q('ALTER DATABASE ' . $this->id($this->dbname) . ' CHARACTER SET utf8mb4 COLLATE ' . $db_collation) !== false)
			{
				$this->out('Database default charset set to utf8mb4 (' . $db_collation . ').', 'ok');
			}
			else
			{
				$this->out('Unable to change the database default charset: ' . $this->error, 'warn');
			}
		}

		if (!empty($this->options['mojibake']))
		{
			$this->check_mojibake($selected_tables);
		}

		$this->q("SET SESSION sql_mode = '" . $this->db->sql_escape($old_sql_mode) . "'");

		return (empty($this->failed_tables) && empty($this->manual_indexes));
	}

	/**
	* Report/convert a single table
	*/
	function process_table($table_row, $execute)
	{
		$table = $table_row['TABLE_NAME'];
		$engine = strtoupper($table_row['ENGINE']);
		$table_collation = $table_row['TABLE_COLLATION'];
		$table_charset = substr($table_collation, 0, strpos($table_collation, '_'));

		// Columns
		$columns = $this->fetch_all('SHOW FULL COLUMNS FROM ' . $this->id($table));
		$text_columns = array();
		$all_columns = array();
		$charsets = array();
		for ($c = 0; $c < sizeof($columns); $c++)
		{
			$all_columns[$columns[$c]['Field']] = $columns[$c];
			if (!empty($columns[$c]['Collation']))
			{
				$text_columns[$columns[$c]['Field']] = $columns[$c];
				$charsets[substr($columns[$c]['Collation'], 0, strpos($columns[$c]['Collation'], '_'))] = true;
			}
		}

		// Status
		$utf8_charsets = array('utf8', 'utf8mb3', 'utf8mb4');
		$non_utf8 = false;
		$not_utf8mb4 = false;
		foreach ($charsets as $cs => $dummy)
		{
			if (!in_array($cs, $utf8_charsets))
			{
				$non_utf8 = true;
			}
			if ($cs != 'utf8mb4')
			{
				$not_utf8mb4 = true;
			}
		}
		if (($table_charset == 'utf8mb4') && !$not_utf8mb4)
		{
			$this->stats['done']++;
			return;
		}

		if ($non_utf8 && empty($this->options['mislabeled']))
		{
			// Columns with a non UTF-8 charset are safe to convert if they contain only ASCII chars (e.g. ENUM('Yes','No') declared as latin1)
			$only_ascii = true;
			foreach ($text_columns as $field => $col)
			{
				if (in_array(substr($col['Collation'], 0, strpos($col['Collation'], '_')), $utf8_charsets))
				{
					continue;
				}
				$rows = $this->fetch_all('SELECT COUNT(*) AS n FROM ' . $this->id($table) . ' WHERE LENGTH(CONVERT(' . $this->id($field) . ' USING utf8mb4)) <> LENGTH(' . $this->id($field) . ')');
				if (empty($rows) || !empty($rows[0]['n']))
				{
					$only_ascii = false;
					break;
				}
			}
			if ($only_ascii)
			{
				$non_utf8 = false;
			}
			else
			{
				$this->stats['other_charset']++;
				$this->skipped_tables[] = $table . ' (' . implode(', ', array_keys($charsets)) . ')';
				$this->out('SKIP    ' . $table . ': text columns with charset ' . implode(', ', array_keys($charsets)) . ' (not UTF-8). Use mislabeled=1 only if the data inside is really UTF-8.', 'warn');
				return;
			}
		}

		$this->stats['to_convert']++;
		$target_collation = $this->target_collation(!empty($table_collation) ? $table_collation : 'utf8_bin');
		if (($this->options['collation'] == 'auto') && ($table_charset == 'utf8mb4') && !empty($text_columns) && isset($this->available_collations['utf8mb4_bin']))
		{
			// Table already utf8mb4 but with columns still declared as *_bin (e.g. tables created by the schema in a utf8mb4 database): keep the case sensitivity of the schema
			foreach ($text_columns as $col)
			{
				if (substr($col['Collation'], -4) == '_bin')
				{
					$target_collation = 'utf8mb4_bin';
					break;
				}
			}
		}
		$statements = array();
		$notes = array();

		// Step 1: columns with a non UTF-8 charset which contain UTF-8 data => through binary types
		if ($non_utf8)
		{
			$to_binary = array();
			$to_text = array();
			$binary_types = array('char' => 'binary', 'varchar' => 'varbinary', 'tinytext' => 'tinyblob', 'text' => 'blob', 'mediumtext' => 'mediumblob', 'longtext' => 'longblob');
			foreach ($text_columns as $field => $col)
			{
				if (in_array(substr($col['Collation'], 0, strpos($col['Collation'], '_')), $utf8_charsets))
				{
					continue;
				}
				if (!preg_match('#^(char|varchar|tinytext|text|mediumtext|longtext)(\(\d+\))?#i', $col['Type'], $m))
				{
					$notes[] = 'MANUAL INTERVENTION: column ' . $field . ' (' . $col['Type'] . ') must be converted manually';
					$this->manual_indexes[] = $table . '.' . $field;
					continue;
				}
				$base = strtolower($m[1]);
				$len = isset($m[2]) ? $m[2] : '';
				$to_binary[] = 'MODIFY ' . $this->column_def($col, $binary_types[$base] . $len);
				$to_text[] = 'MODIFY ' . $this->column_def($col, $base . $len, ' CHARACTER SET utf8mb4 COLLATE ' . $this->target_collation($col['Collation']));
			}
			if (!empty($to_binary))
			{
				$statements[] = 'ALTER TABLE ' . $this->id($table) . ' ' . implode(', ', $to_binary);
				$statements[] = 'ALTER TABLE ' . $this->id($table) . ' ' . implode(', ', $to_text);
			}
		}

		// Step 2: indexes too long for utf8mb4 (4 bytes per char)
		if (!empty($this->options['fix_indexes']))
		{
			$this->fix_indexes($table, $engine, $table_charset, $text_columns, $all_columns, $statements, $notes);
		}

		// Step 3: the conversion
		$statements[] = 'ALTER TABLE ' . $this->id($table) . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE ' . $target_collation;

		$info = $table . ' [' . $engine . ', ' . $table_collation . ' => ' . $target_collation . ', ~' . (int) $table_row['TABLE_ROWS'] . ' rows]';
		if (!$execute)
		{
			$this->out('TO DO   ' . $info);
		}
		for ($n = 0; $n < sizeof($notes); $n++)
		{
			$this->out('         - ' . $notes[$n], (strpos($notes[$n], 'MANUAL') === 0) ? 'error' : 'warn');
		}
		if (!$execute)
		{
			return;
		}

		for ($s = 0; $s < sizeof($statements); $s++)
		{
			if ($this->q($statements[$s]) === false)
			{
				$this->out('FAILED  ' . $info . ': ' . $this->error, 'error');
				$this->out('         Query: ' . $statements[$s]);
				$this->failed_tables[] = $table;
				$this->stats['failed']++;
				return;
			}
		}
		$this->stats['converted']++;
		$this->out('DONE    ' . $info, 'ok');
	}

	/**
	* Plans the changes needed to make the indexes of a table fit in the key length limit with utf8mb4
	*/
	function fix_indexes($table, $engine, $table_charset, $text_columns, $all_columns, &$statements, &$notes)
	{
		$key_limit = ($engine == 'INNODB') ? $this->innodb_key_limit : $this->myisam_key_limit;

		$index_rows = $this->fetch_all("SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART, INDEX_TYPE
			FROM information_schema.STATISTICS
			WHERE TABLE_SCHEMA = DATABASE()
				AND TABLE_NAME = '" . $this->db->sql_escape($table) . "'
			ORDER BY INDEX_NAME ASC, SEQ_IN_INDEX ASC");
		$indexes = array();
		for ($r = 0; $r < sizeof($index_rows); $r++)
		{
			if (($index_rows[$r]['INDEX_TYPE'] == 'FULLTEXT') || ($index_rows[$r]['INDEX_TYPE'] == 'SPATIAL'))
			{
				continue;
			}
			$indexes[$index_rows[$r]['INDEX_NAME']]['unique'] = empty($index_rows[$r]['NON_UNIQUE']);
			$indexes[$index_rows[$r]['INDEX_NAME']]['cols'][] = array('name' => $index_rows[$r]['COLUMN_NAME'], 'sub' => $index_rows[$r]['SUB_PART']);
		}

		// Current lengths in chars of the text columns
		$col_len = array();
		foreach ($text_columns as $field => $col)
		{
			if (preg_match('#^(char|varchar)\((\d+)\)#i', $col['Type'], $m))
			{
				$col_len[$field] = (int) $m[2];
			}
		}

		$shrink = array();
		$prefix_statements = array();
		for ($pass = 1; $pass <= 2; $pass++)
		{
			foreach ($indexes as $index_name => $index)
			{
				// Text columns use 4 bytes per char, the other columns use a fixed amount of bytes
				$index_chars = 0;
				$index_text_cols = 0;
				$fixed_bytes = 0;
				foreach ($index['cols'] as $ic)
				{
					if (isset($col_len[$ic['name']]))
					{
						$index_chars += !empty($ic['sub']) ? min((int) $ic['sub'], $col_len[$ic['name']]) : $col_len[$ic['name']];
						$index_text_cols++;
					}
					elseif (isset($all_columns[$ic['name']]))
					{
						$fixed_bytes += $this->key_bytes($all_columns[$ic['name']]['Type'], ($all_columns[$ic['name']]['Null'] == 'YES'));
					}
				}
				$max_chars = (int) floor(($key_limit - $fixed_bytes) / 4);
				if (($index_chars <= $max_chars) || isset($prefix_statements[$index_name]))
				{
					continue;
				}

				if ($pass == 1)
				{
					// Single column key: shorten the column if the data fit
					if (($index_text_cols == 1) && (sizeof($index['cols']) == 1) && empty($index['cols'][0]['sub']) && ($max_chars > 0))
					{
						$field = $index['cols'][0]['name'];
						$rows = $this->fetch_all('SELECT MAX(CHAR_LENGTH(' . $this->id($field) . ')) AS max_len FROM ' . $this->id($table));
						$actual_max = !empty($rows[0]['max_len']) ? (int) $rows[0]['max_len'] : 0;
						if ($actual_max <= $max_chars)
						{
							$col = $text_columns[$field];
							preg_match('#^(char|varchar)#i', $col['Type'], $m);
							$shrink[$field] = 'MODIFY ' . $this->column_def($col, strtolower($m[1]) . '(' . $max_chars . ')', ' CHARACTER SET ' . $table_charset . ' COLLATE ' . $col['Collation']);
							$col_len[$field] = $max_chars;
							$notes[] = 'column ' . $field . ' shortened from ' . $col['Type'] . ' to ' . strtolower($m[1]) . '(' . $max_chars . ') because of the ' . $index_name . ' index (longest value: ' . $actual_max . ' chars)';
						}
					}
				}
				elseif (!$index['unique'] && ($index_text_cols > 0) && ($max_chars > 0))
				{
					// Non unique index: prefix on the long columns
					$per_col = max(1, (int) floor($max_chars / $index_text_cols));
					$parts = array();
					foreach ($index['cols'] as $ic)
					{
						$part = $this->id($ic['name']);
						if (isset($col_len[$ic['name']]))
						{
							$part .= '(' . min($per_col, !empty($ic['sub']) ? (int) $ic['sub'] : $col_len[$ic['name']]) . ')';
						}
						$parts[] = $part;
					}
					$prefix_statements[$index_name] = 'ALTER TABLE ' . $this->id($table) . ' DROP INDEX ' . $this->id($index_name) . ', ADD INDEX ' . $this->id($index_name) . ' (' . implode(', ', $parts) . ')';
					$notes[] = 'index ' . $index_name . ' recreated with a prefix of ' . $per_col . ' chars';
				}
				else
				{
					$notes[] = 'MANUAL INTERVENTION: unique/primary key ' . $index_name . ' is too long for utf8mb4 (' . $index_chars . ' chars, max ' . $max_chars . ') and cannot be shortened automatically';
					$this->manual_indexes[] = $table . '.' . $index_name;
				}
			}
		}

		// Shortened columns first, then the indexes with a prefix (the conversion is added by the caller)
		if (!empty($shrink))
		{
			array_unshift($statements, 'ALTER TABLE ' . $this->id($table) . ' ' . implode(', ', array_values($shrink)));
		}
		foreach ($prefix_statements as $prefix_statement)
		{
			$statements[] = $prefix_statement;
		}
	}

	/**
	* Optional check for double encoded data (mojibake)
	*/
	function check_mojibake($tables)
	{
		$this->out('Checking for double encoded text (this may take a while)...', 'title');
		$found = 0;
		for ($t = 0; $t < sizeof($tables); $t++)
		{
			$table = $tables[$t]['TABLE_NAME'];
			$columns = $this->fetch_all('SHOW FULL COLUMNS FROM ' . $this->id($table));
			for ($c = 0; $c < sizeof($columns); $c++)
			{
				if (empty($columns[$c]['Collation']) || preg_match('#^(enum|set)#i', $columns[$c]['Type']))
				{
					continue;
				}
				// UTF-8 text read as latin1 and encoded again shows "Ã" or "Â" followed by another char
				$f = $this->id($columns[$c]['Field']);
				$rows = $this->fetch_all('SELECT COUNT(*) AS n FROM ' . $this->id($table) . ' WHERE ' . $f . " LIKE '%\xC3\x83%' OR " . $f . " LIKE '%\xC3\x82%'");
				if (!empty($rows[0]['n']))
				{
					$found++;
					$this->out($table . '.' . $columns[$c]['Field'] . ': ' . $rows[0]['n'] . ' rows with suspicious characters (Ã/Â)', 'warn');
				}
			}
		}
		if ($found == 0)
		{
			$this->out('No suspicious data found.', 'ok');
		}
		else
		{
			$this->out('Check the rows listed above: if they show things like "Ã¨" instead of "è" the data were encoded twice and have to be fixed separately.', 'warn');
		}
	}

	/**
	* Summary of the last run
	*/
	function summary()
	{
		$this->out('Summary', 'title');
		$this->out('Already utf8mb4: ' . $this->stats['done'] . ' - To convert: ' . $this->stats['to_convert'] . ' - Converted: ' . $this->stats['converted'] . ' - Failed: ' . $this->stats['failed'] . ' - Skipped (non UTF-8 charset): ' . $this->stats['other_charset'] . ' - Skipped (other prefix): ' . $this->stats['other_prefix']);
		if (!empty($this->manual_indexes))
		{
			$this->out('Items requiring manual intervention: ' . implode(', ', $this->manual_indexes), 'error');
		}
		if (!empty($this->failed_tables))
		{
			$this->out('Failed tables: ' . implode(', ', $this->failed_tables) . '. Fix the problem and run the tool again: tables already converted will be skipped.', 'error');
		}
	}
}
