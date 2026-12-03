# A comment the second reading finds is copied to the log.
my $from = q~!$closed || $kind === self::SQL_LINE_COMMENT || $kind === self::SQL_BLOCK_COMMENT~;
my $to = q~!$closed~;
s/\Q$from\E/$to/s;
