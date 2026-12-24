# The old log keeps the address of a cleaned user (LD4).
my $from = q~        ['log', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
