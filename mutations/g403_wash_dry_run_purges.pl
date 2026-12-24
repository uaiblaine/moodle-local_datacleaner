# A dry run purges the caches (LD5).
my $from = q~                if (!$dryrun) {
                    purge_all_caches();~;
my $to = q~                if (true) {
                    purge_all_caches();~;
s/\Q$from\E/$to/s;
