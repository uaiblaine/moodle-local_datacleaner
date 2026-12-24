# A dry run counts the orphan rows with nothing to blank (LD4).
my $from = q~                $orphans .= ' AND ' . $DB->sql_isnotempty($table, $blank, true, false);~;
my $to = q~                $orphans .= '';~;
s/\Q$from\E/$to/s;
