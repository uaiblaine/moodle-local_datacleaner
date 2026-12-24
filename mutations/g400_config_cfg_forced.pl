# A setting config.php forces is dropped from $CFG (LD5).
my $from = q~            if (!array_key_exists($name, $CFG->config_php_settings)) {~;
my $to = q~            if (true) {~;
s/\Q$from\E/$to/s;
