# The files of a team's submission and of a shared wiki go.
my $from = q~(item.userid = 0 OR owner.id IS NOT NULL)~;
my $to = q~owner.id IS NOT NULL~;
s/\Q$from\E/$to/s;
