# A dry run purges the caches.
my $from = q~        if ($dryrun) {
            return;
        }
        purge_all_caches();
~;
my $to = q~        purge_all_caches();
        if ($dryrun) {
            return;
        }
~;
s/\Q$from\E/$to/s;
