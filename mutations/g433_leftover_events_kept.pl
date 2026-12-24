# The personal events an earlier wash left stay when no user is removed.
my $from = q~if (!self::$options['dryrun']) {
                self::delete_own_rows();~;
my $to = q~if (false) {
                self::delete_own_rows();~;
s/\Q$from\E/$to/s;
