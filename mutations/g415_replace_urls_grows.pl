# A new URL holding the original grows on every run (LD9).
my $from = q~        if ($new !== $orig && str_contains($new, $orig)) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
