# One failing removal statement stops the others.
my $from = q~            try {
                $DB->execute($query);
            } catch (\dml_exception $e) {
                $failed++;~;
my $to = q~            $DB->execute($query);
            if (false) {
                $failed++;~;
s/\Q$from\E/$to/s;
