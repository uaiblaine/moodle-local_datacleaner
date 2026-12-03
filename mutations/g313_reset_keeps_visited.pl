# reset() leaves the visited tables of the last wash.
my $from = q~        self::$visited = [];
        self::$references = [];
        self::$depth = 0;~;
my $to = q~        self::$references = [];
        self::$depth = 0;~;
s/\Q$from\E/$to/s;
