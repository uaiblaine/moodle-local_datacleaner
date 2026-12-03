# The resourcekey of a manual LTI activity keeps its consumer key.
my $from = q~        ['lti', 'resourcekey', null, []],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
