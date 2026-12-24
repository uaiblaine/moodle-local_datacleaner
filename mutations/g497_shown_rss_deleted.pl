# The RSS feeds a removed user put on a block of a course go.
my $from = q~array_filter($feeds, fn($id) => !isset($shown[$id]))~;
my $to = q~$feeds~;
s/\Q$from\E/$to/s;
