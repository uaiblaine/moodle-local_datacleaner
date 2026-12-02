# A dry run stores lastwash.
my $from = q~        if (self::is_dryrun() || self::$refused) {
            debugging($context, DEBUG_DEVELOPER);
            return;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
