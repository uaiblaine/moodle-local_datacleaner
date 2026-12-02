# A dry run writes clean.log and the config log.
my $from = q~        if (self::is_dryrun() || self::$refused) {
            return;
        }

        $time~;
my $to = q~        $time~;
s/\Q$from\E/$to/s;
