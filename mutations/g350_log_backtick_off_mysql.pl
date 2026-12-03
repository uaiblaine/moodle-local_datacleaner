# A backtick-quoted name is copied to the log on PostgreSQL, where it is no name.
my $from = q~
                    || ($kind === self::SQL_QUOTED && !$mysql && $text[0] === "\x60")~;
my $to = q~~;
s/\Q$from\E/$to/s;
