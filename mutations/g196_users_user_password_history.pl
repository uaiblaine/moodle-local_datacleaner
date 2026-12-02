# The cleaned users keep their user_password_history rows.
my $from = q~        ['user_password_history', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
