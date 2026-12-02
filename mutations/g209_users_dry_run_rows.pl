# A dry run removes the rows it should only count.
my $from = q~                if ($dryrun) {
                    $count += $DB->count_records_select($table, $select, $params);
                } else if ($blank === null) {~;
my $to = q~                if ($blank === null) {~;
s/\Q$from\E/$to/s;
