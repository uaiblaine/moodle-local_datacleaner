# A dollar tag may start with a digit.
my $from = q~if (!$letter && ($j === $i + 1 || !ctype_digit($byte))) {~;
my $to = q~if (!$letter && !ctype_digit($byte)) {~;
s/\Q$from\E/$to/s;
