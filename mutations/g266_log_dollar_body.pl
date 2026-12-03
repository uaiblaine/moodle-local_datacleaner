# A dollar-quoted body reaches the verbose log.
my $from = q~if ($kind === self::SQL_DOLLAR) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
