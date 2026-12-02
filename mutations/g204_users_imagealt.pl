# The cleaned users keep their image description.
my $from = q~        ['user', 'id', 'imagealt'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
