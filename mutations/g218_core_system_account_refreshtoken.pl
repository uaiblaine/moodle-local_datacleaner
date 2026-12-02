# The system accounts keep their refresh tokens.
my $from = q~        ['oauth2_system_account', 'refreshtoken'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
