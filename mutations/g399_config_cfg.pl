# A deleted core setting stays in $CFG (LD5).
my $from = q~                unset($CFG->$name);~;
my $to = q~                continue;~;
s/\Q$from\E/$to/s;
