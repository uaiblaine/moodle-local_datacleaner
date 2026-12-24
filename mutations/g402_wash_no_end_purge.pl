# A wash ends without a purge (LD5).
my $from = q~                if (!$dryrun) {
                    purge_all_caches();~;
my $to = q~                if (false) {
                    purge_all_caches();~;
s/\Q$from\E/$to/s;
