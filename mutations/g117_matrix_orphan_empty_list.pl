# With no known environment every saved value counts as orphaned.
my $from = q~        if (!$known) {
            return null;
        }~;
my $to = q~        if (!$known) {
            $known = [0];
        }~;
s/\Q$from\E/$to/s;
