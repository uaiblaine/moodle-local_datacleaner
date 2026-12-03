# Every top-level call of execute() forgets what the one before visited.
my $from = q~        self::$depth++;

        // Load the schema~;
my $to = q~        if (!self::$depth) {
            self::$visited = [];
        }
        self::$depth++;

        // Load the schema~;
s/\Q$from\E/$to/s;
