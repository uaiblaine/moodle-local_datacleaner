# A statement the database refuses while checking a reference aborts the discovery.
my $from = q~        } catch (\dml_exception $e) {
            self::debug("Skipping {$tablename}.{$fieldname} for {$parent}: {$e->getMessage()}\n");~;
my $to = q~        } catch (\coding_exception $e) {
            self::debug("Skipping {$tablename}.{$fieldname} for {$parent}: {$e->getMessage()}\n");~;
s/\Q$from\E/$to/s;
