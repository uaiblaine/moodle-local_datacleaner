# The cleaned users keep their user_private_key rows.
my $from = q~        ['user_private_key', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
