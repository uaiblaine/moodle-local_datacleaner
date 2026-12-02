# A line comment is read as code.
my $from = q~if (($char === '-' && $next === '-') || ($mysql && $char === '#')) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
