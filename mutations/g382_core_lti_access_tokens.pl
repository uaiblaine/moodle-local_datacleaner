# The LTI access tokens stay (LD3).
my $from = q~        ['lti_access_tokens', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
