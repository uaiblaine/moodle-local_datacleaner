# The post-wash custom SQL runs without the config.php flag.
my $from = q~if (($global || $local) && self::custom_sql_allowed()) {~;
my $to = q~if ($global || $local) {~;
s/\Q$from\E/$to/s;
