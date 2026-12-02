# The notifications stay.
my $from = q~        ['notifications', ''],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
