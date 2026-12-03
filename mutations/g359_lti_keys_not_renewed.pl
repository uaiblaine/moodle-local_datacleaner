# A real run keeps production's LTI 1.3 signing keys.
my $from = q~            self::renew_lti_keys(false);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
