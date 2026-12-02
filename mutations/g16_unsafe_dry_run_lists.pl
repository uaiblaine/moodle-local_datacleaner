# A dry run on an unsafe site runs the cleaners.
my $from = q~            self::run_cleaners($plugins, $options, !empty($reasons));~;
my $to = q~            self::run_cleaners($plugins, $options, false);~;
s/\Q$from\E/$to/s;
