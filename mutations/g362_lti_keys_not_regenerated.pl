# The LTI 1.3 key rows are deleted and no new pair is made.
my $from = q~$warning = $function();~;
my $to = q~$warning = '';~;
s/\Q$from\E/$to/s;
