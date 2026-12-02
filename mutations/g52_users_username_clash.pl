# A retained user holding a target username is ignored.
my $from = q~        $clashes = self::get_username_clashes();~;
my $to = q~        $clashes = [];~;
s/\Q$from\E/$to/s;
