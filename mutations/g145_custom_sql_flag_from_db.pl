# The custom SQL flag is read from $CFG, where a database value counts.
my $from = q~return !empty($CFG->config_php_settings[self::CUSTOM_SQL_FLAG_KEY]);~;
my $to = q~return !empty($CFG->{self::CUSTOM_SQL_FLAG_KEY});~;
s/\Q$from\E/$to/s;
