# A dry run refreshes the environment rows.
my $from = q~        if (!$dryrun) {
            local\matrix::refresh_environments();~;
my $to = q~        if (true) {
            local\matrix::refresh_environments();~;
s/\Q$from\E/$to/s;
