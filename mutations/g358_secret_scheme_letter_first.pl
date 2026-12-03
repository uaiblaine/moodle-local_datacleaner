# A scheme run that starts with a digit or a sign hides its password no more.
my $from = q~(?<![a-z0-9+.-])[0-9+.-]*+[a-z]~;
my $to = q~(?<![a-z0-9+.-])[a-z]~;
s/\Q$from\E/$to/s;
