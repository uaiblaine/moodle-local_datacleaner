# A dry run of the sweep deletes.
my $from = q~                    if ($dryrun) {
                        mtrace("Would delete~;
my $to = q~                    if (false) {
                        mtrace("Would delete~;
s/\Q$from\E/$to/s;
