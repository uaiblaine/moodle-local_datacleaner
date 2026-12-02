# A value core encrypted is not secret.
my $from = q~        if (str_starts_with($value, 'sodium:')) {
            return true;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
