# The cleaned users keep their user_password_resets rows.
my $from = q~        ['user_password_resets', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
