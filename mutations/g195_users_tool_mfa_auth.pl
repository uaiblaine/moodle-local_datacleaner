# The cleaned users keep their tool_mfa_auth rows.
my $from = q~        ['tool_mfa_auth', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
