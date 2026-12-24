# The personal events an earlier wash left stay when no user is removed.
my $from = q~if (!self::$options['dryrun']) {
                self::delete_personal_events();~;
my $to = q~if (false) {
                self::delete_personal_events();~;
s/\Q$from\E/$to/s;
