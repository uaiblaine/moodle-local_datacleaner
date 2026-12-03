# execute_sql() prints the statement as split, not its logged copy.
my $from = q~mtrace('Executing: ' . self::loggable_statement($statement));~;
my $to = q~mtrace("Executing: {$statement}");~;
s/\Q$from\E/$to/s;
