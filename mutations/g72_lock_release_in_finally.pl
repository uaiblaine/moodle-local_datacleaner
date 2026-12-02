# The wash lock is released only when no cleaner throws.
my $from = q~        } finally {
            if ($lock) {
                $lock->release();
            }
        }~;
my $to = q~        } finally {
        }
        if ($lock) {
            $lock->release();
        }~;
s/\Q$from\E/$to/s;
