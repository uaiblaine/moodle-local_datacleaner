# The RSS feeds a removed user shared go.
my $from = q~'shared = 0 AND ' . ~;
my $to = q~~;
s/\Q$from\E/$to/s;
