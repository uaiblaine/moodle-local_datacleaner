# The bootstrap files keep production's site identifier (LD5).
my $from = q~        if (in_array('siteidentifier', $names, true)) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
