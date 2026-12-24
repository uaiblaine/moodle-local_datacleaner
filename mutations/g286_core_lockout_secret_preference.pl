# The lockout secret preference of every user stays.
my $from = q~            'login_lockout_secret',
~;
my $to = q~~;
s/\Q$from\E/$to/s;
