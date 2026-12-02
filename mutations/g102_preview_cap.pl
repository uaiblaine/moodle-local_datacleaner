# The preview lists every matching row.
my $from = q~        $rows = array_slice($rows, 0, self::LIMIT);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
