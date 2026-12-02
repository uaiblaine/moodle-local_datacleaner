# This environment's SQL is deleted with the others'.
my $from = q~fn($name) => $name !== $keep~;
my $to = q~fn($name) => true~;
s/\Q$from\E/$to/s;
