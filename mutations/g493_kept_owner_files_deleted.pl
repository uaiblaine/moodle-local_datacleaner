# The files of a kept user's submission go.
my $from = q~(item.userid = 0 OR owner.id IS NOT NULL)~;
my $to = q~item.userid = 0~;
s/\Q$from\E/$to/s;
