# A password with a slash in an address is not seen.
my $from = q~'#[a-z][a-z0-9+.-]*+://[^@\s/:]*+:[^@\s]++@#i'~;
my $to = q~'#[a-z][a-z0-9+.-]*+://[^@\s/:]*+:[^@\s/]++@#i'~;
s/\Q$from\E/$to/s;
