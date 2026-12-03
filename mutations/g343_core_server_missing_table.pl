# A table the site does not have is queried all the same.
my $from = q~        foreach (self::SERVER_TABLES as $table) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
~;
my $to = q~        foreach (self::SERVER_TABLES as $table) {
~;
s/\Q$from\E/$to/s;
