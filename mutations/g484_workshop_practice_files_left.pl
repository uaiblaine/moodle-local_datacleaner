# The files of a deleted practice stay.
my $from = q~        $remove($reviewfiles, $practices);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
