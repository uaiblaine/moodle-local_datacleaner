# execute_sql() logs the SQL as typed, literals included.
my $from = q~            foreach ($statements as [$statement]) {
                mtrace('Executing: ' . self::loggable_statement($statement));
            }~;
my $to = q~            mtrace("Executing: {$sql}");~;
s/\Q$from\E/$to/s;
