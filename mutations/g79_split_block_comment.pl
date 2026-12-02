# A block comment is read as code.
my $from = q~if ($char === '/' && $next === '*') {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
