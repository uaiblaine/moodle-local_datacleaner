# A dry run with no user to remove deletes the leftover events.
my $from = q~if (!self::$options['dryrun']) {
                self::delete_personal_events();~;
my $to = q~if (true) {
                self::delete_personal_events();~;
s/\Q$from\E/$to/s;
