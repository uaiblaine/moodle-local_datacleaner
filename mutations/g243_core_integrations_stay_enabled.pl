# The integrations stay enabled.
my $from = q~SET enabled = 0, config~;
my $to = q~SET config~;
s/\Q$from\E/$to/s;
