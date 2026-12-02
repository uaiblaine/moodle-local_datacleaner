# The cleaned users keep their tool_mfa rows.
my $from = q~        ['tool_mfa', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
