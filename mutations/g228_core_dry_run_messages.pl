# A dry run removes the messages it should only count.
my $from = q~            if ($dryrun) {
                printf("   - %s: %d\n", $table, $DB->count_records_select($table, $select));
            } else {
                $DB->delete_records_select($table, $select);
            }~;
my $to = q~            $DB->delete_records_select($table, $select);~;
s/\Q$from\E/$to/s;
