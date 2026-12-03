# The enrol_lti tool's signing key is not replaced.
my $from = q~        ['enrol_lti', 'lti_13_privatekey', 'lti_13_kid', 'upgradelib.php', 'enrol_lti_verify_private_key'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
