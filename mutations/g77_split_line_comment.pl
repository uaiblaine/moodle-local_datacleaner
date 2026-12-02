# A line comment is read as code.
my $from = q~if ($dashes || ($mysql && $char === '#')) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
