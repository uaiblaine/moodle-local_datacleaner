# A removed user's empty post is not marked as removed.
my $from = q~'messageformat' => FORMAT_PLAIN, 'deleted' => 1]~;
my $to = q~'messageformat' => FORMAT_PLAIN]~;
s/\Q$from\E/$to/s;
