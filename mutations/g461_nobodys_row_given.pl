# A row of nobody is taken for one of a removed user.
my $from = q~return "{$field} <> 0 AND NOT EXISTS~;
my $to = q~return "NOT EXISTS~;
s/\Q$from\E/$to/s;
