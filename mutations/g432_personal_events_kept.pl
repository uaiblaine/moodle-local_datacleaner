# The personal calendar events of the users a wash removes stay.
my $from = q~cleanup_instances();
            self::delete_own_rows();~;
my $to = q~cleanup_instances();~;
s/\Q$from\E/$to/s;
