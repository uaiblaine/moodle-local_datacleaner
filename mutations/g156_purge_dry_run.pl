# A dry run deletes the other environments' SQL.
my $from = q~        if (self::is_dryrun()) {
            if ($names) {~;
my $to = q~        if (false) {
            if ($names) {~;
s/\Q$from\E/$to/s;
