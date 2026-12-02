# A refused run writes lastwash and clean.log.
my $from = q~if (self::is_dryrun() || self::$refused) {
            debugging($context~;
my $to = q~if (self::is_dryrun()) {
            debugging($context~;
s/\Q$from\E/$to/s;
