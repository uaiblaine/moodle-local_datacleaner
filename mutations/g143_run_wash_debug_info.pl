# run_wash() never logs the context or stores lastwash.
my $from = q~            if (!$dryrun) {
                self::debug_info();
            }
~;
my $to = q~~;
s/\Q$from\E/$to/s;
