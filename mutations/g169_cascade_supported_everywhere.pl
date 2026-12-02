# Every database is said to get the cascade deletes.
my $from = q~return ($dbfamily ?? $DB->get_dbfamily()) === 'postgres';~;
my $to = q~return true;~;
s/\Q$from\E/$to/s;
