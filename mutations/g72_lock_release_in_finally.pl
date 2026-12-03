# The wash lock is released only when no cleaner throws.
my $from = q~        } finally {
            if ($lock) {
                $lock->release();
            }
            schema_add_cascade_delete::reset();
        }~;
my $to = q~        } finally {
            schema_add_cascade_delete::reset();
        }
        if ($lock) {
            $lock->release();
        }~;
s/\Q$from\E/$to/s;
