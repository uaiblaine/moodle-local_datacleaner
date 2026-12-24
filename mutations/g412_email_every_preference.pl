# Every preference gets the suffix (LD7).
my $from = q~        if ($where !== '') {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
