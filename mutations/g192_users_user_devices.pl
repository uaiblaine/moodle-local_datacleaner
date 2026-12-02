# The cleaned users keep their user_devices rows.
my $from = q~        ['user_devices', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
