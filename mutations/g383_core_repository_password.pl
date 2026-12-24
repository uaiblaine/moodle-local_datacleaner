# The password of a repository instance's own column stays (LD3).
my $from = q~        ['repository_instances', 'password'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
