# A PostgreSQL E'...' literal takes no backslash escape.
my $from = q~if ($postgres && preg_match('/(?:^|[^A-Za-z0-9_$\x80-\xff])[Ee]$/', $current)) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
