# The config.php flag is not required.
my $from = q~        if (empty($CFG->config_php_settings[self::FLAG_KEY])) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
