# The secret of an enrol_lti consumer stays.
my $from = q~        ['enrol_lti_lti2_consumer', 'secret', null, []],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
