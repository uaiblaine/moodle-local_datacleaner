# A reference is recorded for the sweep without the check against the data.
my $from = q~        try {
            if (!self::qualify_reference($parent, $tablename, $fieldname, $dbfamily, $content)) {
                return false;
            }
        } catch (\dml_exception $e) {~;
my $to = q~        try {
            if (false) {
                return false;
            }
        } catch (\dml_exception $e) {~;
s/\Q$from\E/$to/s;
