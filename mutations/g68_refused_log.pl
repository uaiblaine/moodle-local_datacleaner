# A refused run writes clean.log and the config log.
my $from = q~        if (self::is_dryrun() || self::$refused) {
            return;
        }~;
my $to = q~        if (self::is_dryrun()) {
            return;
        }~;
s/\Q$from\E/$to/s;
