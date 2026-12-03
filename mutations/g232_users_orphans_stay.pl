# The rows of users that no longer exist stay.
my $from = q~        if ($table !== 'user') {
            // No name filter here~;
my $to = q~        if (false) {
            // No name filter here~;
s/\Q$from\E/$to/s;
