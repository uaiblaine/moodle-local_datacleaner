# A dry run with no user to remove deletes the leftover events.
my $from = q~if (!self::$options['dryrun']) {
                self::delete_own_rows();~;
my $to = q~if (true) {
                self::delete_own_rows();~;
s/\Q$from\E/$to/s;
