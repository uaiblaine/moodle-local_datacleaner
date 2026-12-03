# A dry run deletes the lockout secret preference.
my $from = q~            if ($dryrun) {
                printf("   - %s.%s: %d\n", $table, $namecolumn,~;
my $to = q~            if (false) {
                printf("   - %s.%s: %d\n", $table, $namecolumn,~;
s/\Q$from\E/$to/s;
