# A setting that throws leaves the saved value in place.
my $from = q~            self::restore_value($config, $previous);
            throw $e;~;
my $to = q~            throw $e;~;
s/\Q$from\E/$to/s;
