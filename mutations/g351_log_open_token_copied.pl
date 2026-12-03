# A name, literal or comment left open is copied to the log.
my $from = q~!$closed || $kind === self::SQL_LINE_COMMENT~;
my $to = q~$kind === self::SQL_LINE_COMMENT~;
s/\Q$from\E/$to/s;
