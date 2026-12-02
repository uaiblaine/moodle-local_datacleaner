# Production may move its stored URL away.
my $from = q~        if (self::is_production_site() && !self::same_site($url, $CFG->wwwroot)) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
