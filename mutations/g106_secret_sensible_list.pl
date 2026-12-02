# The admin presets list of settings with passwords is ignored.
my $from = q~        foreach (self::parse_sensible_settings($list) as $plugin => $names) {~;
my $to = q~        foreach ([] as $plugin => $names) {~;
s/\Q$from\E/$to/s;
