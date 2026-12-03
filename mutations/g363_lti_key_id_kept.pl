# The LTI 1.3 key id stays, and enrol_lti makes no new key while it is set.
my $from = q~foreach ([$keyname, $kidname] as $name) {~;
my $to = q~foreach ([$keyname] as $name) {~;
s/\Q$from\E/$to/s;
