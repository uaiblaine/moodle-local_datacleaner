# The resourcekey row of an LTI tool type keeps its consumer key.
my $from = q~['password', 'resourcekey']]~;
my $to = q~['password']]~;
s/\Q$from\E/$to/s;
