# A reference whose sweep statement fails aborts the sweep of the others.
my $from = q~                } catch (\dml_exception $e) {
                    mtrace("ERROR: could not sweep~;
my $to = q~                } catch (\coding_exception $e) {
                    mtrace("ERROR: could not sweep~;
s/\Q$from\E/$to/s;
