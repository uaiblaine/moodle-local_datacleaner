# safety_checks() does not mark an unsafe run as refused.
my $from = q~    clean::set_refused(!empty($reasons));
~;
my $to = q~~;
s/\Q$from\E/$to/s;
