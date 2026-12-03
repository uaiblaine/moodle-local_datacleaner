# The scheme is scanned again from each character of its run (quadratic without JIT).
my $from = q~'#(?<![a-z0-9+.-])[0-9+.-]*+[a-z]~;
my $to = q~'#[0-9+.-]*+[a-z]~;
s/\Q$from\E/$to/s;
