# The files a reviewer attached for a removed user stay.
my $from = q~            $remove($reviewfiles, $reviews);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
