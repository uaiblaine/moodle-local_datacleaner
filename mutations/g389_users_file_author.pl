# The author of a cleaned user's files stays (LD4).
my $from = q~        ['files', 'userid', 'author'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
