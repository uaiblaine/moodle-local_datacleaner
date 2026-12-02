# The cleaned users keep user.secret.
my $from = q~        ['user', 'id', 'secret'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
