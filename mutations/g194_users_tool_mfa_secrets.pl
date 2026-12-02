# The cleaned users keep their tool_mfa_secrets rows.
my $from = q~        ['tool_mfa_secrets', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
