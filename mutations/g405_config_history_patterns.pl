# What the patterns name stays in the config changes log (LD6).
my $from = q~        if ($conditions) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
