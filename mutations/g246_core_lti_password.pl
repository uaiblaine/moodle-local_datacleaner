# The LTI activities keep their shared secrets.
my $from = q~        ['lti', 'password', null, []],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
