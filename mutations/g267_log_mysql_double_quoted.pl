# A double-quoted MySQL string reaches the verbose log.
my $from = q~} else if ($kind === self::SQL_QUOTED && $mysql && $text[0] === '"') {~;
my $to = q~} else if (false) {~;
s/\Q$from\E/$to/s;
