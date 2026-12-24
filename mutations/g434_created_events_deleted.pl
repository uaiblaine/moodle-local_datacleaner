# Every event a removed user created counts as personal.
my $from = q~'courseid = 0 AND groupid = 0 AND categoryid = 0 AND ' . ~;
my $to = q~~;
s/\Q$from\E/$to/s;
