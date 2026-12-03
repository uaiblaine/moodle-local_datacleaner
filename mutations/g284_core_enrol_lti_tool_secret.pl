# The secret of an enrol_lti tool stays.
my $from = q~        ['enrol_lti_tools', 'secret', null, []],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
