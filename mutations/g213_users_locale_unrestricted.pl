# The locale fields leave out the values every account shares.
my $from = q~            'locale'      => [['country', 'lang', 'calendartype', 'timezone'], false],~;
my $to = q~            'locale'      => [['country', 'lang', 'calendartype', 'timezone'], true],~;
s/\Q$from\E/$to/s;
