# An invalid pinned URL passes.
my $from = q~            if ($pinned === null) {~;
my $to = q~            if (false) {~;
s/\Q$from\E/$to/s;
