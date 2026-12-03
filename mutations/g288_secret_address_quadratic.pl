# The address pattern backtracks over every colon of the user part again (quadratic).
my $from = q~        if (self::matches('#[a-z][a-z0-9+.-]*+://[^@\s/:]*+:[^@\s]++@#i', $value)) {~;
my $to = q~        if (self::matches('#[a-z][a-z0-9+.-]*://[^@\s/]*:[^@\s]+@#i', $value)) {~;
s/\Q$from\E/$to/s;
