# A dry run purges the other environments.
my $from = q~            if (!$dryrun) {
                local\matrix::purge_other_environments~;
my $to = q~            if (true) {
                local\matrix::purge_other_environments~;
s/\Q$from\E/$to/s;
