# The other environments' SQL is deleted although the wash keeps their values.
my $from = q~        if (self::keeps_other_environments()) {
            return;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
