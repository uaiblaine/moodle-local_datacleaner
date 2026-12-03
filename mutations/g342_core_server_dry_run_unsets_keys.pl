# A dry run deletes the OAuth 2 server key rows.
my $from = q~            if ($dryrun) {
                printf("   - config.%s: %d\n",~;
my $to = q~            if (false) {
                printf("   - config.%s: %d\n",~;
s/\Q$from\E/$to/s;
