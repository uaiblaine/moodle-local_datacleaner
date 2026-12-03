# A dry run replaces the LTI 1.3 signing keys.
my $from = q~self::renew_lti_keys(true);~;
my $to = q~self::renew_lti_keys(false);~;
s/\Q$from\E/$to/s;
