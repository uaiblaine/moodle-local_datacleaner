# A dry run writes the integration rows.
my $from = q~            if ($dryrun) {
                printf("   - %s: %d\n", $table, $DB->count_records_select($table, $select, $params));
            } else {
                $DB->execute(~;
my $to = q~            {
                $DB->execute(~;
s/\Q$from\E/$to/s;
