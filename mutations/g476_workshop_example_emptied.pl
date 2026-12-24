# A removed teacher's example loses its text.
my $from = q~ . ' AND example = 0'~;
my $to = q~~;
s/\Q$from\E/$to/s;
