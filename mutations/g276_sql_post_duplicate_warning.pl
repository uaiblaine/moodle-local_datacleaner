# Two environments of one name raise no warning.
my $from = q~if ($count > 1) {~;
my $to = q~if ($count > 99) {~;
s/\Q$from\E/$to/s;
