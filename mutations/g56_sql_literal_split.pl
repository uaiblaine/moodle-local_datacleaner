# Statements split on every semicolon.
my $from = q~            if ($char === "'") {~;
my $to = q~            if (false) {~;
s/\Q$from\E/$to/s;
