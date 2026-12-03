# PostgreSQL records the references for the sweep instead of adding foreign keys.
my $from = q~        if (!self::is_supported($dbfamily)) {
            return self::try_record_reference(~;
my $to = q~        if (true) {
            return self::try_record_reference(~;
s/\Q$from\E/$to/s;
