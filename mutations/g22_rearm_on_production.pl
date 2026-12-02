# Production cannot save its own URL.
my $from = q~        if (self::is_production_site() && !self::same_site($url, $CFG->wwwroot)) {~;
my $to = q~        if (self::is_production_site()) {~;
s/\Q$from\E/$to/s;
