# The LTI tool types keep their shared secrets.
my $from = q~        ['lti_types_config', 'value', 'name', ['password', 'resourcekey']],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
