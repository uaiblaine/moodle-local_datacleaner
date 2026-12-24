# keepprofiledata spares the traces too (LD4).
my $from = q~        foreach (self::TRACE_ROWS as $rule) {~;
my $to = q~        foreach ($keepprofiledata ? [] : self::TRACE_ROWS as $rule) {~;
s/\Q$from\E/$to/s;
