# Every event a removed user created counts as personal.
my $from = q~userid <> 0 AND courseid = 0 AND groupid = 0 AND categoryid = 0~;
my $to = q~userid <> 0~;
s/\Q$from\E/$to/s;
