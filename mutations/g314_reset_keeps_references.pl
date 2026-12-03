# reset() leaves the references of the last wash, which the next sweep would delete through.
my $from = q~        self::$references = [];
        self::$depth = 0;~;
my $to = q~        self::$depth = 0;~;
s/\Q$from\E/$to/s;
