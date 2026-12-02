# The pre-wash custom SQL runs without the config.php flag.
my $from = q~if (trim($sql) === '' || !self::custom_sql_allowed()) {~;
my $to = q~if (trim($sql) === '') {~;
s/\Q$from\E/$to/s;
