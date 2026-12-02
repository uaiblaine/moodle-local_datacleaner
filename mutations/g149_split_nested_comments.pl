# PostgreSQL block comments end at the first closer.
my $from = q~if ($depth === 0 || $nested) {~;
my $to = q~if ($depth === 0) {~;
s/\Q$from\E/$to/s;
