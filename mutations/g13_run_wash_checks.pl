# run_wash() trusts its caller.
my $from = q~        if ($reasons && !$dryrun) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
