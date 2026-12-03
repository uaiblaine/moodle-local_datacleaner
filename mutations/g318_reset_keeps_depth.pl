# reset() leaves the recursion depth, so a wash that died mid-discovery never prints its summary.
my $from = q~        self::$depth = 0;
        self::$numindices = 0;~;
my $to = q~        self::$numindices = 0;~;
s/\Q$from\E/$to/s;
