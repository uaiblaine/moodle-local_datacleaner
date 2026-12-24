# A content reference is checked against the data like a guess (LD2).
my $from = q~        if ($content) {
            self::debug~;
my $to = q~        if (false) {
            self::debug~;
s/\Q$from\E/$to/s;
