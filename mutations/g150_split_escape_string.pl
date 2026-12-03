# A PostgreSQL E'...' literal takes no backslash escape.
my $from = q~if ($postgres && self::opens_escape_string($sql, $i, $code, $last)) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
