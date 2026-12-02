# The Environment bar production URL is ignored.
my $from = q~        if (self::is_envbar_production()) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
