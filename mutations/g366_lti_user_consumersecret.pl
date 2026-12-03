# The LTI 1.1 consumer secret kept per enrolled user is emptied.
my $from = q~        ['enrol_lti_users', 'consumersecret', null, []],
~;
my $to = q~~;
s/\Q$from\E//s;
