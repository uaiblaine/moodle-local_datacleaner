# A dry run deletes the OAuth 2 server rows.
my $from = q~            if ($dryrun) {
                printf("   - %s: %d\n", $table, $DB->count_records($table));
            } else {
                $DB->delete_records($table);
            }~;
my $to = q~            {
                $DB->delete_records($table);
            }~;
s/\Q$from\E/$to/s;
